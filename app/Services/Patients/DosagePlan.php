<?php

namespace App\Services\Patients;

/**
 * Reads the dosage and duration a doctor wrote, such as "1+0+1" for "7 days".
 *
 * Anything it cannot read with certainty gives no plan, so the patient sets the times instead.
 */
class DosagePlan
{
    /** @var array<int, list<string>> */
    private const TIMES_BY_DOSES_WRITTEN = [
        2 => ['08:00', '20:00'],
        3 => ['08:00', '14:00', '20:00'],
        4 => ['08:00', '13:00', '18:00', '22:00'],
    ];

    private const DAYS_PER_UNIT = [
        'day'    => 1,
        'দিন'    => 1,
        'week'   => 7,
        'সপ্তাহ' => 7,
        'month'  => 30,
        'মাস'    => 30,
    ];

    /**
     * @return list<array{time: string, amount: float}>
     */
    public static function doses(?string $dosage): array
    {
        $amount = '(?:\d+\s*\/\s*\d+|\d+(?:\.\d+)?|½)';

        if (! preg_match("/^\s*({$amount}(?:\s*\+\s*{$amount}){1,3})(?!\s*[+\d.\/])/u", self::latinDigits($dosage), $match)) {
            return [];
        }

        $amounts = array_map(self::amount(...), explode('+', $match[1]));
        $doses = [];

        foreach (self::TIMES_BY_DOSES_WRITTEN[count($amounts)] as $index => $time) {
            if ($amounts[$index] > 0) {
                $doses[] = ['time' => $time, 'amount' => $amounts[$index]];
            }
        }

        return $doses;
    }

    /**
     * Course length in days, using the longer end of a range such as "5-7 days".
     */
    public static function days(?string $duration): ?int
    {
        $units = implode('|', array_keys(self::DAYS_PER_UNIT));

        if (! preg_match("/^\s*(?:\d+\s*(?:-|–|to)\s*)?(\d+)\s*({$units})/iu", self::latinDigits($duration), $match)) {
            return null;
        }

        return ((int) $match[1] * self::DAYS_PER_UNIT[mb_strtolower($match[2])]) ?: null;
    }

    public static function isOngoing(?string $duration): bool
    {
        return preg_match('/continu|ongoing|long[\s-]?term|চলবে/iu', (string) $duration) === 1;
    }

    private static function amount(string $written): float
    {
        $written = trim($written);

        if ($written === '½') {
            return 0.5;
        }

        if (str_contains($written, '/')) {
            [$top, $bottom] = array_map('floatval', explode('/', $written));

            return $bottom > 0 ? $top / $bottom : 0.0;
        }

        return (float) $written;
    }

    private static function latinDigits(?string $text): string
    {
        return strtr((string) $text, array_combine(
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            array_map('strval', range(0, 9)),
        ));
    }
}
