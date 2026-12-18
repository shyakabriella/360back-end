<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class MaintenanceFile extends Model
{
    use HasUlids;

    protected $hidden = ['content'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }
}
