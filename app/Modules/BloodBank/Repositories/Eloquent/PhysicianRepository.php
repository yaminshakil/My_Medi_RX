<?php

namespace App\Modules\BloodBank\Repositories\Eloquent;

use App\Models\User;
use App\Modules\BloodBank\Models\Physician;
use App\Modules\BloodBank\Repositories\Contracts\PhysicianRepositoryInterface;
use App\Services\Hospitals\HospitalDoctors;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class PhysicianRepository implements PhysicianRepositoryInterface
{
    public function __construct(private readonly HospitalDoctors $doctors) {}

    public function active(): Collection
    {
        $this->addHospitalDoctors();

        return Physician::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'department']);
    }

    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $this->addHospitalDoctors();

        return Physician::query()
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")
                ->orWhere('license_no', 'like', "%{$s}%")
                ->orWhere('department', 'like', "%{$s}%")))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data): Physician
    {
        return Physician::create($data);
    }

    public function setActive(Physician $physician, bool $active): Physician
    {
        $physician->update(['is_active' => $active]);

        return $physician;
    }

    /** The hospital's own doctors can always be chosen as the attending physician. */
    private function addHospitalDoctors(): void
    {
        $hospital = Auth::user()?->hospital;

        if ($hospital === null) {
            return;
        }

        $this->doctors->query($hospital)
            ->whereNotIn('id', Physician::query()->whereNotNull('user_id')->select('user_id'))
            ->with(['doctor', 'departments' => fn ($query) => $query->where('departments.hospital_id', $hospital->id)])
            ->get()
            ->each(function (User $doctor) use ($hospital): void {
                $license = $doctor->doctor?->registration_no;

                // Someone may have typed this doctor in before they joined the doctor list.
                $typed = $license === null ? null : Physician::query()->where('license_no', $license)->first();

                if ($typed !== null) {
                    $typed->update(['user_id' => $doctor->id]);

                    return;
                }

                Physician::query()->createOrFirst(
                    ['hospital_id' => $hospital->id, 'user_id' => $doctor->id],
                    ['name' => $doctor->name, 'license_no' => $license, 'department' => $doctor->departments->first()?->name],
                );
            });
    }
}
