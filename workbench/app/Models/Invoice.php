<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use NyonCode\WireModuleMedia\Concerns\HasMedia;

class Invoice extends Model
{
    // A property rather than `#[Fillable]`: that attribute is Laravel 13's, and
    // these packages support 12, where it is not read at all.
    protected $fillable = ['number', 'customer', 'status', 'issued_at', 'notes'];

    // Files attached from the library, through the pivot every model can use.
    // Nothing on this table changes for it, which is the point: an invoice with
    // three attachments and a post with the same cover image share the rows.
    use HasMedia;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * What this invoice's customer was billed in each of the last twelve
     * months, oldest first, a month without an invoice as 0 — the series behind
     * the MetricColumn trend screenshot.
     *
     * @return Attribute<array<int, int>, never>
     */
    protected function monthlyTotals(): Attribute
    {
        return Attribute::get(function (): array {
            $billed = static::query()
                ->where('customer', $this->customer)
                ->where('issued_at', '>=', now()->startOfMonth()->subMonths(11))
                ->withSum('items', 'line_total')
                ->get()
                ->groupBy(fn (self $invoice): string => $invoice->issued_at->format('Y-m'))
                ->map(fn ($invoices): int => (int) $invoices->sum('items_sum_line_total'));

            return collect(range(11, 0))
                ->map(fn (int $back): int => $billed[now()->startOfMonth()->subMonths($back)->format('Y-m')] ?? 0)
                ->all();
        });
    }
}
