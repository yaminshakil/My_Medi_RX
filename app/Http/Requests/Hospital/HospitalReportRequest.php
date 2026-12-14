<?php

namespace App\Http\Requests\Hospital;

use App\Services\Hospitals\HospitalReportService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class HospitalReportRequest extends FormRequest
{
    /**
     * Days shown when no range is chosen: the last 30 days, today included.
     */
    public const DEFAULT_RANGE_DAYS = 30;

    /**
     * Ranges up to this many days are grouped by day by default, longer ones by month.
     */
    public const DAILY_GROUPING_MAX_DAYS = 62;

    /**
     * Which hospital the user may see is decided by the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'hospital_id' => ['nullable', 'integer'],
            'from'        => ['nullable', 'date_format:Y-m-d'],
            'to'          => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group_by'    => ['nullable', 'in:day,month'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.date_format'  => 'Enter the start date as YYYY-MM-DD.',
            'to.date_format'    => 'Enter the end date as YYYY-MM-DD.',
            'to.after_or_equal' => 'The end date must be on or after the start date.',
            'group_by.in'       => 'Group the report by day or by month.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->from()->greaterThan($this->to())) {
                    $validator->errors()->add('from', 'The start date must be on or before the end date.');

                    return;
                }

                if ($this->from()->diffInDays($this->to()) + 1 > HospitalReportService::MAX_RANGE_DAYS) {
                    $validator->errors()->add(
                        'from',
                        'Choose a date range of '.HospitalReportService::MAX_RANGE_DAYS.' days or less.'
                    );
                }
            },
        ];
    }

    public function to(): CarbonImmutable
    {
        return $this->filled('to')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->string('to')->toString())->startOfDay()
            : CarbonImmutable::today();
    }

    public function from(): CarbonImmutable
    {
        return $this->filled('from')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->string('from')->toString())->startOfDay()
            : $this->to()->subDays(self::DEFAULT_RANGE_DAYS - 1);
    }

    public function groupBy(): string
    {
        if ($this->filled('group_by')) {
            return $this->string('group_by')->toString();
        }

        return $this->from()->diffInDays($this->to()) + 1 > self::DAILY_GROUPING_MAX_DAYS ? 'month' : 'day';
    }
}
