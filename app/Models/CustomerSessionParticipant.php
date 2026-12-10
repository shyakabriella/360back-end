<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CustomerSessionParticipant extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(
            function (CustomerSessionParticipant $participant) {
                $participant->public_id ??=
                    (string) Str::ulid();
            }
        );
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function customerSession(): BelongsTo
    {
        return $this->belongsTo(CustomerSession::class);
    }

    public function hasValidCredential(): bool
    {
        return $this->status === 'active'
            && $this->revoked_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
