<?php

namespace App\Shared\Traits;

use Illuminate\Http\JsonResponse;

trait ApiResponseTrait
{
    protected function success(
        mixed $data = null,
        string $message = 'تمت العملية بنجاح.',
        int $statusCode = 200
    ): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data
        ], $statusCode);
    }

    protected function error(
        string $message = 'حدث خطأ أثناء تنفيذ العملية.',
        int $statusCode = 400,
        mixed $errors = null
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ], $statusCode);
    }
}
