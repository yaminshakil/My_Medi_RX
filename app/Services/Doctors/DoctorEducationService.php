<?php

namespace App\Services\Doctors;

use App\Interfaces\Doctors\DoctorEducationRepositoryInterface;
use App\Models\DoctorEducation;

class DoctorEducationService
{
    protected $educationRepo;

    public function __construct(DoctorEducationRepositoryInterface $educationRepo)
    {
        $this->educationRepo = $educationRepo;
    }

    public function listByDoctor(int $doctorId)
    {
        return $this->educationRepo->allForDoctor($doctorId);
    }

    public function findForDoctor(int $doctorId, int $id): DoctorEducation
    {
        return $this->educationRepo->findForDoctor($doctorId, $id);
    }

    public function createForDoctor(int $doctorId, array $data)
    {
        $data['doctor_id'] = $doctorId;

        return $this->educationRepo->create($data);
    }

    public function update(int $doctorId, int $id, array $data)
    {
        return $this->educationRepo->update($doctorId, $id, $data);
    }

    public function delete(int $doctorId, int $id)
    {
        return $this->educationRepo->delete($doctorId, $id);
    }
}
