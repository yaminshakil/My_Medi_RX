<?php

namespace App\Http\Controllers\Pharmacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacy\SavePharmacistRequest;
use App\Http\Requests\Pharmacy\SavePharmacyLicenseRequest;
use App\Models\Pharmacy;
use App\Services\Pharmacy\PharmacyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The pharmacy's own licences and pharmacists. Only an administrator verifies them. */
class PharmacyCredentialController extends Controller
{
    public function __construct(private PharmacyService $pharmacies) {}

    public function storeLicense(SavePharmacyLicenseRequest $request): RedirectResponse
    {
        $this->pharmacies->uploadLicenseDocument($request->user(), $request->safe()->except('document'), $request->file('document'));

        return to_route('pharmacy.profile')->with('success', 'Licence uploaded. An administrator will check it.');
    }

    public function licenseDocument(Request $request, int $license): StreamedResponse
    {
        return $this->file($this->pharmacy($request)->licenses()->findOrFail($license)->document);
    }

    public function destroyLicense(Request $request, int $license): RedirectResponse
    {
        $pharmacy = $this->pharmacy($request);
        $this->pharmacies->ensureNotSuspended($pharmacy);
        $license = $pharmacy->licenses()->findOrFail($license);

        if ($license->isVerified()) {
            return back()->withErrors(['credential' => 'A verified licence stays on record. Upload the renewed licence as a new one.']);
        }

        $license->delete();
        Storage::disk('local')->delete($license->document);

        return to_route('pharmacy.profile')->with('success', 'Licence removed.');
    }

    public function storePharmacist(SavePharmacistRequest $request): RedirectResponse
    {
        $this->pharmacies->addPharmacist(
            $this->pharmacy($request),
            $request->safe()->except('registration_document'),
            $request->file('registration_document'),
        );

        return to_route('pharmacy.profile')->with('success', 'Pharmacist added. An administrator will check the certificate.');
    }

    public function pharmacistDocument(Request $request, int $pharmacist): StreamedResponse
    {
        return $this->file($this->pharmacy($request)->pharmacists()->findOrFail($pharmacist)->registration_document);
    }

    public function destroyPharmacist(Request $request, int $pharmacist): RedirectResponse
    {
        $pharmacy = $this->pharmacy($request);
        $this->pharmacies->ensureNotSuspended($pharmacy);
        $pharmacist = $pharmacy->pharmacists()->findOrFail($pharmacist);

        if ($pharmacy->isApproved() && $pharmacist->isVerified()
            && $pharmacy->pharmacists()->verified()->whereKeyNot($pharmacist->id)->doesntExist()) {
            return back()->withErrors(['credential' => 'An approved pharmacy needs a verified pharmacist. Add the new pharmacist first and remove this one after they are verified.']);
        }

        $pharmacist->delete();
        Storage::disk('local')->delete($pharmacist->registration_document);

        return to_route('pharmacy.profile')->with('success', 'Pharmacist removed.');
    }

    private function pharmacy(Request $request): Pharmacy
    {
        return $request->user()->pharmacy ?? abort(404);
    }

    private function file(?string $path): StreamedResponse
    {
        abort_if(blank($path) || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }
}
