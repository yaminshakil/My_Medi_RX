<?php

namespace App\Services\Doctors;

use App\Interfaces\Doctors\DoctorExperienceRepositoryInterface;
use App\Models\DoctorExperience;

class DoctorExperienceService
{
    protected $experienceRepo;

    public function __construct(DoctorExperienceRepositoryInterface $experienceRepo)
    {
        $this->experienceRepo = $experienceRepo;
    }

    public function listByDoctor(int $doctorId)
    {
        return $this->experienceRepo->allForDoctor($doctorId);
    }

    public function findForDoctor(int $doctorId, int $id): DoctorExperience
    {
        return $this->experienceRepo->findForDoctor($doctorId, $id);
    }

    public function createForDoctor(int $doctorId, array $data)
    {
        $data['doctor_id'] = $doctorId;

        return $this->experienceRepo->create($data);
    }

    public function update(int $doctorId, int $id, array $data)
    {
        return $this->experienceRepo->update($doctorId, $id, $data);
    }

    public function delete(int $doctorId, int $id)
    {
        return $this->experienceRepo->delete($doctorId, $id);
    }
}
