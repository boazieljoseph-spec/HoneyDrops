<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookExtra extends Model
{
    protected $fillable = [
        'month_year',
        'language_code',
        'kind',
        'verse',
        'verse_reference',
        'title',
        'message',
        'image_path',
    ];

    public function hasContent(): bool
    {
        foreach (['verse', 'verse_reference', 'title', 'message', 'image_path'] as $field) {
            if (trim((string) ($this->{$field} ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{verse: string, verse_reference: string, title: string, message: string}
     */
    public function fields(): array
    {
        return [
            'verse' => (string) ($this->verse ?? ''),
            'verse_reference' => (string) ($this->verse_reference ?? ''),
            'title' => (string) ($this->title ?? ''),
            'message' => (string) ($this->message ?? ''),
        ];
    }
}
