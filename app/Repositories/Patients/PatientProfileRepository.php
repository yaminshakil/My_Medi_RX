<?php

namespace App\Repositories\Patients;

use App\Interfaces\Patients\PatientProfileRepositoryInterface;
use App\Models\Patient;
use App\Services\Patients\PatientNumberService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class PatientProfileRepository implements PatientProfileRepositoryInterface
{
    protected $patientnumber;

    protected $user;

    public function __construct(PatientNumberService $patientnumber)
    {
        $this->patientnumber = $patientnumber;
        $this->user = Auth::user();
    }

    public function find(int $id): ?Patient
    {
        $patient = Patient::with('user', 'user.profileImage')->find($id);

        return $patient;
    }

    public function create(array $data): Patient
    {
        // The account already has its record, so sending the form fills that one in.
        $own = Patient::query()->where('user_id', $this->user->id)->first();

        if ($own !== null) {
            $this->update($own->id, $data);

            return $own->refresh();
        }

        $patientnumber = $this->patientnumber->generate();
        $data += ['patient_number' => $patientnumber];

        // The form sent twice at once still makes one record.
        $patient = Patient::query()->createOrFirst(['user_id' => $this->user->id], $data);

        if (isset($data['profile_image'])) {
            $profileImagePath = $data['profile_image']->store('profiles', 'public');
            $patient->profile_image()->create([
                'path' => $profileImagePath,
            ]);
        }

        return $patient;
    }

    public function update(int $id, array $data): bool
    {
        $patient = $this->find($id);
        if (isset($data['profile_image'])) {
            // Delete old image if exists
            if ($patient->profile_image) {
                Storage::disk('public')->delete($patient->profile_image->path);
                $patient->profile_image()->delete();
            }

            // Store new
            $path = $data['profile_image']->store('profiles', 'public');

            $patient->profile_image()->create([
                'path' => $path,
            ]);
        }

        return $patient ? $patient->update($data) : false;
    }

    public function delete(int $id): bool
    {
        $patient = $this->find($id);
        if ($patient && $patient->profile_image) {
            Storage::disk('public')->delete($patient->profile_image->path);
            $patient->profile_image()->delete();
        }

        return $patient ? (bool) $patient->delete() : false;
    }
}
