<?php

namespace App\Interfaces\Eprescriptions;

use App\Models\Prescription;

interface PrescriptionRepositoryInterface
{
    public function all($filters, $parPage);

    public function find($id);

    public function store(array $data);

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data): Prescription;

    public function delete($id);

    public function getAllMedicine();

    public function searchPatients(?string $search, ?int $patientId = null);

    public function saveAndNewPrescription();

    public function getPrescriMedication($id);
}
