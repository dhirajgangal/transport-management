<?php

namespace App\Http\Controllers\Api\V1\Masters\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

trait PaginatesMasters
{
    /**
     * @return array{page: int, per_page: int, total: int, last_page: int}
     */
    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }
}
