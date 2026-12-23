<?php

/*
|--------------------------------------------------------------------------
| Phone app
|--------------------------------------------------------------------------
|
| A fingerprint sign-in made in the phone app is accepted only from the
| published app. The app developer gives these values from the signing
| certificate; until then the app cannot use fingerprints, and the website
| works as before.
|
*/

return [
    'android_package' => env('ANDROID_APP_PACKAGE'),

    // SHA-256 of the signing certificate, "AB:CD:…"; several are separated by commas.
    'android_fingerprints' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANDROID_APP_FINGERPRINTS'))))),

    // "TEAMID.bundle.id"
    'ios_app_id' => env('IOS_APP_ID'),
];
