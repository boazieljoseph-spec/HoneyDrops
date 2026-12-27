<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DevotionBlock extends Model
{
    public $timestamps = false;

    protected $fillable = ['translation_id', 'position', 'type', 'body'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
