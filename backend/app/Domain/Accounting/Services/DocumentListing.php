<?php

namespace App\Domain\Accounting\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Date range, name or reference search and paging for the receipt and payment lists. */
final class DocumentListing
{
    /**
     * @template T of Model
     * @template N of Model
     *
     * @param  Builder<T>  $query
     * @param  Builder<N>  $names  tenant-scoped party or pump query
     * @return array{rows: list<array<string, mixed>>, has_more: bool}
     */
    public function page(Builder $query, Request $request, string $dateColumn, string $nameKey, Builder $names): array
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'q' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        if (! empty($filters['from'])) {
            $query->whereDate($dateColumn, '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate($dateColumn, '<=', $filters['to']);
        }
        if (! empty($filters['q'])) {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $ids = (clone $names)->where('name', 'like', $like)->pluck('id');
            $query->where(fn (Builder $w) => $w->whereIn($nameKey, $ids)->orWhere('transaction_reference', 'like', $like));
        }
        $perPage = (int) ($filters['per_page'] ?? 100);
        $found = $query->offset(((int) ($filters['page'] ?? 1) - 1) * $perPage)->limit($perPage + 1)->get();
        $shown = $found->take($perPage);
        $byId = (clone $names)->whereIn('id', $shown->pluck($nameKey))->pluck('name', 'id');
        $label = $nameKey === 'party_id' ? 'party_name' : 'fuel_pump_name';

        return [
            'rows' => array_values($shown->map(fn (Model $row): array => [...$row->toArray(), $label => $byId[$row->getAttribute($nameKey)] ?? null])->all()),
            'has_more' => $found->count() > $perPage,
        ];
    }
}
