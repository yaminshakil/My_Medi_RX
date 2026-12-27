<?php

namespace App\Enums;

/**
 * What kind of file a patient document is.
 */
enum PatientDocumentCategory: string
{
    case LabReport = 'lab_report';
    case Imaging = 'imaging';
    case PreviousReport = 'previous_report';
    case Referral = 'referral';
    case Consent = 'consent';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::LabReport      => 'Lab report',
            self::Imaging        => 'Imaging (X-ray, CT, MRI, ultrasound)',
            self::PreviousReport => 'Previous report',
            self::Referral       => 'Referral letter',
            self::Consent        => 'Consent form',
            self::Other          => 'Other',
        };
    }

    public function banglaLabel(): string
    {
        return match ($this) {
            self::LabReport      => 'ল্যাব রিপোর্ট',
            self::Imaging        => 'ইমেজিং (এক্স-রে, সিটি, এমআরআই, আল্ট্রাসাউন্ড)',
            self::PreviousReport => 'আগের রিপোর্ট',
            self::Referral       => 'রেফারেল চিঠি',
            self::Consent        => 'সম্মতিপত্র',
            self::Other          => 'অন্যান্য',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $category): array => ['value' => $category->value, 'label' => $category->label()],
            self::cases(),
        );
    }
}
