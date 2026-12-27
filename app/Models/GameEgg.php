<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameEgg extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'docker_image',
        'default_port',
        'env',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'env' => 'array',
            'is_active' => 'boolean',
            'default_port' => 'integer',
        ];
    }

    public function servers(): HasMany
    {
        return $this->hasMany(GameServer::class);
    }
}
