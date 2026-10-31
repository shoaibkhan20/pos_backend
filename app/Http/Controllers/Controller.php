<?php

namespace App\Http\Controllers;

use App\Models\CatalogProductArticleLot;
use App\Models\ProductVariant;
use App\Support\ListingSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

abstract class Controller
{
    protected function applySearch(Builder $query): void
    {
        ListingSearch::apply($query);
    }

    protected function pageSize(int $default = 25): int
    {
        return max(1, min(100, (int) request()->query('per_page', request()->query('limit', $default))));
    }

    protected function pagination(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'has_more' => $paginator->hasMorePages(),
            'next_page' => $paginator->hasMorePages() ? $paginator->currentPage() + 1 : null,
        ];
    }

    protected function itemNameRelations(): array
    {
        return [
            ProductVariant::class => ['product'],
            CatalogProductArticleLot::class => ['article.product'],
        ];
    }
}
