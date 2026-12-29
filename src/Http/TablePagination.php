<?php

namespace MauricioDulce\PeakForms\Http;

use Illuminate\Pagination\LengthAwarePaginator;

final class TablePagination
{
    /**
     * @param  LengthAwarePaginator<int, *>  $page
     * @return array{total: int, per_page: int, current_page: int, last_page: int, next_page_url: string|null, prev_page_url: string|null, from: int|null, to: int|null}
     */
    public static function of(LengthAwarePaginator $page): array
    {
        return [
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'next_page_url' => $page->nextPageUrl(),
            'prev_page_url' => $page->previousPageUrl(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }
}
