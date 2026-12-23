<?php

namespace App\Repositories;

use App\Http\Resources\HospitalResource;
use App\Interfaces\HospitalRepositoryInterface;
use App\Models\Hospital;
use App\Models\HospitalType;
use App\Services\Admin\Staff;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class HospitalRepository implements HospitalRepositoryInterface
{
    public function getAllHospital($perPage = 10, $search = null, $verification_status = null, ?bool $isActive = null, bool $withApproved = false)
    {
        $user = auth()->user();

        $hospitals = Hospital::query()
            ->with('hospitalType')

            // Admins, and staff who check facilities, see all; a hospital account sees only its own,
            // and people looking for a hospital in the app also see the approved ones
            ->when(
                ! Staff::can($user, 'staff.facilities.verify'),
                fn ($query) => $query->where(fn ($query) => $query
                    ->where('created_by', $user->id)
                    ->when($withApproved, fn ($query) => $query->orWhere(fn ($query) => $query->approved())))
            )

            ->when(
                $search,
                fn ($query, $search) => $query->where(function ($q) use ($search) {
                    $q->where('hospital_name', 'like', "%{$search}%")
                        ->orWhere('mobile_number', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })
            )

            ->when(
                $verification_status,
                fn ($query, $status) => $query->where('verification_status', $status)
            )

            ->when($isActive !== null, fn ($query) => $query->where('status', $isActive))

            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return HospitalResource::collection($hospitals);
    }

    public function getHospital()
    {
        return HospitalResource::collection(Hospital::orderBy('sort_order', 'ASC')->get());
    }

    public function getHospitalById($uuid)
    {
        $hospital = Hospital::where('uuid', $uuid)->get();
        $hospital->load([
            // Shown to every signed-in user of the app, so no phone numbers or documents.
            'doctors' => fn ($query) => $query
                ->select(['users.id', 'users.uuid', 'users.name'])
                ->wherePivotNull('ended_at')
                ->with(['doctor:id,user_id,designation,registration_no', 'specialties.parent']),
        ]);

        return HospitalResource::collection($hospital);
    }

    public function createHospital($data)
    {
        $hospital = null;
        DB::transaction(function () use ($data, &$hospital) {
            $hospital = new Hospital;
            $hospital->hospital_name = $data['hospital_name'];
            $hospital->hospital_type_id = $data['hospital_type_id'];
            $hospital->address = $data['address'];
            $hospital->hospital_description = $data['hospital_description'] ?? null;
            $hospital->email = $data['hospital_email'] ?? $data['email'] ?? null;
            $hospital->mobile_number = $data['mobile_number'] ?? null;
            $hospital->emergency_contact = $data['emergency_contact'] ?? null;
            $hospital->phone_number = $data['phone_number'] ?? null;
            if (! empty($data['hospital_logo']) && $data['hospital_logo'] instanceof UploadedFile) {
                $hospital->hospital_logo = $data['hospital_logo']->store('hospitals', 'public');
            }
            if (! empty($data['banner_url']) && $data['banner_url'] instanceof UploadedFile) {
                $hospital->banner_url = $data['banner_url']->store('hospitals', 'public');
            }
            $hospital->district_id = $data['district_id'] ?? null;
            $hospital->thana_id = $data['thana_id'] ?? null;
            $hospital->division_id = $data['division_id'] ?? null;
            $hospital->hospital_url = $data['hospital_url'] ?? null;
            $hospital->latitude = $data['latitude'] ?? null;
            $hospital->longitude = $data['longitude'] ?? null;
            $hospital->registration_no = $data['registration_no'] ?? null;
            $hospital->service_time = $data['service_time'] ?? null;
            $hospital->organization_notice = $data['organization_notice'] ?? null;
            $hospital->sort_order = 0;
            $hospital->status = 0; // Set default status to inactive
            $hospital->verification_status = 'pending'; // Set default verification status to pending
            $hospital->created_by = Auth::user()->id;
            $hospital->save();
        });

        return $hospital;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateHospital($data, $id)
    {
        $hospital = Hospital::query()->findOrFail($id);

        foreach (['hospital_logo', 'banner_url'] as $picture) {
            $previous = $hospital->getRawOriginal($picture);

            if (($data[$picture] ?? null) instanceof UploadedFile) {
                $data[$picture] = $data[$picture]->store('hospitals', 'public');

                if ($previous) {
                    Storage::disk('public')->delete($previous);
                }
            } else {
                unset($data[$picture]);
            }
        }

        if (array_key_exists('hospital_email', $data)) {
            $data['email'] = $data['hospital_email'];
        }

        // Only an administrator decides where a hospital stands in the list.
        if (! Auth::user()->hasRole('Admin')) {
            unset($data['sort_order']);
        }

        return $hospital->update([...Arr::only($data, $hospital->getFillable()), 'updated_by' => Auth::id()]);
    }

    public function deleteHospital($id)
    {
        return Hospital::query()->findOrFail($id)->delete();
    }

    public function getAllHospitalType()
    {
        return HospitalType::where('status', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);
    }

    public function find(int $id)
    {
        return Hospital::query()->find($id);
    }
}
