<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait ListsResources
{
    /**
     * Shared list behaviour for catalogue endpoints.
     *
     * Query parameters:
     * - search:   text matched (LIKE) against the given columns
     * - per_page: page size, 1-100 (default 25)
     * - all=1:    return every row as a plain array (for dropdowns), capped at 1000
     */
    protected function listResponse(Builder $query, Request $request, array $searchColumns): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search, $searchColumns) {
                foreach ($searchColumns as $column) {
                    $q->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        }

        if ($request->boolean('all')) {
            return response()->json($query->orderBy('name')->limit(1000)->get());
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);

        return response()->json($query->latest()->paginate($perPage)->withQueryString());
    }
}
