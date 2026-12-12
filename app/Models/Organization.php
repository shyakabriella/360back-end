<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = ['name', 'type', 'legal_name', 'registration_number', 'email', 'phone', 'website', 'country'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function hotels(): HasMany
    {
        return $this->hasMany(Hotel::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMembership::class);
    }
}
