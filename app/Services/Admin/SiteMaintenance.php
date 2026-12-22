<?php

namespace App\Services\Admin;

use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * The switch that closes the website and app to everyone except staff.
 */
class SiteMaintenance
{
    private const KEYS = ['maintenance_on', 'maintenance_message', 'maintenance_message_bn', 'maintenance_until'];

    /**
     * @return array{on: bool, message: ?string, message_bn: ?string, until: ?string}
     */
    public function status(): array
    {
        $saved = Setting::query()->whereIn('meta_key', self::KEYS)->toBase()->pluck('meta_value', 'meta_key');
        $until = $saved->get('maintenance_until') ? CarbonImmutable::parse($saved['maintenance_until']) : null;

        return [
            // A planned end reopens the site by itself.
            'on'         => $saved->get('maintenance_on') === '1' && ($until === null || $until->isFuture()),
            'message'    => $saved->get('maintenance_message') ?: null,
            'message_bn' => $saved->get('maintenance_message_bn') ?: null,
            'until'      => $until?->isFuture() ? $until->toIso8601String() : null,
        ];
    }

    /**
     * @param  array{on: bool, message?: ?string, message_bn?: ?string, until?: ?string}  $data
     */
    public function save(array $data): void
    {
        Setting::setValue('maintenance_on', $data['on'] ? '1' : '0');
        Setting::setValue('maintenance_message', $data['message'] ?? '');
        Setting::setValue('maintenance_message_bn', $data['message_bn'] ?? '');
        Setting::setValue('maintenance_until', ! empty($data['until']) ? CarbonImmutable::parse($data['until'])->toDateTimeString() : '');
    }
}
