<?php

namespace App\Enums;

enum ActivityType: string
{
    case ENRICHMENT = 'potenziamento';
    case REMEDIAL = 'rinforzo';

    public function label(): string
    {
        return match ($this) {
            self::ENRICHMENT => 'Potenziamento',
            self::REMEDIAL => 'Rinforzo',
        };
    }

    public static function values(): string
    {
        return implode(',', array_column(self::cases(), 'value'));
    }
}
