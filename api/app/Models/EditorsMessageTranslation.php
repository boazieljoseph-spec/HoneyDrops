<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EditorsMessageTranslation extends Model
{
    protected $fillable = ['month_year', 'language_code', 'title', 'quote', 'quote_reference', 'content', 'source'];
}
