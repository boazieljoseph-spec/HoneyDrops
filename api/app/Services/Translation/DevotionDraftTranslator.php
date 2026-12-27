<?php

namespace App\Services\Translation;

/** Translates the English devotion fields into a draft in the target language. */
class DevotionDraftTranslator
{
    public function __construct(private TextTranslator $translator)
    {
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public function translateDevotion(array $fields, string $target): array
    {
        foreach (['title', 'verse'] as $field) {
            $value = trim((string) ($fields[$field] ?? ''));

            if ($value !== '') {
                $fields[$field] = $this->translator->translateText($value, $target);
            }
        }

        foreach (($fields['blocks'] ?? []) as $index => $block) {
            $value = trim((string) ($block['body'] ?? ''));

            if ($value !== '') {
                $fields['blocks'][$index]['body'] = $this->translator->translateText($value, $target);
            }
        }

        return $fields;
    }
}
