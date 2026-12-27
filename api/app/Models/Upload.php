<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Upload extends Model
{
    protected $fillable = [
        'uuid', 'kind', 'disk', 'path', 'original_name', 'mime', 'size', 'sha256',
        'language_code', 'month', 'year', 'status', 'extracted', 'warnings', 'error',
        'imported_at', 'imported_by',
    ];

    protected function casts(): array
    {
        return [
            'extracted' => 'array',
            'warnings' => 'array',
            'imported_at' => 'datetime',
            'month' => 'integer',
            'year' => 'integer',
            'size' => 'integer',
        ];
    }
}
