<?php

namespace App\Services;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Throwable;

/** Text the server writes itself, in the language the visitor chose. */
class BanglaText
{
    public static function isOn(): bool
    {
        return app()->getLocale() === 'bn';
    }

    public static function choose(string $english, string $bangla): string
    {
        return self::isOn() ? $bangla : $english;
    }

    /** "15 Dec", or "১৫ ডিসেম্বর". */
    public static function dayAndMonth(?DateTimeInterface $date): string
    {
        if ($date === null) {
            return '';
        }

        return self::isOn() ? self::digits(Carbon::instance($date)->translatedFormat('j F')) : $date->format('j M');
    }

    public static function digits(string|int $text): string
    {
        return strtr((string) $text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    /**
     * Notifications are stored in English; anything without a translation stays as it is.
     */
    public static function notification(string $text): string
    {
        if (! self::isOn()) {
            return $text;
        }

        foreach (trans('notifications', [], 'bn') as $pattern => $bangla) {
            if (preg_match($pattern, $text, $found) === 1) {
                return preg_replace_callback('/:(\w+)/', fn (array $name): string => match ($name[1]) {
                    'date'  => self::date($found['date'] ?? ''),
                    'count' => self::digits($found['count'] ?? ''),
                    'role'  => self::ROLES[$found['role'] ?? ''] ?? ($found['role'] ?? ''),
                    default => $found[$name[1]] ?? '',
                }, $bangla);
            }
        }

        return $text;
    }

    private const ROLES = ['Admin' => 'অ্যাডমিন', 'Doctor' => 'ডাক্তার', 'Patient' => 'রোগী', 'Pharmacy' => 'ফার্মেসি', 'Hospital' => 'হাসপাতাল'];

    private static function date(string $text): string
    {
        try {
            $date = Carbon::parse(str_replace(' at ', ' ', $text));

            return self::digits($date->translatedFormat(str_contains($text, ':') ? 'j F Y, A g:i' : 'j F Y'));
        } catch (Throwable) {
            return $text;
        }
    }
}
