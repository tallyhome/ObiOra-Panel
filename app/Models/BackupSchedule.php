<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BackupType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupSchedule extends Model
{
    protected $fillable = [
        'server_id',
        'name',
        'type',
        'target',
        'frequency',
        'hour',
        'weekday',
        'is_active',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => BackupType::class,
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
            'hour' => 'integer',
            'weekday' => 'integer',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function isDue(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now = now();

        if ((int) $now->hour !== (int) $this->hour) {
            return false;
        }

        if ($this->last_run_at !== null && $this->last_run_at->isSameDay($now)) {
            return false;
        }

        if ($this->frequency === 'weekly') {
            $weekday = $this->weekday ?? 1;

            return (int) $now->dayOfWeekIso === (int) $weekday;
        }

        return true;
    }
}
