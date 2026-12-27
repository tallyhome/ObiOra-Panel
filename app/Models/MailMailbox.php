<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailMailbox extends Model
{
    protected $fillable = [
        'mail_domain_id',
        'local_part',
        'quota_mb',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'quota_mb' => 'integer',
        ];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(MailDomain::class, 'mail_domain_id');
    }

    public function email(): string
    {
        return $this->local_part.'@'.($this->domain?->domain ?? '');
    }
}
