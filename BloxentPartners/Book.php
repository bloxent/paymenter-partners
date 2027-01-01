<?php

namespace Paymenter\Extensions\Others\BloxentPartners;

use App\Enums\InvoiceTransactionStatus;
use App\Models\Credit;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use Closure;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentPartners\Models\Entry;
use Paymenter\Extensions\Others\BloxentPartners\Models\Payout;
use Paymenter\Extensions\Others\BloxentPartners\Models\Shop;
use Paymenter\Extensions\Others\BloxentPartners\Models\Sold;

/** What belongs to a partner. Lines are only added; the balance is their sum. So nothing has to be put right when something goes back. */
final class Book
{
    /** @var array{wait: int, least: float} */
    public static array $set = ['wait' => 14, 'least' => 0];

    private static function hold(int $shop, Closure $do): mixed
    {
        return DB::transaction(function () use ($shop, $do) {
            Shop::whereKey($shop)->lockForUpdate()->firstOrFail();

            return $do();
        });
    }

    public static function paid(Invoice $invoice): void
    {
        $invoice = $invoice->fresh('items');
        if (! $invoice || $invoice->status !== Invoice::STATUS_PAID) {
            return;
        }
        $tax = 1 + (float) ($invoice->tax->rate ?? 0) / 100;
        foreach ($invoice->items as $item) {
            $service = match ($item->reference_type) {
                Service::class => (int) $item->reference_id,
                ServiceUpgrade::class => (int) ServiceUpgrade::whereKey($item->reference_id)->value('service_id'),
                default => 0,
            };
            $sold = $service ? Sold::where('service_id', $service)->with('shop')->first() : null;
            $sum = (float) $item->price * (int) ($item->quantity ?: 1) / $tax;
            // Partners who buy from themselves get back what they added, and no share.
            $part = $sold && $sold->shop->user_id === $invoice->user_id ? $sold->uplift / (100 + $sold->uplift) : $sold?->part();
            if (! $sold || ($amount = round($sum * $part, 2)) <= 0) {
                continue;
            }
            Entry::createOrFirst(['once' => "item:$item->id"], ['shop_id' => $sold->shop_id, 'invoice_id' => $invoice->id, 'service_id' => $service, 'kind' => 'earned', 'currency_code' => $invoice->currency_code, 'amount' => $amount, 'due_at' => now()->addDays(self::$set['wait'])]);
        }
    }

    /** As much as went back to the customer goes back here, also when it was paid out already. */
    public static function refunded(InvoiceTransaction $one): void
    {
        $all = InvoiceTransaction::where('invoice_id', $one->invoice_id)->where('status', InvoiceTransactionStatus::Succeeded)->get();
        $in = (float) $all->sum('amount');
        if ($in <= 0) {
            return;
        }
        $part = min(1, (float) $all->sum('refunded_amount') / $in);
        foreach (Entry::where('invoice_id', $one->invoice_id)->distinct()->pluck('shop_id') as $shop) {
            self::hold($shop, function () use ($shop, $one, $part): void {
                $rows = Entry::where('shop_id', $shop)->where('invoice_id', $one->invoice_id)->get();
                $earned = $rows->where('kind', 'earned');
                $more = round($earned->sum('amount') * $part + $rows->where('kind', 'refund')->sum('amount'), 2);
                if (abs($more) >= 0.01) {
                    // It falls due together with what it takes back, so that it never lowers something else before.
                    Entry::create(['shop_id' => $shop, 'invoice_id' => $one->invoice_id, 'service_id' => $earned->first()?->service_id, 'kind' => 'refund', 'currency_code' => $earned->first()->currency_code, 'amount' => -$more, 'due_at' => $earned->min('due_at')]);
                }
            });
        }
    }

    /** @return array<string, array{ready: float, later: float}> by currency */
    public static function balance(int $shop): array
    {
        $all = [];
        foreach (Entry::where('shop_id', $shop)->selectRaw('currency_code, sum(case when due_at <= ? then amount else 0 end) as ready, sum(case when due_at > ? then amount else 0 end) as later', [now(), now()])->groupBy('currency_code')->orderBy('currency_code')->get() as $row) {
            $all[$row->currency_code] = ['ready' => round((float) $row->ready, 2), 'later' => round((float) $row->later, 2)];
        }

        return $all;
    }

    /** As credit in the shop, at once. */
    public static function credit(Shop $shop, string $currency): float
    {
        return self::hold($shop->id, function () use ($shop, $currency): float {
            $sum = self::balance($shop->id)[$currency]['ready'] ?? 0;
            if ($sum <= 0 || ! $shop->user_id) {
                throw new Refused('nothing');
            }
            $one = Payout::create(['shop_id' => $shop->id, 'currency_code' => $currency, 'amount' => $sum, 'state' => 'credit', 'done_at' => now()]);
            self::line($one, 'payout', -$sum);
            $credit = Credit::where('user_id', $shop->user_id)->where('currency_code', $currency)->lockForUpdate()->first() ?? Credit::create(['user_id' => $shop->user_id, 'currency_code' => $currency, 'amount' => 0]);
            $credit->update(['amount' => round((float) $credit->amount + $sum, 2)]);

            return $sum;
        });
    }

    public static function ask(Shop $shop, string $currency, string $way): Payout
    {
        return self::hold($shop->id, function () use ($shop, $currency, $way): Payout {
            $sum = self::balance($shop->id)[$currency]['ready'] ?? 0;
            if (self::$set['least'] <= 0 || $sum <= 0 || $sum < self::$set['least']) {
                throw new Refused('nothing');
            }
            $one = Payout::create(['shop_id' => $shop->id, 'currency_code' => $currency, 'amount' => $sum, 'way' => $way, 'state' => 'asked']);
            self::line($one, 'payout', -$sum);

            return $one;
        });
    }

    public static function done(Payout $one, ?string $note = null): bool
    {
        return self::hold($one->shop_id, fn (): bool => (bool) Payout::whereKey($one->id)->where('state', 'asked')->update(['state' => 'paid', 'note' => $note, 'done_at' => now()]));
    }

    public static function refuse(Payout $one, ?string $note = null): bool
    {
        return self::hold($one->shop_id, function () use ($one, $note): bool {
            if (! Payout::whereKey($one->id)->where('state', 'asked')->update(['state' => 'refused', 'note' => $note, 'done_at' => now()])) {
                return false;
            }
            self::line($one, 'returned', $one->amount);

            return true;
        });
    }

    public static function hand(Shop $shop, string $currency, float $amount, string $note): void
    {
        Entry::create(['shop_id' => $shop->id, 'kind' => 'by_hand', 'currency_code' => $currency, 'amount' => round($amount, 2), 'note' => $note, 'due_at' => now()]);
    }

    private static function line(Payout $one, string $kind, float $amount): void
    {
        Entry::create(['shop_id' => $one->shop_id, 'kind' => $kind, 'currency_code' => $one->currency_code, 'amount' => $amount, 'once' => "$kind:$one->id", 'due_at' => now()]);
    }
}
