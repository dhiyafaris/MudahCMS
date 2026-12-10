<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AddonState extends Model
{
    protected $table = 'addons';

    protected $fillable = [
        'slug',
        'is_enabled',
        'config',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'config' => 'array',
        ];
    }
}
