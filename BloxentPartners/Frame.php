<?php

namespace Paymenter\Extensions\Others\BloxentPartners;

use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Once;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentPartners\Models\Person;
use Paymenter\Extensions\Others\BloxentPartners\Models\Shop;

/**
 * The shop under the name of a partner: name, logo, colours and address. Around a whole request when somebody opens the
 * address of a partner, or only around one letter. Who sends the bill never changes: that is a matter of law, not of looks.
 */
final class Frame
{
    /** The shop whose address was opened. */
    public static ?Shop $shop = null;

    /** Everything a partner changes. What stood there before comes back. */
    private const array KEYS = ['app.url', 'app.name', 'mail.from.name', 'filesystems.disks.public.url', 'passkeys.allowed_origins', 'passkeys.relying_party_id', 'roost.own', 'settings.app_url', 'settings.company_name', 'settings.bill_to_text', 'settings.logo', 'settings.logo_dark', 'settings.favicon', 'settings.roost_design', 'settings.theme_default_primary', 'settings.theme_default_dark-primary', 'settings.theme_default_home_page_text', 'settings.mail_from_name', 'settings.mail_header', 'settings.mail_footer', 'settings.mail_css'];

    /** Never in the shop of a partner: these belong to the owner, or only work at the address they are registered for. */
    private const array NEVER = ['admin', 'api', 'roost', 'oauth', 'bridge', 'signin', 'zrzur', 'work'];

    /** Parts of the above that customers need: the files of the design and the way into their server. */
    private const array STILL = ['roost/file/*', 'roost/game/*', 'bridge/open/*', 'bridge/join/*', 'bridge/joined'];

    /** @var list<array{0: ?Shop, 1: array<string, mixed>}> */
    private static array $before = [];

    /** @var list<string> */
    public static array $closed = [];

    public static function main(): string
    {
        return rtrim((string) (self::$before[0][1]['app.url'] ?? config('app.url')), '/');
    }

    public static function owner(): string
    {
        return (string) (self::$before[0][1]['app.name'] ?? config('app.name'));
    }

    public static function sender(): string
    {
        return (string) (self::$before[0][1]['mail.from.name'] ?? config('mail.from.name')) ?: self::owner();
    }

    /** By the address of this request, before anything else of the page is built. */
    public static function request(Request $request): void
    {
        // The same as ProxyMiddleware does, only earlier: behind a proxy the address is in a header.
        if ($proxies = array_filter((array) config('settings.trusted_proxies', []))) {
            Request::setTrustedProxies(in_array('*', $proxies, true) ? [(string) $request->server->get('REMOTE_ADDR')] : $proxies, Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PREFIX);
        }
        $host = strtolower(rescue(fn (): string => $request->getHost(), '', report: false));
        if ($host === '' || $host === strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)) || ! ($shop = Shop::where('host', $host)->first())) {
            return;
        }
        // The question whether the address leads here is answered in every state.
        if ($request->is('bxpartners/here')) {
            return;
        }
        if ($shop->state !== Shop::ON) {
            self::$closed = ['*'];

            return;
        }
        self::$shop = $shop;
        Rate::$shop = $shop->uplift;
        self::put($shop);
        self::range($shop);
    }

    /** What is not for sale here is not found here. What somebody already has stays visible for them. */
    private static function range(Shop $shop): void
    {
        if (($ids = $shop->range()) === null) {
            return;
        }
        $mine = fn ($query) => $query->select('product_id')->from((new Service)->getTable())->where('user_id', Auth::hasUser() ? Auth::id() : 0);
        Product::addGlobalScope('bxpartners', fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereIn('products.id', $ids)->orWhereIn('products.id', $mine)));
        $groups = Product::withoutGlobalScopes()->whereIn('id', $ids)->pluck('category_id')->unique()->all();
        $up = Category::withoutGlobalScopes()->pluck('parent_id', 'id');
        foreach ($groups as $at) {
            for ($n = 0; $n < 20 && ($at = $up[$at] ?? null); $n++) {
                $groups[] = $at;
            }
        }
        Category::addGlobalScope('bxpartners', fn (Builder $query) => $query->where(fn (Builder $all) => $all->whereIn('categories.id', $groups)->orWhereIn('categories.id', fn ($q) => $q->select('category_id')->from('products')->whereIn('products.id', $mine))));
    }

    /** @return bool whether this address belongs only to the shop of the owner */
    public static function shut(string $path, ?string $name = null): bool
    {
        if (self::$closed === ['*'] && ! self::$shop) {
            return true;
        }
        // The router reads "%61dmin" as "admin", and so does this.
        $path = rawurldecode($path);
        if (Str::is(self::STILL, trim($path, '/'))) {
            return false;
        }
        $first = Str::before(Str::before(strtolower(trim($path, '/')), '/'), '.');
        if ($name !== null && str_starts_with($name, 'filament.')) {
            return true;
        }
        foreach ([...self::NEVER, ...self::$closed] as $one) {
            if ($one !== '' && ($first === $one || ($name !== null && str_starts_with($name, $one.'.')))) {
                return true;
            }
        }

        return false;
    }

    /** Other extensions put links into the menus. Those that lead to a closed page are left out. */
    public static function menus(): void
    {
        foreach (['navigation', 'navigation.account', 'navigation.dashboard', 'navigation.account-dropdown'] as $event) {
            $all = Event::getListeners($event);
            if ($all === []) {
                continue;
            }
            Event::forget($event);
            foreach ($all as $one) {
                Event::listen($event, function () use ($one, $event): mixed {
                    $got = $one($event, []);
                    if (! is_array($got) || $got === []) {
                        return $got;
                    }

                    return isset($got[0]) ? array_values(array_filter(array_map(self::link(...), $got))) : self::link($got);
                });
            }
        }
    }

    /** The same for a whole page: a link to a closed page is taken out, the rest stays. */
    public static function bare(string $html): string
    {
        $new = preg_replace_callback('~<a\b[^>]*\bhref="([^"]*)"[^>]*>.*?</a>~s', function (array $m): string {
            $url = html_entity_decode($m[1]);

            return (str_starts_with($url, '/') || str_starts_with($url, url('/'))) && self::shut((string) parse_url($url, PHP_URL_PATH)) ? '' : $m[0];
        }, $html, -1, $n);

        return $new === null || ! $n ? $html : (preg_replace('~<li\b[^>]*>\s*</li>~', '', $new) ?? $new);
    }

    private static function link(mixed $one): mixed
    {
        if (! is_array($one)) {
            return $one;
        }
        if (isset($one['children'])) {
            $one['children'] = array_values(array_filter(array_map(self::link(...), $one['children'])));

            return $one['children'] === [] && ! isset($one['url']) ? null : $one;
        }
        $url = (string) ($one['url'] ?? '');
        $path = match (true) {
            isset($one['route']) => Route::getRoutes()->getByName($one['route'])?->uri(),
            $url !== '' && (str_starts_with($url, '/') || str_starts_with($url, url('/'))) => (string) parse_url($url, PHP_URL_PATH),
            default => null,
        };

        return $path !== null && self::shut($path) ? null : $one;
    }

    /** Puts the name of a shop over everything that is drawn from here on. back() takes it off again. */
    public static function put(?Shop $shop, bool $moves = true): void
    {
        // Paymenter keeps its settings as a collection. Writing one value into it would empty all the others.
        if (config('settings') instanceof Collection) {
            config(['settings' => config('settings')->all()]);
        }
        $was = [];
        $doors = array_map(fn (string $key): string => "settings.$key", array_values(preg_grep('/^oauth_[a-z]+$/', array_keys(config('settings') ?? []))));
        foreach ([...self::KEYS, ...$doors] as $key) {
            $was[$key] = config($key);
        }
        self::$before[] = [$shop, $was];
        if (! $shop) {
            // A letter to somebody of the owner that is written while the shop of a partner is open.
            if (self::$shop && $moves) {
                config(self::$before[0][1]);
                self::address(self::main());
            }

            return;
        }
        $seller = config('settings.bill_to_text') ?: (config('settings.company_name') ?: self::owner());
        $look = (array) $shop->look;
        $new = [
            'app.name' => $shop->name, 'settings.company_name' => $shop->name, 'settings.bill_to_text' => $seller, 'mail.from.name' => $shop->name, 'settings.mail_from_name' => $shop->name,
            'settings.logo' => $shop->logo, 'settings.logo_dark' => null, 'settings.favicon' => $shop->icon,
            // Their apps are registered for the address of the owner and would refuse this one.
            ...array_fill_keys($doors, false),
            'settings.theme_default_home_page_text' => $shop->about ? e($shop->about) : null,
            'roost.own' => [],
        ];
        if ($design = Look::design($look)) {
            $new['settings.roost_design'] = $design;
        }
        if ($ink = Look::hsl($look)) {
            $new += ['settings.theme_default_primary' => $ink, 'settings.theme_default_dark-primary' => $ink];
        }
        if ($look['letters'] ?? true) {
            $new += ['settings.mail_header' => '# {{ config(\'app.name\') }}', 'settings.mail_footer' => '{{ config(\'app.name\') }}'];
        }
        config($new);
        $moves ? self::address($shop->url()) : Once::flush();
    }

    private static function address(string $url): void
    {
        config(['app.url' => $url, 'settings.app_url' => $url, 'filesystems.disks.public.url' => "$url/storage", 'passkeys.allowed_origins' => [$url], 'passkeys.relying_party_id' => parse_url($url, PHP_URL_HOST)]);
        URL::forceRootUrl($url);
        URL::forceScheme((string) parse_url($url, PHP_URL_SCHEME));
        Storage::forgetDisk('public');
        Once::flush();
    }

    /** Takes off what put() laid on, as far as a letter did it. The one of the request stays until its end. */
    public static function back(): void
    {
        if (count(self::$before) <= (self::$shop ? 1 : 0)) {
            return;
        }
        [, $was] = array_pop(self::$before);
        config($was);
        if ($was['app.url']) {
            URL::forceRootUrl($was['app.url']);
            URL::forceScheme((string) (parse_url($was['app.url'], PHP_URL_SCHEME) ?: 'https'));
        }
        Storage::forgetDisk('public');
        Once::flush();
    }

    /** For tests and for a worker that goes on with the next job. */
    public static function clear(bool $all = false): void
    {
        if ($all) {
            self::$shop = null;
            Rate::$shop = 0;
            self::$closed = [];
        }
        while (count(self::$before) > (self::$shop ? 1 : 0)) {
            self::back();
        }
        Rate::reset();
    }

    /** The shop somebody belongs to, as long as its address leads here. Otherwise nothing is sent there. */
    public static function home(?int $user): ?Shop
    {
        return $user ? Person::where('user_id', $user)->whereHas('shop', fn ($q) => $q->where('state', Shop::ON)->whereNull('failed_at'))->with('shop')->first()?->shop : null;
    }

    /** Whom is a letter for? @param array<string, mixed> $data what its text may use */
    public static function reader(array $data): ?Shop
    {
        foreach ($data as $one) {
            if ($one instanceof User) {
                return self::home($one->id);
            }
        }
        foreach ($data as $one) {
            if ($one instanceof Model && $one->getAttribute('user_id')) {
                return self::home((int) $one->getAttribute('user_id'));
            }
            if ($one instanceof Model && rescue(fn (): bool => $one->user instanceof User, false, report: false)) {
                return self::home($one->user->id);
            }
        }

        return null;
    }

    /**
     * Links and names in something that is written to one person. Whatever address it was written at, it leads to the shop of this person:
     * a letter may be asked for at the address of somebody else, and that address is not theirs to get it.
     */
    public static function translate(?Shop $shop, string $text, bool $html = false, ?User $reader = null): string
    {
        $main = self::main();
        // For staff, and for partners about their own shop, the address of a partner can be just what is meant.
        $plain = ! $shop && ($reader ? $reader->role_id !== null || Shop::where('user_id', $reader->id)->exists() : ! self::$shop);
        preg_match_all('~https?://([^\s/"\'<>?#:\\\\]+)~i', $text, $hosts);
        $known = Shop::whereIn('host', array_unique(array_map(strtolower(...), $hosts[1])))->get()->keyBy('host');
        $names = $shop ? [self::owner() => true] : [];
        $text = (string) preg_replace_callback('~https?://[^\s"\'<>\\\\]+~i', function (array $m) use ($main, $shop, $known, $html, $plain, &$names): string {
            // The end of a sentence does not belong to the address.
            [$link, $end] = preg_match('~^(.*?)([).,;:!\]*_]*)$~s', $m[0], $cut) ? [$cut[1], $cut[2]] : [$m[0], ''];
            $url = $html ? html_entity_decode($link, ENT_QUOTES | ENT_HTML5) : $link;
            $of = $known[strtolower((string) parse_url($url, PHP_URL_HOST))] ?? null;
            $base = match (true) {
                $of !== null => (string) preg_replace('~^(https?://[^/?#]+).*$~is', '$1', $url),
                preg_match('~^'.preg_quote($main, '~').'(?=[/?#]|$)~i', $url) === 1 => substr($url, 0, strlen($main)),
                default => null,
            };
            if ($base === null) {
                return $m[0];
            }
            $path = substr($url, strlen($base));
            $secret = self::secret($path);
            if ($plain && ! $secret) {
                return $m[0];
            }
            $of && $of->id !== $shop?->id && $names[$of->name] = true;
            // Who holds the domain could send it elsewhere tomorrow. What opens an account only ever leads to an address of the owner.
            $to = $shop && (! $secret || $shop->lent()) ? $shop->url() : $main;
            $new = str_contains($path, 'signature=') ? self::sign($base, $to, $path) : $to.$path;

            return ($html ? e($new) : $new).$end;
        }, $text);
        if ($plain) {
            return $text;
        }
        self::$shop && self::$shop->id !== $shop?->id && $names[self::$shop->name] = true;
        $new = $shop->name ?? self::owner();
        foreach (array_keys($names) as $name) {
            $name = (string) $name;
            if (mb_strlen($name) >= 4 && $name !== $new) {
                [$old, $put] = $html ? [e($name), e($new)] : [$name, $new];
                $text = (string) preg_replace('~(?<![\p{L}\p{N}])'.preg_quote($old, '~').'(?![\p{L}\p{N}])~u', addcslashes($put, '\\$'), $text);
            }
        }

        return $text;
    }

    /** A link with which a new password can be set. */
    private static function secret(string $path): bool
    {
        $way = Str::before((string) Route::getRoutes()->getByName('password.reset')?->uri(), '{');

        return str_starts_with(ltrim(rawurldecode($path), '/'), $way === '' ? 'password/reset' : $way);
    }

    /** A signature holds for one address. Only one that is right is made anew for the other. */
    private static function sign(string $from, string $to, string $path): string
    {
        [$way, $query] = [...explode('?', $path, 2), ''];
        $rest = implode('&', array_filter(explode('&', $query), fn (string $one): bool => ! str_starts_with($one, 'signature=')));
        $mark = fn (string $base): string => hash_hmac('sha256', rtrim("$base$way?$rest", '?'), (string) config('app.key'));
        parse_str($query, $is);

        return is_string($is['signature'] ?? null) && hash_equals($mark($from), $is['signature']) ? "$to$way?".($rest === '' ? '' : "$rest&").'signature='.$mark($to) : $from.$path;
    }
}
