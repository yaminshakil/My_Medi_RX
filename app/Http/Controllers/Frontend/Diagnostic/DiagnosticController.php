<?php

namespace App\Http\Controllers\Frontend\Diagnostic;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use Illuminate\Support\Str;
use Inertia\Inertia;

class DiagnosticController extends Controller
{
    public function index()
    {
        $userLat = request('latitude');
        $userLng = request('longitude');
        $division_id = request('division_id');
        $district_id = request('district_id');

        $query = Hospital::query()->where('verification_status', 'approved')->withCount('doctors');

        // If user location is available, calculate distance
        if ($userLat && $userLng) {
            $query->selectRaw(
                'hospitals.*, 
                (6371 * acos(
                    cos(radians(?)) * cos(radians(latitude)) 
                    * cos(radians(longitude) - radians(?)) 
                    + sin(radians(?)) * sin(radians(latitude))
                )) AS distance',
                [$userLat, $userLng, $userLat]
            )
                ->orderBy('distance', 'asc');
        }

        if ($division_id) {
            $query->where('division_id', $division_id);
        }

        if ($district_id) {
            $query->where('district_id', $district_id);
        }

        $hospitals = $query->paginate(12);
        // Notes between the hospital and the administrators are not public.
        $hospitals->makeHidden(['verification_note', 'verified_by', 'created_by', 'updated_by']);

        // If it's an AJAX/axios request, return JSON only
        if (request()->wantsJson()) {
            return response()->json($hospitals);
        }

        // Otherwise return Inertia page (first load)
        return Inertia::render('Frontend/Hospitals/Index', [
            'hospitals' => $hospitals,
        ]);
    }

    public function show(Hospital $hospital)
    {
        // $hospital = Hospital::findOrFail($id);
        $hospital->load([
            'doctors' => fn ($q) => $q->with(['profile', 'specialties', 'specialties.parent', 'chambers']),
            'services',
            'ratings.user',
            'offers',
            'offers.offerable',
        ]);

        return Inertia::render('Frontend/Hospitals/Show', [
            'hospital'      => $hospital,
            'averageRating' => round($hospital->ratings()->avg('stars'), 1),
            'seo'           => [
                'title'       => $hospital->hospital_name,
                'description' => Str::limit(strip_tags($hospital->hospital_description), 160),
                'image'       => $hospital->banner_url
                    ? asset('storage/'.$hospital->banner_url)
                    : asset('images/default-banner.jpg'),
                'url' => route('diagnostics.show', $hospital->uuid),
            ],
        ]);
    }
}
