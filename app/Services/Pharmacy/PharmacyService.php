<?php

namespace App\Services\Pharmacy;

use App\Exceptions\PharmacyConflictException;
use App\Models\Pharmacist;
use App\Models\Pharmacy;
use App\Models\PharmacyLicense;
use App\Models\User;
use App\Notifications\PharmacyNotice;
use App\Services\Admin\Staff;
use App\Services\BanglaText;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PharmacyService
{
    public const LICENSE_WARNING_DAYS = 30;

    /** Everything except the name may change after approval, because the licence was checked against the name. */
    private const DETAILS = ['phone', 'email', 'description', 'expiry_alert_days'];

    /**
     * @param array{
     *     name: string,
     *     phone?: string|null,
     *     email?: string|null,
     *     description?: string|null,
     *     address: array<string, mixed>
     * } $data
     */
    public function register(User $owner, array $data): Pharmacy
    {
        if ($owner->pharmacy()->exists()) {
            throw new PharmacyConflictException('A pharmacy is already registered for this account.');
        }

        try {
            return DB::transaction(function () use ($owner, $data): Pharmacy {
                $pharmacy = $owner->pharmacy()->create([
                    'name'        => $data['name'],
                    'slug'        => Str::slug($data['name']).'-'.Str::lower(Str::random(8)),
                    'phone'       => $data['phone'] ?? null,
                    'email'       => $data['email'] ?? null,
                    'description' => $data['description'] ?? null,
                    'status'      => 'pending',
                ]);

                $pharmacy->address()->create($data['address']);

                return $pharmacy->load('address');
            });
        } catch (UniqueConstraintViolationException) {
            throw new PharmacyConflictException('A pharmacy is already registered for this account.');
        }
    }

    /**
     * @param array{
     *     license_number: string,
     *     license_type: string,
     *     issued_date?: string|null,
     *     expiry_date?: string|null
     * } $data
     */
    public function uploadLicenseDocument(
        User $owner,
        array $data,
        UploadedFile $document,
    ): PharmacyLicense {
        $pharmacy = $owner->pharmacy()->first();

        if ($pharmacy === null) {
            throw new PharmacyConflictException('Register a pharmacy before uploading its license document.');
        }

        $this->ensureNotSuspended($pharmacy);
        $path = $document->store('pharmacies/licenses', 'local');

        if (! is_string($path)) {
            throw new RuntimeException('The pharmacy license document could not be stored.');
        }

        try {
            $license = DB::transaction(fn (): PharmacyLicense => $pharmacy->licenses()->create([
                'license_number' => $data['license_number'],
                'license_type'   => $data['license_type'],
                'issued_date'    => $data['issued_date'] ?? null,
                'expiry_date'    => $data['expiry_date'] ?? null,
                'document'       => $path,
                'status'         => 'pending',
            ]));
            $this->submit($pharmacy);

            return $license;
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveProfile(User $owner, array $data, ?UploadedFile $logo = null): Pharmacy
    {
        $pharmacy = $owner->pharmacy()->first() ?? $this->register($owner, $data);
        $this->ensureNotSuspended($pharmacy);
        $oldLogo = $pharmacy->logo;
        $newLogo = $logo?->store('pharmacies/logos', 'public') ?: null;

        DB::transaction(function () use ($pharmacy, $data, $newLogo): void {
            $pharmacy->update([
                ...Arr::only($data, self::DETAILS),
                ...($pharmacy->isApproved() ? [] : ['name' => $data['name']]),
                ...($newLogo ? ['logo' => $newLogo] : []),
            ]);
            $pharmacy->address()->updateOrCreate([], [...$data['address'], 'is_primary' => true]);
        });

        if ($newLogo && $oldLogo) {
            Storage::disk('public')->delete($oldLogo);
        }

        if ($pharmacy->isRejected()) {
            $this->submit($pharmacy);
        }

        return $pharmacy;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addPharmacist(Pharmacy $pharmacy, array $data, UploadedFile $document): Pharmacist
    {
        $this->ensureNotSuspended($pharmacy);
        $path = $document->store('pharmacies/pharmacists', 'local');

        if (! is_string($path)) {
            throw new RuntimeException('The pharmacist document could not be stored.');
        }

        $pharmacist = DB::transaction(function () use ($pharmacy, $data, $path): Pharmacist {
            $isPrimary = ($data['is_primary'] ?? false) || $pharmacy->pharmacists()->doesntExist();

            if ($isPrimary) {
                $pharmacy->pharmacists()->update(['is_primary' => false]);
            }

            return $pharmacy->pharmacists()->create([
                ...$data,
                'registration_document' => $path,
                'is_primary'            => $isPrimary,
                'status'                => 'pending',
            ]);
        });
        $this->submit($pharmacy);

        return $pharmacist;
    }

    public function ensureNotSuspended(Pharmacy $pharmacy): void
    {
        abort_if($pharmacy->isSuspended(), 403, 'This pharmacy is suspended. Please contact support.');
    }

    /** What an administrator needs before approving, that is still missing. */
    public function missingForApproval(Pharmacy $pharmacy): ?string
    {
        return match (true) {
            $pharmacy->licenses()->valid()->doesntExist()         => 'Verify at least one current pharmacy license before approving this pharmacy.',
            $pharmacy->licenses()->valid()->drug()->doesntExist() => 'Verify a current drug licence before approving this pharmacy. A trade licence alone is not enough.',
            $pharmacy->licenses()->pending()->exists()            => 'Review all pending pharmacy licenses before approving this pharmacy.',
            $pharmacy->pharmacists()->verified()->doesntExist()   => 'Verify at least one pharmacist before approving this pharmacy.',
            $pharmacy->pharmacists()->pending()->exists()         => 'Review all pending pharmacists before approving this pharmacy.',
            default                                               => null,
        };
    }

    /** Tells the owner before a licence runs out, and everyone concerned once it has. */
    public function checkExpiry(PharmacyLicense $license): void
    {
        $pharmacy = $license->pharmacy;
        $date = $license->expiry_date->format(BanglaText::DATE);

        if ($license->expiry_date->lt(today())) {
            $license->update(['status' => 'expired']);
            $this->tellOwner($pharmacy, 'A pharmacy licence has expired', "Licence {$license->license_number} expired on {$date}. Upload the renewed licence now.", false);
            Notification::send(Staff::whoCan('staff.facilities.verify'), new PharmacyNotice(
                'pharmacy_license_expired',
                'A pharmacy licence has expired',
                "Licence {$license->license_number} of {$pharmacy->name} expired on {$date}.".($pharmacy->licenses()->valid()->drug()->exists() ? '' : ' The pharmacy has no other valid drug licence.'),
                route('admin.pharmacies.show', $pharmacy->id, false),
                '#E53935',
            ));

            return;
        }

        if ($license->expiry_warned_at === null) {
            $license->update(['expiry_warned_at' => now()]);
            $this->tellOwner($pharmacy, 'A pharmacy licence expires soon', "Licence {$license->license_number} expires on {$date}. Renew it and upload the new document.", false);
        }
    }

    /** Puts a corrected pharmacy back in the queue, and tells administrators once there is something to check. */
    private function submit(Pharmacy $pharmacy): void
    {
        if ($pharmacy->isRejected()) {
            $pharmacy->update(['status' => 'pending', 'rejection_reason' => null]);
        }

        if ($pharmacy->licenses()->doesntExist() || $pharmacy->pharmacists()->doesntExist()) {
            return;
        }

        $notice = new PharmacyNotice(
            'pharmacy_submitted',
            'Pharmacy documents to check',
            "{$pharmacy->name} has uploaded documents to check.",
            route('admin.pharmacies.show', $pharmacy->id, false),
        );
        defer(fn () => rescue(fn () => Notification::send(
            Staff::whoCan('staff.facilities.verify'),
            $notice,
        )), "pharmacy-submitted-{$pharmacy->id}");
    }

    /** Tells the pharmacy about a decision. A mail problem must not undo the decision. */
    public function tellOwner(Pharmacy $pharmacy, string $title, string $message, bool $good): void
    {
        $notice = new PharmacyNotice('pharmacy_reviewed', $title, $message, route('pharmacy.profile', [], false), $good ? '#4CAF50' : '#E53935', true);
        defer(fn () => rescue(fn () => $pharmacy->owner?->notify($notice)));
    }
}
