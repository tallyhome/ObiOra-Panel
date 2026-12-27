<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameServer extends Model
{
    protected $fillable = [
        'server_id',
        'game_egg_id',
        'game_allocation_id',
        'name',
        'container_name',
        'status',
        'memory_mb',
        'env',
    ];

    protected function casts(): array
    {
        return [
            'env' => 'array',
            'memory_mb' => 'integer',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function egg(): BelongsTo
    {
        return $this->belongsTo(GameEgg::class, 'game_egg_id');
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(GameAllocation::class, 'game_allocation_id');
    }
}
