<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Like "exists", but through the model, so its limits on who sees what apply.
 */
class VisibleRecord implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $where
     */
    public function __construct(private readonly string $model, private readonly array $where = []) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || ! $this->model::query()->whereKey((int) $value)->where($this->where)->exists()) {
            $fail('validation.exists')->translate();
        }
    }
}
