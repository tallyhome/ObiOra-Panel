<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailDomain extends Model
{
    protected $fillable = [
        'server_id',
        'domain',
        'dkim_enabled',
        'dkim_selector',
        'dkim_public_key',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'dkim_enabled' => 'boolean',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function mailboxes(): HasMany
    {
        return $this->hasMany(MailMailbox::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(MailAlias::class);
    }
}
