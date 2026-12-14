<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ImportStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';

    case Processing = 'processing';

    case Completed = 'completed';

    case Incomplete = 'incomplete';

    case Skipped = 'skipped';

    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'In afwachting',
            self::Processing => 'Bezig',
            self::Completed => 'Voltooid',
            self::Incomplete => 'Onvolledig',
            self::Skipped => 'Overgeslagen',
            self::Failed => 'Mislukt',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::Failed => 'danger',
            self::Incomplete => 'warning',
            self::Processing => 'info',
            default => 'gray',
        };
    }
}
