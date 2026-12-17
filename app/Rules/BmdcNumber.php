<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A Bangladesh Medical & Dental Council registration number: "A-" and digits
 * for doctors (MBBS), "B-" and digits for dentists (BDS), e.g. A-12345.
 */
class BmdcNumber implements ValidationRule
{
    public const EXAMPLE = 'A-12345';

    private const PATTERN = '/^[AB]-\d{1,6}$/';

    /**
     * Brings common ways of typing the number to one form: " a 12345 ",
     * "A12345" and "a-12345" all become "A-12345". Anything else is returned
     * trimmed, for the rule to reject.
     */
    public static function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        if (preg_match('/^([AaBb])\s*-?\s*(\d+)$/', $value, $parts) === 1) {
            return strtoupper($parts[1]).'-'.$parts[2];
        }

        return $value;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1) {
            $fail('Enter your BMDC registration number as it appears on your certificate, for example '.self::EXAMPLE.' (doctors) or B-1234 (dentists).');
        }
    }
}
