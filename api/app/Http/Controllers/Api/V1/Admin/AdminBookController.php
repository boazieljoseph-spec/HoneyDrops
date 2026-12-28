<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Books\BookExtrasService;
use App\Services\Books\MonthlyBookService;
use App\Support\DateInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminBookController extends Controller
{
    public function __construct(
        private MonthlyBookService $service,
        private BookExtrasService $extras,
    ) {
    }

    public function status(Request $request): JsonResponse
    {
        try {
            [$month, $year] = $this->monthAndYear($request);

            return response()->json(['data' => $this->service->status($year, $month)]);
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            report($error);

            return response()->json([
                'message' => $error->getMessage() ?: 'The book status could not be loaded.',
            ], 503);
        }
    }

    public function generate(Request $request): Response|JsonResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(1200);
        }

        @ini_set('max_execution_time', '1200');

        $data = $request->validate([
            'language' => ['required', 'string', Rule::exists('languages', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        try {
            $book = $this->service->generate((int) $data['year'], (int) $data['month'], (string) $data['language']);
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            report($error);

            return response()->json([
                'message' => $error->getMessage() ?: 'The PDF book could not be generated.',
            ], 503);
        }

        return response($book['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$book['filename'].'"',
            'Content-Length' => (string) $book['bytes'],
            'X-Book-Archive' => $book['archive_path'],
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Return the book HTML. The admin's browser prints it to PDF, so the server
     * does not need Chrome or proc_open.
     */
    public function bookHtml(Request $request): JsonResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }

        @ini_set('max_execution_time', '600');

        $data = $request->validate([
            'language' => ['required', 'string', Rule::exists('languages', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        try {
            $book = $this->service->html((int) $data['year'], (int) $data['month'], (string) $data['language']);
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            report($error);

            return response()->json([
                'message' => $error->getMessage() ?: 'The PDF book page could not be made.',
            ], 503);
        }

        return response()->json([
            'data' => [
                'filename' => $book['filename'],
                'html' => $book['html'],
            ],
        ]);
    }

    /**
     * Save the PDF that the admin printed from the browser. It is stored in the
     * same place as a generated book, so the Downloads page offers it.
     */
    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'language' => ['required', 'string', Rule::exists('languages', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'file' => ['required', 'file', 'mimes:pdf', 'max:102400'],
        ]);
        $bytes = (string) file_get_contents($request->file('file')->getRealPath());

        try {
            $saved = $this->service->storeUploaded((int) $data['year'], (int) $data['month'], (string) $data['language'], $bytes);
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            report($error);

            return response()->json([
                'message' => $error->getMessage() ?: 'The PDF book could not be saved.',
            ], 503);
        }

        return response()->json([
            'message' => "{$saved['filename']} is saved. The Downloads page now offers this book.",
            'data' => $this->service->status((int) $data['year'], (int) $data['month']),
        ]);
    }

    /**
     * Save cover or last-page text and image for one language. A JSON file
     * with the same field names can also fill the text.
     */
    public function saveExtras(Request $request): JsonResponse
    {
        [$month, $year] = $this->monthAndYear($request);
        $data = $request->validate([
            'language' => ['required', 'string', Rule::exists('languages', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'kind' => ['required', 'string', 'in:cover,back'],
            'verse' => ['nullable', 'string', 'max:500'],
            'verse_reference' => ['nullable', 'string', 'max:150'],
            'title' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:600'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_image' => ['nullable', 'boolean'],
            'file' => ['nullable', 'file', 'mimes:json,txt', 'max:1024'],
        ]);
        $fields = [
            'verse' => $data['verse'] ?? '',
            'verse_reference' => $data['verse_reference'] ?? '',
            'title' => $data['title'] ?? '',
            'message' => $data['message'] ?? '',
        ];

        if ($request->hasFile('file')) {
            $fields = $this->fieldsFromJsonFile($request->file('file'), $fields, ['verse', 'verse_reference', 'title', 'message']);
        }

        $language = strtolower((string) $data['language']);
        $monthYear = strtoupper(DateInput::monthAbbr($month)).$year;

        $this->extras->save(
            $monthYear,
            $language,
            (string) $data['kind'],
            $fields,
            $request->file('image'),
            (bool) ($data['remove_image'] ?? false)
        );

        return response()->json([
            'message' => 'Page details saved.',
            'data' => $this->service->status($year, $month),
        ]);
    }

    /**
     * Save the Editor's choice text for one language, or load it from a JSON file.
     */
    public function saveEditor(Request $request): JsonResponse
    {
        [$month, $year] = $this->monthAndYear($request);
        $data = $request->validate([
            'language' => ['required', 'string', Rule::exists('languages', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'title' => ['nullable', 'string', 'max:255'],
            'quote' => ['nullable', 'string', 'max:2000'],
            'quote_reference' => ['nullable', 'string', 'max:120'],
            'content' => ['nullable', 'string', 'max:60000'],
            'file' => ['nullable', 'file', 'mimes:json,txt', 'max:1024'],
        ]);
        $fields = [
            'title' => $data['title'] ?? '',
            'quote' => $data['quote'] ?? '',
            'quote_reference' => $data['quote_reference'] ?? '',
            'content' => $data['content'] ?? '',
        ];

        if ($request->hasFile('file')) {
            $fields = $this->fieldsFromJsonFile($request->file('file'), $fields, ['title', 'quote', 'quote_reference', 'content']);
        }

        $language = strtolower((string) $data['language']);
        $monthYear = strtoupper(DateInput::monthAbbr($month)).$year;

        $this->extras->saveEditor($monthYear, $language, $fields);

        return response()->json([
            'message' => "Editor's choice saved.",
            'data' => $this->service->status($year, $month),
        ]);
    }

    /**
     * Read text fields from a JSON upload. Form fields that are filled stay
     * as they are; empty form fields take the JSON value.
     *
     * @param  array<string, string>  $fields
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    private function fieldsFromJsonFile(UploadedFile $file, array $fields, array $keys): array
    {
        $decoded = json_decode((string) file_get_contents($file->getRealPath()), true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'file' => ['The JSON file could not be read. Use a valid JSON file with the field names.'],
            ]);
        }

        foreach ($keys as $key) {
            if (trim($fields[$key] ?? '') === '' && isset($decoded[$key]) && is_string($decoded[$key])) {
                $fields[$key] = $decoded[$key];
            }
        }

        return $fields;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function monthAndYear(Request $request): array
    {
        $monthInput = $request->input('month', $request->query('month'));
        $yearInput = $request->input('year', $request->query('year'));
        $month = ($monthInput === null || $monthInput === '') ? (int) now()->month : DateInput::monthNumber($monthInput);
        $year = ($yearInput === null || $yearInput === '') ? (int) now()->year : (is_numeric($yearInput) ? (int) $yearInput : 0);
        $errors = [];

        if ($month === null) {
            $errors['month'] = ['Month must be 1-12 or a month name such as Dec.'];
        }

        if ($year < 2000 || $year > 2100) {
            $errors['year'] = ['Year must be between 2000 and 2100.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [$month, $year];
    }
}
