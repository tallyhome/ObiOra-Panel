<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameAllocation extends Model
{
    protected $fillable = [
        'server_id',
        'ip',
        'port',
        'assigned_game_server_id',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function label(): string
    {
        return $this->ip.':'.$this->port;
    }
}
