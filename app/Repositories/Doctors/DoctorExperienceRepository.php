<?php

namespace App\Repositories\Doctors;

use App\Interfaces\Doctors\DoctorExperienceRepositoryInterface;
use App\Models\DoctorExperience;

class DoctorExperienceRepository implements DoctorExperienceRepositoryInterface
{
    public function allForDoctor(int $doctorId)
    {
        return DoctorExperience::where('doctor_id', $doctorId)->get();
    }

    /**
     * Another doctor's entry is treated as not found.
     */
    public function findForDoctor(int $doctorId, int $id): DoctorExperience
    {
        return DoctorExperience::query()->where('doctor_id', $doctorId)->findOrFail($id);
    }

    public function create(array $data): DoctorExperience
    {
        return DoctorExperience::create($data);
    }

    public function update(int $doctorId, int $id, array $data): bool
    {
        return $this->findForDoctor($doctorId, $id)->update($data);
    }

    public function delete(int $doctorId, int $id): bool
    {
        return (bool) $this->findForDoctor($doctorId, $id)->delete();
    }
}
