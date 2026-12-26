<?php

namespace App\Repositories\Patients;

use App\Interfaces\Patients\PatientRepositoryInterface;
use App\Models\Patient;
use App\Models\User;
use App\Services\Patients\PatientNumberService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class PatientRepository implements PatientRepositoryInterface
{
    protected $patientnumber;

    protected $user;

    public function __construct(PatientNumberService $patientnumber)
    {
        $this->patientnumber = $patientnumber;
        $this->user = Auth::user();
    }

    public function all($search, $sortBy, $sortDirection, $perPage, array $filters = []): LengthAwarePaginator
    {
        $patients = Patient::query()
        // Eager load relations to avoid N+1 queries
            ->with([
                'vitals' => fn ($query) => $query->latest()->limit(1),
                'prescriptions',
                'profile_image',
            ]);

        // A doctor browses their own patients. Anyone else must be looked up by mobile number, patient ID or name.
        $viewer = Auth::user();
        if ($viewer?->hasRole('Doctor') && ! $viewer->hasRole('Admin')) {
            $patients->where(fn ($query) => $query
                ->treatedBy($viewer->id)
                ->when($search, fn ($query) => $query->orWhere(fn ($query) => $query->matching((string) $search))));
        }

        if ($search) {
            $patients->where(
                fn ($query) => $query->where('name', 'like', "%{$search}%")
                    ->orWhere('patient_number', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere(fn ($query) => $query->matching((string) $search))
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
            );
        }

        foreach (['gender', 'blood_group'] as $field) {
            $patients->when($filters[$field] ?? null, fn ($query, $value) => $query->where($field, $value));
        }

        if (in_array($sortBy, ['patient_number', 'name', 'phone', 'gender', 'address', 'city', 'created_at'])) {
            $patients->orderBy($sortBy, $sortDirection);
        } else {
            $patients->latest();
        }

        return $patients->paginate($perPage)->withQueryString();
    }

    public function find(int $id): ?Patient
    {
        return Patient::find($id);
    }

    public function create(array $data): Patient
    {
        // An account has one patient record; someone sharing its number gets a record of their own.
        $user = User::query()
            ->where(fn ($query) => $query->where('mobile', $data['phone'])->orWhere('email', $data['email']))
            ->where(fn ($query) => $query->whereDoesntHave('patient')->orWhereHas('patient', fn ($query) => $query->where('age', '')))
            ->with('patient')
            ->get()
            ->first(fn (User $user): bool => $user->patient?->isUntouched() ?? true);

        // The empty record made with the account is the one to fill in.
        if ($user?->patient) {
            $this->update($user->patient->id, array_filter($data, fn (mixed $value): bool => $value !== null));

            return $user->patient->refresh();
        }

        if ($user?->id) {
            $data += ['user_id' => $user->id];
        }

        $patientnumber = $this->patientnumber->generate();
        $data += ['patient_number' => $patientnumber];

        $patient = Patient::create($data);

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

        return $patient ? (bool) $patient->delete() : false;
    }
}
