<?php

namespace App\Enums;

/**
 * Where a patient is in the OPD queue for one doctor on one day.
 */
enum QueueTokenStatus: string
{
    case Waiting = 'waiting';
    case Called = 'called';
    case InConsultation = 'in_consultation';
    case Completed = 'completed';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Waiting        => 'Waiting',
            self::Called         => 'Called',
            self::InConsultation => 'In consultation',
            self::Completed      => 'Completed',
            self::Skipped        => 'Skipped',
            self::Cancelled      => 'Cancelled',
        };
    }

    /**
     * The statuses a token may move to from this one.
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Waiting                    => [self::Called, self::Skipped, self::Cancelled],
            self::Called                     => [self::InConsultation, self::Waiting, self::Skipped, self::Cancelled],
            self::InConsultation             => [self::Completed],
            self::Skipped                    => [self::Waiting, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canMoveTo(self $status): bool
    {
        return in_array($status, $this->nextStatuses(), true);
    }

    /**
     * Whether the patient still occupies the doctor (called or being seen).
     */
    public function isWithDoctor(): bool
    {
        return $this === self::Called || $this === self::InConsultation;
    }
}
