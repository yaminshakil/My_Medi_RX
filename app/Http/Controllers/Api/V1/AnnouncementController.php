<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\ApiResponseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The notices the app shows to the signed-in user. */
class AnnouncementController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $language = $request->query('lang', $request->user()->locale ?? 'en') === 'bn' ? 'bn' : 'en';

        return ApiResponseService::success(
            Announcement::query()->current()->for($request->user())->where('show_banner', true)->latest('starts_at')->limit(20)->get()
                ->map(fn (Announcement $announcement): array => $announcement->inLanguage($language)),
            'Announcements retrieved successfully.',
        );
    }
}
