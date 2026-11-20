<?php

namespace App\Shared\Traits;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

trait ApiResponseTrait
{
    protected function success(
        mixed $data = null,
        string $message = 'تمت العملية بنجاح.',
        int $statusCode = 200
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $statusCode);
    }

    /**
     * @param  class-string<JsonResource>  $resourceClass
     * @param  array<string, mixed>  $extraMeta
     */
    protected function paginated(
        LengthAwarePaginator $paginator,
        string $resourceClass,
        string $message = 'تم جلب البيانات بنجاح.',
        int $statusCode = 200,
        array $extraMeta = []
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $resourceClass::collection($paginator->items())->resolve(request()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                ...$extraMeta,
            ],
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
