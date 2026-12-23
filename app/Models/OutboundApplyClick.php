<?php

namespace App\Models;

use App\Enums\ApplyClickType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutboundApplyClick extends Model
{
    public const CREATED_AT = 'clicked_at';

    public const UPDATED_AT = null;

    protected $fillable = ['event_type'];

    protected function casts(): array
    {
        return [
            'clicked_at' => 'datetime',
            'event_type' => ApplyClickType::class,
        ];
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class)->withTrashed();
    }
}
