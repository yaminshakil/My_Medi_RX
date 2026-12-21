<?php

namespace App\Services\Hospital;

use App\Models\Hospital;
use App\Models\Pharmacy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Registered hospitals, clinics and approved pharmacies around a point.
 */
class NearestMedicalFacilityService
{
    private const EARTH_RADIUS_KM = 6371;

    private const KM_PER_DEGREE = 111;

    /**
     * @return Collection<int, Hospital|Pharmacy> Nearest first, each with a distance_km attribute
     */
    public function search(
        float $latitude,
        float $longitude,
        float $radius = 5,
        ?string $query = null,
    ): Collection {
        $term = filled($query) ? '%'.addcslashes(trim($query), '%_\\').'%' : null;
        // A rough square first, so the database can skip far away places.
        $latitudes = [$latitude - $radius / self::KM_PER_DEGREE, $latitude + $radius / self::KM_PER_DEGREE];
        $width = $radius / (self::KM_PER_DEGREE * max(cos(deg2rad($latitude)), 0.01));
        $longitudes = [$longitude - $width, $longitude + $width];

        $hospitals = Hospital::query()
            ->with('hospitalType')
            ->where('status', 1)
            ->whereBetween('latitude', $latitudes)
            ->whereBetween('longitude', $longitudes)
            ->when($term, fn (Builder $builder) => $builder->where(fn (Builder $search) => $search
                ->where('hospital_name', 'like', $term)
                ->orWhere('address', 'like', $term)
                ->orWhere('registration_no', 'like', $term)
                ->orWhere('phone_number', 'like', $term)
                ->orWhere('mobile_number', 'like', $term)
                ->orWhereHas('hospitalType', fn (Builder $type) => $type->where('name', 'like', $term))))
            ->get();

        $pharmacies = Pharmacy::query()
            ->approved()
            ->whereHas('address', fn (Builder $address) => $address
                ->whereBetween('latitude', $latitudes)
                ->whereBetween('longitude', $longitudes))
            ->with('address')
            ->when($term, fn (Builder $builder) => $builder->where(fn (Builder $search) => $search
                ->where('name', 'like', $term)
                ->orWhere('phone', 'like', $term)
                ->orWhereHas('address', fn (Builder $address) => $address
                    ->where('address_line_1', 'like', $term)
                    ->orWhere('district', 'like', $term)
                    ->orWhere('upazila', 'like', $term))))
            ->get();

        return $hospitals->toBase()
            ->concat($pharmacies)
            ->each(function (Hospital|Pharmacy $place) use ($latitude, $longitude): void {
                $position = $place instanceof Pharmacy ? $place->address : $place;
                $place->setAttribute('distance_km', $this->distance($latitude, $longitude, (float) $position->latitude, (float) $position->longitude));
            })
            ->filter(fn (Hospital|Pharmacy $place): bool => $place->distance_km <= $radius)
            ->sortBy('distance_km')
            ->values();
    }

    private function distance(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): float
    {
        $latitude = deg2rad($toLatitude - $fromLatitude) / 2;
        $longitude = deg2rad($toLongitude - $fromLongitude) / 2;
        $chord = sin($latitude) ** 2 + cos(deg2rad($fromLatitude)) * cos(deg2rad($toLatitude)) * sin($longitude) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1, sqrt($chord)));
    }
}
