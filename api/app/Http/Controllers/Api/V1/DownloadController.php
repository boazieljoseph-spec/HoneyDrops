<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Content\DevotionRepository;
use App\Support\DateInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadController extends Controller
{
    public function __construct(private DevotionRepository $repository)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $languageInput = strtolower(trim((string) $request->query('language', '')));
        $yearInput = $request->query('year');
        $monthInput = $request->query('month');
        $errors = [];

        if ($languageInput !== '' && ! preg_match('/^[a-z]{2,5}$/', $languageInput)) {
            $errors['language'] = ['The language code is not valid.'];
        }

        $yearFilter = null;

        if ($yearInput !== null && $yearInput !== '') {
            if (! ctype_digit((string) $yearInput) || (int) $yearInput < 1900 || (int) $yearInput > 2100) {
                $errors['year'] = ['Year must be between 1900 and 2100.'];
            } else {
                $yearFilter = (int) $yearInput;
            }
        }

        $monthFilter = null;

        if ($monthInput !== null && $monthInput !== '') {
            $monthFilter = DateInput::monthNumber($monthInput);

            if ($monthFilter === null) {
                $errors['month'] = ['Month must be 1-12 or a month name such as Dec.'];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $prefix = trim((string) config('honey.uploads.archive_prefix', 'archival'), '/');
        $generatedPrefix = trim((string) config('honey.books.prefix', 'books'), '/');
        $disk = Storage::disk((string) config('honey.uploads.archive_disk', 'local'));
        $languages = collect($this->repository->languages())->keyBy('code');
        $itemsByKey = [];
        $years = [];
        $archiveLanguages = [];

        // Generated monthly books win over the imported PDF for the same month.
        foreach ([$prefix => false, $generatedPrefix => true] as $root => $isGenerated) {
            if ($root === '' || ! $disk->exists($root)) {
                continue;
            }

            foreach ($disk->directories($root) as $languageDir) {
                $code = strtolower(basename($languageDir));

                if (! preg_match('/^[a-z]{2,5}$/', $code)) {
                    continue;
                }

                $archiveLanguages[$code] = true;

                foreach ($disk->directories($languageDir) as $yearDir) {
                    $folderYear = basename($yearDir);

                    if (ctype_digit($folderYear)) {
                        $years[(int) $folderYear] = true;
                    }

                    if ($languageInput !== '' && $code !== $languageInput) {
                        continue;
                    }

                    if ($yearFilter !== null && (int) $folderYear !== $yearFilter) {
                        continue;
                    }

                    foreach ($disk->files($yearDir) as $file) {
                        $name = basename($file);

                        if (! preg_match('/^([A-Za-z]{2,5})-([A-Za-z]{3})-(\d{4})\.pdf$/i', $name, $m)) {
                            continue;
                        }

                        $month = DateInput::monthNumber($m[2]);

                        if ($month === null) {
                            continue;
                        }

                        $year = (int) $m[3];

                        if ($yearFilter !== null && $year !== $yearFilter) {
                            continue;
                        }

                        if ($monthFilter !== null && $month !== $monthFilter) {
                            continue;
                        }

                        $key = "{$code}|{$year}|{$month}";

                        if (! $isGenerated && isset($itemsByKey[$key]['generated']) && $itemsByKey[$key]['generated']) {
                            continue;
                        }

                        $itemsByKey[$key] = [
                            'language' => $code,
                            'language_name' => $languages[$code]['name'] ?? strtoupper($code),
                            'native_name' => $languages[$code]['native_name'] ?? strtoupper($code),
                            'year' => $year,
                            'month' => $month,
                            'month_name' => DateInput::monthName($month),
                            'filename' => $name,
                            'size' => $disk->size($file),
                            'url' => "/api/v1/downloads/{$year}/{$month}/{$code}",
                            'generated' => $isGenerated,
                        ];
                    }
                }
            }
        }

        $items = array_values($itemsByKey);
        usort($items, fn ($a, $b) => [$b['year'], $b['month'], $a['language']] <=> [$a['year'], $a['month'], $b['language']]);

        $yearList = array_keys($years);
        sort($yearList);
        $languageList = array_keys($archiveLanguages);
        sort($languageList);

        return response()->json([
            'data' => $items,
            'meta' => [
                'years' => $yearList,
                'languages' => $languageList,
            ],
        ]);
    }

    public function show(int $year, int $month, string $language): StreamedResponse|JsonResponse
    {
        if ($month < 1 || $month > 12 || ! preg_match('/^[A-Za-z]{2,5}$/', $language)) {
            return response()->json(['message' => 'This PDF was not found.'], 404);
        }

        $prefix = trim((string) config('honey.uploads.archive_prefix', 'archival'), '/');
        $generatedPrefix = trim((string) config('honey.books.prefix', 'books'), '/');
        $disk = Storage::disk((string) config('honey.uploads.archive_disk', 'local'));
        $code = strtoupper($language);
        $monthAbbr = strtoupper(DateInput::monthAbbr($month));
        $filename = "{$code}-{$monthAbbr}-{$year}.pdf";
        $generatedPath = "{$generatedPrefix}/{$code}/{$year}/{$filename}";
        $path = "{$prefix}/{$code}/{$year}/{$filename}";

        if ($disk->exists($generatedPath)) {
            return $disk->download($generatedPath, $filename, ['Content-Type' => 'application/pdf']);
        }

        if (! $disk->exists($path)) {
            return response()->json(['message' => 'This PDF is not available yet.'], 404);
        }

        return $disk->download($path, $filename, ['Content-Type' => 'application/pdf']);
    }
}
