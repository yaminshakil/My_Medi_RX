<?php

namespace App\Enums;

/**
 * The sections of a patient's long-term medical history.
 */
enum MedicalHistoryCategory: string
{
    case ChronicCondition = 'chronic_condition';
    case Allergy = 'allergy';
    case Surgery = 'surgery';
    case FamilyHistory = 'family_history';
    case Lifestyle = 'lifestyle';

    public function label(): string
    {
        return match ($this) {
            self::ChronicCondition => 'Chronic condition',
            self::Allergy          => 'Allergy',
            self::Surgery          => 'Past surgery or procedure',
            self::FamilyHistory    => 'Family history',
            self::Lifestyle        => 'Lifestyle and habits',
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
