<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Services\Uploads\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUploadController extends Controller
{
    public function __construct(private UploadService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Upload::orderByDesc('id');

        if ($request->filled('kind')) {
            $query->where('kind', (string) $request->query('kind'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $uploads = $query->limit(50)->get()->map(fn (Upload $upload) => $this->present($upload, false))->all();

        return response()->json(['data' => $uploads]);
    }

    public function store(Request $request): JsonResponse
    {
        $maxKb = (int) config('honey.uploads.max_kb', 20480);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb],
            'kind' => ['nullable', 'string', 'in:devotions,editors_message'],
            'language' => ['nullable', 'string', 'exists:languages,code'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);

        $upload = $this->service->handle($request->file('file'), [
            'kind' => $data['kind'] ?? 'devotions',
            'language' => $data['language'] ?? null,
            'month' => isset($data['month']) ? (int) $data['month'] : null,
            'year' => isset($data['year']) ? (int) $data['year'] : null,
        ]);

        if ($upload->status === 'failed') {
            return response()->json([
                'message' => $upload->error,
                'data' => $this->present($upload, true),
            ], 422);
        }

        return response()->json([
            'message' => 'File extracted. Check the preview, then import.',
            'data' => $this->present($upload, true),
        ], 201);
    }

    public function show(Upload $upload): JsonResponse
    {
        return response()->json(['data' => $this->present($upload, true)]);
    }

    public function import(Request $request, Upload $upload): JsonResponse
    {
        $data = $request->validate([
            'dates' => ['nullable', 'array'],
            'dates.*' => ['date_format:Y-m-d'],
        ]);

        $summary = $this->service->import(
            $upload,
            $data['dates'] ?? null,
            $request->attributes->get('admin_user')
        );

        return response()->json([
            'message' => 'Import completed.',
            'data' => $this->present($upload->fresh(), true),
            'imported' => $summary,
        ]);
    }

    private function present(Upload $upload, bool $withPreview): array
    {
        $data = [
            'id' => $upload->id,
            'uuid' => $upload->uuid,
            'kind' => $upload->kind,
            'original_name' => $upload->original_name,
            'mime' => $upload->mime,
            'size' => $upload->size,
            'sha256' => $upload->sha256,
            'language' => $upload->language_code,
            'month' => $upload->month,
            'year' => $upload->year,
            'status' => $upload->status,
            'warnings' => $upload->warnings ?? [],
            'error' => $upload->error,
            'imported_at' => $upload->imported_at?->toIso8601String(),
            'created_at' => $upload->created_at?->toIso8601String(),
        ];

        if ($withPreview) {
            $data['preview'] = $upload->extracted;
        }

        return $data;
    }
}
