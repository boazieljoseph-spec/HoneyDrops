<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\DevotionAdminService;
use App\Services\Content\DevotionRepository;
use App\Services\Translation\DevotionDraftTranslator;
use App\Support\DateInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminDevotionController extends Controller
{
    public function __construct(
        private DevotionAdminService $service,
        private DevotionRepository $repository,
        private DevotionDraftTranslator $translator,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        [$month, $year] = $this->monthAndYear($request);
        $overview = $this->service->monthOverview($year, $month);

        return response()->json([
            'data' => $overview['rows'],
            'meta' => [
                'year' => $year,
                'month' => $month,
                'days_in_month' => $overview['days_in_month'],
                'languages' => $overview['languages'],
            ],
        ]);
    }

    public function show(Request $request, string $date): JsonResponse
    {
        if (! DateInput::isValidDate($date)) {
            return response()->json(['message' => 'The date is not valid.'], 404);
        }

        $language = $this->language($request);

        return response()->json(['data' => $this->service->getForEdit($date, $language)]);
    }

    public function translate(Request $request, string $date): JsonResponse
    {
        if (! DateInput::isValidDate($date)) {
            return response()->json(['message' => 'The date is not valid.'], 404);
        }

        $target = strtolower(trim((string) $request->input('language', '')));
        if (! in_array($target, ['ta', 'te', 'hi'], true)) {
            throw ValidationException::withMessages(['language' => ['Choose Tamil, Telugu or Hindi as the target language.']]);
        }

        $source = $this->service->getForEdit($date, 'en');
        if ($source['source'] === 'empty') {
            return response()->json(['message' => 'No English devotion exists for this date to translate.'], 404);
        }

        try {
            $draft = $this->translator->translateDevotion($source, $target);
        } catch (\RuntimeException $error) {
            return response()->json(['message' => $error->getMessage()], 503);
        }

        return response()->json(['data' => [
            'date' => $date,
            'language' => $target,
            'read_verse' => $source['read_verse'],
            'title' => $draft['title'],
            'verse' => $draft['verse'],
            'blocks' => $draft['blocks'],
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, true);

        if ($this->service->exists($data['date'], $data['language'])) {
            return response()->json(['message' => 'A devotion for this date and language already exists. Open it to edit.'], 409);
        }

        $this->service->write($data['date'], $data['language'], $this->service->normalize($data), 'admin');

        return response()->json([
            'message' => 'Devotion saved.',
            'data' => $this->service->getForEdit($data['date'], $data['language']),
        ], 201);
    }

    public function update(Request $request, string $date): JsonResponse
    {
        if (! DateInput::isValidDate($date)) {
            return response()->json(['message' => 'The date is not valid.'], 404);
        }

        $data = $this->validated($request, false);

        if (! $this->service->exists($date, $data['language'])) {
            return response()->json(['message' => 'No devotion exists for this date and language. Save it as a new entry first.'], 404);
        }

        $this->service->write($date, $data['language'], $this->service->normalize($data), 'admin');

        return response()->json([
            'message' => 'Devotion updated.',
            'data' => $this->service->getForEdit($date, $data['language']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $withDate): array
    {
        $rules = [
            'language' => ['required', 'string', Rule::exists('languages', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'read_verse' => ['nullable', 'string', 'max:500'],
            'title' => ['required', 'string', 'max:500'],
            'verse' => ['nullable', 'string', 'max:5000'],
            'blocks' => ['required', 'array', 'min:1', 'max:50'],
            'blocks.*.type' => ['required', 'string', 'in:paragraph,prayer,heading'],
            'blocks.*.body' => ['required', 'string', 'max:20000'],
        ];

        if ($withDate) {
            $rules['date'] = ['required', 'date_format:Y-m-d'];
        }

        $data = $request->validate($rules);

        if ($withDate && ! DateInput::isValidDate((string) $data['date'])) {
            throw ValidationException::withMessages(['date' => ['The date is not valid.']]);
        }

        $hasText = collect($data['blocks'])->contains(fn ($block) => trim((string) ($block['body'] ?? '')) !== '');

        if (! $hasText) {
            throw ValidationException::withMessages(['blocks' => ['Add at least one block with text.']]);
        }

        return $data;
    }

    private function language(Request $request): string
    {
        $language = strtolower(trim((string) $request->query('language', 'en')));
        $codes = $this->repository->languageCodes();

        if (! in_array($language, $codes, true)) {
            throw ValidationException::withMessages(['language' => ['Choose a supported language.']]);
        }

        return $language;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function monthAndYear(Request $request): array
    {
        $monthInput = $request->query('month');
        $yearInput = $request->query('year');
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
