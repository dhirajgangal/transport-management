<?php

namespace App\Http\Controllers\Api\V1\Operations\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

trait PaginatesOperations
{
    /**
     * @return array{pagination: array{current_page: int, per_page: int, total: int, last_page: int}}
     */
    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }
}
