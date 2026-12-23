<?php

namespace App\Http\Controllers\Frontend\Diagnostic;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use Illuminate\Http\JsonResponse;

class DiagnosticController extends Controller
{
    /** Approved hospitals as data; the public list has no web page of its own. */
    public function index(): JsonResponse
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

        return response()->json($hospitals);
    }
}
