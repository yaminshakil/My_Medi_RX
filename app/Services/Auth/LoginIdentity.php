<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * Finds the account behind what was typed on the login page: an email address or a mobile number.
 */
class LoginIdentity
{
    public static function find(string $typed): ?User
    {
        $typed = trim($typed);

        if (str_contains($typed, '@')) {
            return User::query()->where('email', $typed)->first();
        }

        $mobile = self::mobile($typed);

        if ($mobile === null) {
            return null;
        }

        // The number may have been saved in any of these forms. Two accounts sharing one is not proof of either.
        $matches = User::query()->whereIn('mobile', [$mobile, "88{$mobile}", "+88{$mobile}"])->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * A Bangladeshi mobile number as 01XXXXXXXXX, however it was written.
     */
    public static function mobile(?string $typed): ?string
    {
        $digits = strtr((string) $typed, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range('0', '9')));

        if (preg_match('/^(?:\+?88|0088)?(01[3-9]\d{8})$/', (string) preg_replace('/[\s()-]/', '', $digits), $match) !== 1) {
            return null;
        }

        return $match[1];
    }
}
