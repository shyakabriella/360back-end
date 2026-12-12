<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BusinessProfile extends Model
{
    protected $fillable = [
        'organization_id',
        'business_type',
        'structure',
        'display_name',
        'legal_name',
        'registration_number',
        'tax_number',
        'email',
        'phone',
        'website',
        'description',
        'address',
        'country',
        'timezone',
        'currency',
        'language',
        'primary_color',
        'secondary_color',
    ];

    protected $hidden = [
        'logo_path',
        'cover_path',
    ];

    protected function casts(): array
    {
        return [
            'onboarding_step' => 'integer',
            'enabled_modules' => 'array',
            'invitation_attempts' => 'integer',
            'invitation_last_attempt_at' => 'datetime',
            'invitation_sent_at' => 'datetime',

            'onboarding_completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (BusinessProfile $profile): void {
            $profile->public_id ??= (string) Str::ulid();

            $profile->business_reference ??=
                'IRP-'.strtoupper((string) Str::ulid());
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function hasCompletedOnboarding(): bool
    {
        return $this->onboarding_status === 'completed'
            && $this->onboarding_completed_at !== null;
    }
}
