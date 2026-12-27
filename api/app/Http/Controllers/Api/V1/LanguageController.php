<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Content\DevotionRepository;
use Illuminate\Http\JsonResponse;

class LanguageController extends Controller
{
    public function __construct(private DevotionRepository $repository)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->repository->languages()]);
    }
}
