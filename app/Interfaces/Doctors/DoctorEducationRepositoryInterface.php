<?php

namespace App\Interfaces\Doctors;

use App\Models\DoctorEducation;

interface DoctorEducationRepositoryInterface
{
    public function allForDoctor(int $doctorId);

    public function findForDoctor(int $doctorId, int $id): DoctorEducation;

    public function create(array $data): DoctorEducation;

    public function update(int $doctorId, int $id, array $data): bool;

    public function delete(int $doctorId, int $id): bool;
}
