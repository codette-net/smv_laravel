<?php

namespace App\Enums;

enum LogoDisplayMode: string
{
    case Circle = 'circle';
    case Wide = 'wide';

    public const HELP = 'Gebruik Rond voor vierkante logo\'s en Breed voor liggende logo\'s. Het originele bestand blijft behouden.';

    public static function options(): array
    {
        return [
            self::Circle->value => 'Rond logo',
            self::Wide->value => 'Breed logo',
        ];
    }
}
