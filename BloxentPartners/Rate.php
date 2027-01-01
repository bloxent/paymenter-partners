<?php

namespace Paymenter\Extensions\Others\BloxentPartners;

use App\Models\InvoiceItem;
use App\Models\Price;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use Closure;
use Paymenter\Extensions\Others\BloxentPartners\Models\Sold;

/**
 * What a partner adds to a price.
 *
 * Every price of Paymenter comes out of one table. In the shop of a partner it is raised in the moment it is read, so that
 * the card, the cart, the options and the bill all say the same. A service that is sold keeps what was agreed on that day,
 * wherever it is looked at later: in this shop, in the other one, or by the clock at night.
 */
final class Rate
{
    /** What the shop of this request adds, in percent. */
    public static float $shop = 0;

    /** @var list<float> what counts for the part of the page that is being worked on */
    private static array $own = [];

    public static function now(): float
    {
        return self::$own === [] ? self::$shop : self::$own[array_key_last(self::$own)];
    }

    public static function enter(float $percent): void
    {
        self::$own[] = $percent;
    }

    public static function leave(): void
    {
        array_pop(self::$own);
    }

    public static function reset(): void
    {
        self::$own = [];
    }

    public static function with(float $percent, Closure $do): mixed
    {
        self::enter($percent);
        try {
            return $do();
        } finally {
            self::leave();
        }
    }

    public static function of(?int $service): float
    {
        return $service ? (float) (Sold::where('service_id', $service)->value('uplift') ?? 0) : 0;
    }

    /** Only what is read, never what is kept: a price that is saved afterwards is not seen as changed. */
    public static function raise(Price $one): void
    {
        if (($percent = self::now()) <= 0) {
            return;
        }
        foreach (['price', 'setup_fee'] as $name) {
            if (is_numeric($is = $one->getRawOriginal($name)) && $is > 0) {
                $one->setAttribute($name, round($is * (1 + $percent / 100), 2));
                $one->syncOriginalAttribute($name);
            }
        }
    }

    /** Paymenter works out the price of a service again after an upgrade or when a coupon ends. Without us it would forget the partner. */
    public static function service(Service $one): void
    {
        if (! $one->isDirty('price') || ! $one->exists || abs(($rate = self::of($one->id)) - self::now()) < 0.001) {
            return;
        }
        // What somebody typed in by hand stays.
        if (abs((float) $one->price - (float) self::fresh($one)->calculatePrice()) < 0.005) {
            $one->price = self::with($rate, fn (): string => self::fresh($one)->calculatePrice());
        }
    }

    private static function fresh(Service $one): Service
    {
        $copy = $one->replicate();
        $copy->id = $one->id;
        $copy->exists = true;
        $copy->setRelations([]);

        return $copy;
    }

    /** The same for the bill of an upgrade that waits. */
    public static function item(InvoiceItem $one): void
    {
        if (! $one->isDirty('price') || $one->reference_type !== ServiceUpgrade::class || ! ($upgrade = ServiceUpgrade::find($one->reference_id)) || abs(($rate = self::of($upgrade->service_id)) - self::now()) < 0.001) {
            return;
        }
        if (abs((float) $one->price - $upgrade->calculatePrice()->price) < 0.005) {
            $one->price = self::with($rate, fn (): float => ServiceUpgrade::find($one->reference_id)->calculatePrice()->price);
        }
    }
}
