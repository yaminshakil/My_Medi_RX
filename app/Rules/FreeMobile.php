<?php

namespace App\Rules;

use App\Models\User;
use App\Services\Auth\LoginIdentity;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An 11-digit mobile number that no other account uses. Older accounts may
 * hold the same number with the country code.
 */
class FreeMobile implements ValidationRule
{
    public function __construct(private readonly ?int $ownerId = null) {}

    /** The number as it is stored, or what was typed when it is no mobile number. */
    public static function clean(?string $value): ?string
    {
        return blank($value) ? null : (LoginIdentity::mobile($value) ?? $value);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^01[3-9]\d{8}$/', $value) !== 1) {
            $fail('Enter an 11-digit mobile number, for example 01712345678.');

            return;
        }

        $taken = User::query()
            ->when($this->ownerId, fn ($query) => $query->whereKeyNot($this->ownerId))
            ->whereIn('mobile', [$value, "88{$value}", "+88{$value}"])
            ->exists();

        if ($taken) {
            $fail('Another account already uses this mobile number.');
        }
    }
}
