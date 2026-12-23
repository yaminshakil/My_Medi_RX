<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\SignatureRequest;
use App\Services\Doctors\SignatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SignatureController extends Controller
{
    public function __construct(private readonly SignatureService $signatures) {}

    public function store(SignatureRequest $request): RedirectResponse
    {
        $doctor = $request->user()->doctor;
        abort_if($doctor === null, 404);
        $this->signatures->save($doctor, $request->file('signature'));

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $doctor = $request->user()->doctor;
        abort_if($doctor === null, 404);
        $this->signatures->remove($doctor);

        return back();
    }
}
