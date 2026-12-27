<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Content\DevotionRepository;
use App\Support\DateInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EditorsMessageController extends Controller
{
    public function __construct(private DevotionRepository $repository)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->repository->editorMessages()]);
    }

    public function show(Request $request, string $monthYear): JsonResponse
    {
        $language = $this->language($request);
        $message = $this->repository->findEditorMessage($monthYear, $language);

        if (! $message) {
            return response()->json(['message' => "No editor's message was found for that month."], 404);
        }

        return response()->json(['data' => $message]);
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
}
