<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DevotionTranslation extends Model
{
    protected $fillable = ['devotion_date', 'language_code', 'read_verse', 'title', 'verse', 'source'];

    public function blocks(): HasMany
    {
        return $this->hasMany(DevotionBlock::class, 'translation_id')->orderBy('position');
    }
}
