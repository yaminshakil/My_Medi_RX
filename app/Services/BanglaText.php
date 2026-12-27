<?php

namespace App\Services;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Throwable;

/** Text the server writes itself, in the language the visitor chose. */
class BanglaText
{
    /** How a notification writes a date: "5 Dec 2026" or "5 Dec 2026, 3:30 pm". */
    public const DATE = 'j M Y';

    public const DATE_TIME = 'j M Y, g:i a';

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

        return self::isOn() ? self::fullDate($date, 'j F') : $date->format('j M');
    }

    /** "৫ জানুয়ারি ২০২৭", spelled as the pages spell it. */
    public static function fullDate(DateTimeInterface $date, string $format = 'j F Y'): string
    {
        $text = Carbon::instance($date)->locale('bn')->translatedFormat($format);

        return self::digits(str_replace("\u{09DF}ারী", 'য়ারি', $text));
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
        // Older appointment notifications were saved as "Dec 5, 2026 at 3:30 PM".
        $text = preg_replace_callback(
            '/(?<=booked an appointment for )([A-Z][a-z]{2}) (\d{1,2}), (\d{4})(?: at (\d{1,2}:\d{2} [AP]M))?(?=\.$)/',
            fn (array $found): string => "{$found[2]} {$found[1]} {$found[3]}".(isset($found[4]) ? ', '.strtolower($found[4]) : ''),
            $text,
        );

        if (! self::isOn()) {
            return $text;
        }

        foreach (trans('notifications', [], 'bn') as $pattern => $bangla) {
            if (preg_match($pattern, $text, $found) === 1) {
                return preg_replace_callback('/:(\w+)/', fn (array $name): string => match ($name[1]) {
                    'date'  => self::date($found['date'] ?? ''),
                    'count' => self::digits($found['count'] ?? ''),
                    'items' => self::items($found['items'] ?? ''),
                    'role'  => self::ROLES[$found['role'] ?? ''] ?? ($found['role'] ?? ''),
                    default => $found[$name[1]] ?? '',
                }, $bangla);
            }
        }

        return $text;
    }

    private const ROLES = ['Admin' => 'অ্যাডমিন', 'Doctor' => 'ডাক্তার', 'Patient' => 'রোগী', 'Pharmacy' => 'ফার্মেসি', 'Hospital' => 'হাসপাতাল'];

    /** The medicines or blood units a notification lists, each with its own amount or date. */
    private static function items(string $text): string
    {
        $date = '\d{1,2} [A-Z][a-z]{2}(?: \d{4})?(?:,? \d{1,2}:\d{2}(?: [ap]m)?)?';

        return preg_replace_callback_array([
            '/ \((\d+) left\)/'                               => fn (array $found): string => ' ('.self::digits($found[1]).'টি বাকি)',
            '/ batch ([^,]+?)(?= expire)/'                    => fn (array $found): string => " (ব্যাচ {$found[1]})",
            "/ expires on ({$date})/"                         => fn (array $found): string => ' – মেয়াদ শেষ হবে '.self::date($found[1]),
            "/ expired on ({$date})/"                         => fn (array $found): string => ' – মেয়াদ শেষ হয়েছে '.self::date($found[1]),
            "/: (\d+) unit\(s\), earliest ({$date})/"         => fn (array $found): string => ': '.self::digits($found[1]).' ব্যাগ, প্রথম মেয়াদ শেষ '.self::date($found[2]),
            '/^(\d+) unit\(s\) expired and left stock\./'     => fn (array $found): string => self::digits($found[1]).' ব্যাগের মেয়াদ শেষ, স্টক থেকে বাদ দেওয়া হয়েছে।',
            '/Whole blood|Packed red cells|Platelets|Plasma/' => fn (array $found): string => self::BLOOD[$found[0]],
        ], $text);
    }

    private const BLOOD = ['Whole blood' => 'সম্পূর্ণ রক্ত', 'Packed red cells' => 'লোহিত কণিকা', 'Platelets' => 'প্লাটিলেট', 'Plasma' => 'প্লাজমা'];

    private static function date(string $text): string
    {
        try {
            $date = Carbon::parse(str_replace(' at ', ' ', $text));

            return self::fullDate($date, str_contains($text, ':') ? 'j F Y, A g:i' : 'j F Y');
        } catch (Throwable) {
            return $text;
        }
    }
}
