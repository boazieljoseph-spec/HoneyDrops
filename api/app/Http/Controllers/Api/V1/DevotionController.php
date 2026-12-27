<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Content\DevotionRepository;
use App\Support\DateInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DevotionController extends Controller
{
    public function __construct(private DevotionRepository $repository)
    {
    }

    public function today(Request $request): JsonResponse
    {
        $language = $this->language($request);
        $date = now()->toDateString();
        $devotion = $this->repository->find($date, $language);

        if (! $devotion) {
            return response()->json(['message' => 'No devotion is published for today.'], 404);
        }

        return response()->json(['data' => $devotion]);
    }

    public function index(Request $request): JsonResponse
    {
        [$month, $year] = $this->monthAndYear($request);
        $language = $this->language($request);

        return response()->json([
            'data' => $this->repository->byMonth($year, $month, $language),
            'meta' => ['year' => $year, 'month' => $month, 'language' => $language],
        ]);
    }

    public function calendar(Request $request): JsonResponse
    {
        [$month, $year] = $this->monthAndYear($request);
        $language = $this->language($request);

        return response()->json([
            'data' => $this->repository->calendar($year, $month, $language),
            'meta' => ['year' => $year, 'month' => $month, 'language' => $language],
        ]);
    }

    public function show(Request $request, string $date): JsonResponse
    {
        if (! DateInput::isValidDate($date)) {
            return response()->json(['message' => 'The date must be a real date in YYYY-MM-DD form.'], 404);
        }

        $language = $this->language($request);
        $devotion = $this->repository->find($date, $language);

        if (! $devotion) {
            return response()->json(['message' => 'No devotion is published for that date.'], 404);
        }

        return response()->json(['data' => $devotion]);
    }

    private function language(Request $request): string
    {
        $language = strtolower(trim((string) $request->query('language', 'en')));

        if ($language === '') {
            $language = 'en';
        }

        $codes = $this->repository->languageCodes();

        if (! in_array($language, $codes, true)) {
            throw ValidationException::withMessages([
                'language' => ['This language is not supported. Choose one of: '.implode(', ', $codes).'.'],
            ]);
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
