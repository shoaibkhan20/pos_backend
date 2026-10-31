<?php

namespace App\Support;

use App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

/** Database-only search profiles. All OR predicates stay inside one scoped group. */
final class ListingSearch
{
    public static function term(): string
    {
        $value = request()->query('search');
        Validator::make(['search' => $value], ['search' => ['nullable', 'string', 'max:100']])->validate();

        return trim($value ?? '');
    }

    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
    }

    public static function apply(Builder $query): void
    {
        $term = self::term();
        if ($term === '') {
            return;
        }
        [$columns, $relations, $morph] = self::profile($query->getModel()::class);
        $query->where(function (Builder $match) use ($columns, $relations, $morph, $term) {
            self::fields($match, $columns, $term);
            foreach ($relations as $relation => $fields) {
                $match->orWhereHas($relation, fn (Builder $related) => $related->where(
                    fn (Builder $nested) => self::fields($nested, $fields, $term)
                ));
            }
            if ($morph !== null) {
                $parts = explode('.', $morph);
                $relation = array_pop($parts);
                $morphFilter = function (Builder $parent) use ($relation, $term) {
                    $parent->whereHasMorph($relation, [Models\Product::class, Models\ProductVariant::class, Models\CatalogProductArticleLot::class, Models\BorrowItem::class], function (Builder $item, string $type) use ($term) {
                        $item->where(function (Builder $match) use ($type, $term) {
                            if ($type === Models\Product::class) {
                                self::fields($match, ['name', 'sku_prefix', 'barcode'], $term);
                            } elseif ($type === Models\ProductVariant::class) {
                                self::fields($match, ['sku'], $term);
                                $match->orWhereHas('product', fn ($q) => self::fields($q, ['name', 'sku_prefix', 'barcode'], $term));
                            } elseif ($type === Models\CatalogProductArticleLot::class) {
                                self::fields($match, ['lot_number'], $term);
                                $match->orWhereHas('article', fn ($q) => self::fields($q, ['article_number'], $term));
                                $match->orWhereHas('article.product', fn ($q) => self::fields($q, ['name', 'sku_prefix'], $term));
                            } else {
                                self::fields($match, ['item_name'], $term);
                            }
                        });
                    });
                };
                if ($parts !== []) {
                    $match->orWhereHas(implode('.', $parts), $morphFilter);
                } else {
                    $match->orWhere($morphFilter);
                }
            }
        });
    }

    private static function fields(Builder $query, array $columns, string $term): void
    {
        if ($columns === []) {
            return;
        }
        $query->where(function (Builder $group) use ($columns, $term) {
            foreach ($columns as $column) {
                $qualified = $group->getModel()->qualifyColumn($column);
                $wrapped = $group->getQuery()->getGrammar()->wrap($qualified);
                $group->orWhereRaw("LOWER($wrapped) LIKE ? ESCAPE '!'", [self::pattern($term)]);
            }
        });
    }

    private static function profile(string $model): array
    {
        return match ($model) {
            Models\Customer::class => [['name', 'phone', 'email', 'address', 'ntn'], ['type' => ['name']], null],
            Models\Supplier::class => [['name', 'phone', 'email', 'company_name', 'whatsapp_contact', 'address', 'status'], [], null],
            Models\User::class => [['name', 'email', 'mobile', 'cnic'], ['roles' => ['name']], null],
            Models\SupplierAccount::class => [[], ['supplier' => ['name', 'phone', 'email', 'company_name']], null],
            Models\Expense::class => [['name', 'description', 'status'], ['type' => ['name']], null],
            Models\BookIssue::class => [['tracking_number', 'customer_name', 'customer_phone', 'notes', 'status'], ['items.catalogueBook' => ['name']], null],
            Models\BookIssueItem::class => [['status'], ['bookIssue' => ['tracking_number', 'customer_name', 'customer_phone', 'notes'], 'catalogueBook' => ['name']], null],
            Models\ProductBatch::class => [['batch_number', 'warehouse_location', 'rack_number'], ['product' => ['name', 'sku_prefix'], 'supplier' => ['name']], null],
            Models\Invoice::class => [['invoice_number'], ['sale.customer' => ['name', 'phone', 'email']], 'sale.items.itemable'],
            Models\Sale::class => [['status', 'payment_method'], ['invoice' => ['invoice_number'], 'customer' => ['name', 'phone', 'email']], 'items.itemable'],
            Models\Purchase::class => [['invoice_no', 'notes', 'status', 'payment_status'], ['supplier' => ['name', 'phone', 'company_name']], 'products.itemable'],
            Models\PurchaseItem::class => [['status'], ['purchase' => ['invoice_no', 'notes'], 'purchase.supplier' => ['name', 'phone', 'company_name']], 'itemable'],
            Models\PosReturn::class => [['reason', 'refund_status'], ['sale.invoice' => ['invoice_number'], 'customer' => ['name', 'phone']], null],
            Models\PurchaseItemReturn::class => [['reason', 'remarks'], ['purchaseItem.purchase' => ['invoice_no'], 'purchaseItem.purchase.supplier' => ['name']], 'purchaseItem.itemable'],
            Models\CustomerLedgerTransaction::class => [['remarks', 'type'], ['sale.invoice' => ['invoice_number'], 'payment' => ['payment_method'], 'payment.sale.invoice' => ['invoice_number']], null],
            Models\SupplierAccountTransaction::class => [['remarks', 'type'], ['purchase' => ['invoice_no'], 'payment' => ['notes', 'payment_method']], null],
            Models\Product::class => [['name', 'sku_prefix', 'barcode', 'description', 'base_unit_name'], [
                'brand' => ['name'], 'category' => ['name'], 'unit' => ['name', 'abbreviation'], 'type' => ['name'], 'taxType' => ['name'],
                'variants' => ['sku'], 'variants.value' => ['value'], 'variants.value.attribute' => ['name'],
                'variants.activeStockLots.supplier' => ['name'], 'articles.activeLots.activeStockLots.supplier' => ['name'],
                'articles' => ['article_number'], 'articles.lots' => ['lot_number'],
                'colors' => ['name'], 'shapes' => ['name'], 'articles.colors' => ['name'], 'articles.shapes' => ['name'],
            ], null],
            Models\CatalogueBook::class => [['name', 'description', 'price_code', 'company_name', 'location'], [], null],
            default => throw new \LogicException("Missing listing search profile for $model"),
        };
    }
}
