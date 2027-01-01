<?php

namespace Paymenter\Extensions\Others\BloxentPartners;

use App\Helpers\NotificationHelper;
use App\Models\Product;
use App\Models\User;
use Paymenter\Extensions\Others\BloxentPartners\Models\Shop;

/** From asking to the open shop. */
final class Partners
{
    public static function most(Shop $shop): float
    {
        return $shop->most ?? BloxentPartners::$set['uplift'];
    }

    public static function ask(User $user, string $name, string $host, string $about): Shop
    {
        if (! BloxentPartners::$set['open'] || Shop::where('user_id', $user->id)->exists()) {
            throw new Refused('not_open');
        }
        $shop = Shop::create(['user_id' => $user->id, 'name' => $name, 'host' => $host === '' ? null : Door::clean($host), 'about' => null, 'look' => ['why' => $about], 'state' => Shop::ASKED, 'uplift' => min(10, BloxentPartners::$set['uplift']), 'share' => BloxentPartners::$set['share']]);
        rescue(fn () => NotificationHelper::sendSystemEmailNotification('Somebody wants to become a partner', '<p>Hello,</p><p>{{ $who }} asks for a shop of their own with the name {{ $name }}.</p><p>{{ $why }}</p><p><a href="{{ $url }}">Decide about it</a></p>', data: ['who' => $user->email, 'name' => $name, 'why' => $about, 'url' => Frame::main().'/admin/bloxent-partners']));

        return $shop;
    }

    public static function accept(Shop $shop): string
    {
        $shop->update(['state' => Shop::ADDRESS]);
        PartnerMail::tell($shop, 'yes');

        return $shop->host ? Door::look($shop) : 'host_none';
    }

    public static function host(Shop $shop, string $host): string
    {
        $host = Door::clean($host, $shop->id);
        if ($host !== $shop->host) {
            $shop->update(['host' => $host, 'checked_at' => null, 'failed_at' => null] + ($shop->state === Shop::ON ? ['state' => Shop::ADDRESS] : []));
        }

        return $shop->state === Shop::ADDRESS || $shop->state === Shop::ON ? Door::look($shop) : 'host_later';
    }

    /** @return \Illuminate\Support\Collection<int, Product> what the owner lets this shop sell */
    public static function products(Shop $shop): \Illuminate\Support\Collection
    {
        return Rate::with(0, fn () => Product::withoutGlobalScope('bxpartners')->where('hidden', false)->when($shop->only !== null, fn ($q) => $q->whereIn('id', $shop->only))->with('category', 'plans.prices')->orderBy('category_id')->orderBy('sort')->limit(300)->get());
    }
}
