<?php

namespace App\Repositories\Doctors;

use App\Interfaces\Doctors\DoctorEducationRepositoryInterface;
use App\Models\DoctorEducation;

class DoctorEducationRepository implements DoctorEducationRepositoryInterface
{
    public function allForDoctor(int $doctorId)
    {
        return DoctorEducation::where('doctor_id', $doctorId)->get();
    }

    /**
     * Another doctor's entry is treated as not found.
     */
    public function findForDoctor(int $doctorId, int $id): DoctorEducation
    {
        return DoctorEducation::query()->where('doctor_id', $doctorId)->findOrFail($id);
    }

    public function create(array $data): DoctorEducation
    {
        return DoctorEducation::create($data);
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
