<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The files Android and iOS read to trust the published phone app with this site's fingerprints. */
class AppLinkController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $app = config('mobile_app');

        if ($request->routeIs('app-links.ios')) {
            abort_if(blank($app['ios_app_id']), 404);

            return response()->json(['webcredentials' => ['apps' => [$app['ios_app_id']]]]);
        }

        abort_if(blank($app['android_package']) || $app['android_fingerprints'] === [], 404);

        return response()->json([[
            'relation' => ['delegate_permission/common.get_login_creds'],
            'target'   => [
                'namespace'                => 'android_app',
                'package_name'             => $app['android_package'],
                'sha256_cert_fingerprints' => $app['android_fingerprints'],
            ],
        ]], options: JSON_UNESCAPED_SLASHES);
    }
}
