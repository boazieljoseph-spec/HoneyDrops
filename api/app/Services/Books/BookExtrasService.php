<?php

namespace App\Services\Books;

use App\Models\BookExtra;
use App\Models\EditorsMessageTranslation;
use App\Services\Admin\LegacyMirror;
use App\Services\Content\ContentCache;
use App\Services\Translation\BookContentTranslator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Stores and reads the optional cover and last-page details of a monthly book,
 * plus the Editor's choice text. When a language has no cover, last page or
 * Editor's choice, the English text is translated into that language.
 */
class BookExtrasService
{
    private const FIELDS = ['verse', 'verse_reference', 'title', 'message'];

    public function __construct(
        private BookContentTranslator $translator,
        private LegacyMirror $mirror,
        private ContentCache $cache,
    ) {
    }

    /**
     * Editing data for every kind (cover, back) of one language.
     *
     * @return array<string, array<string, mixed>>
     */
    public function statusFor(string $language, string $monthYear): array
    {
        $rows = $this->rowsForMonth($monthYear);
        $result = [];

        foreach (['cover', 'back'] as $kind) {
            $row = $rows[$language.'|'.$kind] ?? null;
            $exists = $row !== null && $row->hasContent();
            $auto = false;

            if (! $exists && $language !== 'en') {
                $english = $rows['en|'.$kind] ?? null;
                $auto = $english !== null && $english->hasContent();
            }

            $fields = $row !== null ? $row->fields() : ['verse' => '', 'verse_reference' => '', 'title' => '', 'message' => ''];

            $result[$kind] = [
                'exists' => $exists,
                'auto_translate' => $auto,
                'verse' => $fields['verse'],
                'verse_reference' => $fields['verse_reference'],
                'title' => $fields['title'],
                'message' => $fields['message'],
                'has_image' => $row !== null && trim((string) $row->image_path) !== '',
            ];
        }

        return $result;
    }

    /**
     * Cover and last page text for the book builder. Missing text is taken
     * from the English row and translated. Uploaded images are shared in all
     * languages when the language has no image of its own.
     *
     * @return array{cover: array<string, mixed>, back: array<string, mixed>}
     */
    public function resolve(string $language, string $monthYear): array
    {
        $rows = $this->rowsForMonth($monthYear);
        $result = [];

        foreach (['cover', 'back'] as $kind) {
            $row = $rows[$language.'|'.$kind] ?? null;
            $english = $language !== 'en' ? ($rows['en|'.$kind] ?? null) : null;
            $fields = $row !== null ? $row->fields() : ['verse' => '', 'verse_reference' => '', 'title' => '', 'message' => ''];
            $imagePath = $row?->image_path;

            if ($english !== null && $english->hasContent()) {
                $englishFields = $english->fields();

                foreach (self::FIELDS as $field) {
                    if (trim($fields[$field]) === '' && trim($englishFields[$field]) !== '') {
                        try {
                            $fields[$field] = $this->translator->translate($englishFields[$field], $language);
                        } catch (Throwable $error) {
                            throw new RuntimeException(
                                'The English '.$this->kindLabel($kind).' text could not be translated. '.$error->getMessage()
                            );
                        }
                    }
                }

                if (trim((string) $imagePath) === '' && trim((string) $english->image_path) !== '') {
                    $imagePath = $english->image_path;
                }
            }

            $fields['image'] = $this->imageDataUri($imagePath);
            $result[$kind] = $fields;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function save(
        string $monthYear,
        string $language,
        string $kind,
        array $fields,
        ?UploadedFile $image,
        bool $removeImage
    ): BookExtra {
        $row = BookExtra::firstOrNew([
            'month_year' => $monthYear,
            'language_code' => $language,
            'kind' => $kind,
        ]);

        foreach (self::FIELDS as $field) {
            $row->{$field} = trim((string) ($fields[$field] ?? ''));
        }

        if ($removeImage && trim((string) $row->image_path) !== '') {
            $this->deleteImage((string) $row->image_path);
            $row->image_path = null;
        }

        if ($image !== null) {
            $newPath = $this->storeImage($image, $language, $monthYear, $kind);

            if (trim((string) $row->image_path) !== '' && $row->image_path !== $newPath) {
                $this->deleteImage((string) $row->image_path);
            }

            $row->image_path = $newPath;
        }

        $row->save();

        return $row;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function saveEditor(string $monthYear, string $language, array $fields): EditorsMessageTranslation
    {
        $content = trim((string) ($fields['content'] ?? ''));

        if ($content === '') {
            throw ValidationException::withMessages(['content' => ["Add the Editor's choice text."]]);
        }

        $row = EditorsMessageTranslation::firstOrNew([
            'month_year' => $monthYear,
            'language_code' => $language,
        ]);

        $row->fill([
            'title' => trim((string) ($fields['title'] ?? '')) ?: null,
            'quote' => trim((string) ($fields['quote'] ?? '')) ?: null,
            'quote_reference' => trim((string) ($fields['quote_reference'] ?? '')) ?: null,
            'content' => $content,
            'source' => 'admin',
        ])->save();

        if ($language === 'en') {
            $this->mirror->syncEnglishEditorsMessage($monthYear, $content);
        }

        $this->cache->bump();

        return $row;
    }

    /**
     * @return array<string, BookExtra>
     */
    private function rowsForMonth(string $monthYear): array
    {
        return BookExtra::where('month_year', $monthYear)
            ->get()
            ->keyBy(fn (BookExtra $row) => $row->language_code.'|'.$row->kind)
            ->all();
    }

    private function storeImage(UploadedFile $image, string $language, string $monthYear, string $kind): string
    {
        $extension = strtolower((string) ($image->guessExtension() ?: $image->getClientOriginalExtension()));

        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }

        if (! in_array($extension, ['jpg', 'png', 'webp'], true)) {
            throw ValidationException::withMessages(['image' => ['Use a JPG, PNG or WebP image.']]);
        }

        $disk = (string) config('honey.uploads.archive_disk', 'local');
        $prefix = trim((string) config('honey.books.prefix', 'books'), '/');
        $directory = "{$prefix}/assets/".strtoupper($language)."/{$monthYear}";
        $filename = "{$kind}-".bin2hex(random_bytes(6)).".{$extension}";
        $stored = Storage::disk($disk)->putFileAs($directory, $image, $filename);

        if ($stored === false) {
            throw new RuntimeException('The image could not be saved.');
        }

        return $directory.'/'.$filename;
    }

    private function deleteImage(string $path): void
    {
        Storage::disk((string) config('honey.uploads.archive_disk', 'local'))->delete($path);
    }

    private function imageDataUri(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '') {
            return null;
        }

        $disk = Storage::disk((string) config('honey.uploads.archive_disk', 'local'));

        if (! $disk->exists($path)) {
            return null;
        }

        $bytes = $disk->get($path);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function kindLabel(string $kind): string
    {
        return $kind === 'cover' ? 'cover' : 'last page';
    }
}
