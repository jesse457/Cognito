<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

trait PaginatesCollections
{
    protected function paginateCollection(Collection $items, Request $request, int $perPage = 25, string $pageName = 'page'): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query($pageName, 1));
        $rows = $items->forPage($page, $perPage)->values();

        return new LengthAwarePaginator($rows, $items->count(), $perPage, $page, [
            'path' => $request->url(),
            'pageName' => $pageName,
            'query' => $request->except($pageName),
        ]);
    }
}
