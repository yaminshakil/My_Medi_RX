<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Services\Doctors\SignatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SignatureController extends Controller
{
    public function __construct(private readonly SignatureService $signatures) {}

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'signature' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:1024', 'dimensions:min_width=100,min_height=30,max_width=3000,max_height=3000'],
        ], [
            'signature.dimensions' => 'The picture must be between 100 × 30 and 3000 × 3000 pixels.',
            'signature.max'        => 'The picture must be 1 MB or smaller.',
        ]);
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
