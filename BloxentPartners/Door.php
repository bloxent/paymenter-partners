<?php

namespace Paymenter\Extensions\Others\BloxentPartners;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Others\BloxentPartners\Models\Shop;
use Throwable;

/** The address of a partner: is it allowed, and does it lead here? */
final class Door
{
    /** @var array{base: string, own: bool} */
    public static array $set = ['base' => '', 'own' => true];

    /** For tests: what the address answers. */
    public static ?Closure $ask = null;

    public static function word(string $host): string
    {
        return substr(hash_hmac('sha256', 'bxpartners:'.strtolower($host), (string) config('app.key')), 0, 40);
    }

    public static function here(Request $request): Response
    {
        return response(self::word($request->getHost()))->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
    }

    /** A web server that fetches certificates by itself asks here first, so that nobody fetches one for a foreign name. */
    public static function known(Request $request): Response
    {
        $host = strtolower((string) $request->query('domain'));

        return response('', $host !== '' && Shop::where('host', $host)->whereIn('state', [Shop::ADDRESS, Shop::ON])->exists() ? 200 : 404);
    }

    /** What somebody typed becomes an address, or a word why not. */
    public static function clean(string $typed, ?int $shop = null): string
    {
        $typed = (string) preg_replace('~^[a-z]+://|[/:?#].*$~', '', mb_strtolower(trim($typed)));
        $main = strtolower((string) parse_url(Frame::main(), PHP_URL_HOST));
        $base = self::$set['base'];
        if ($base !== '' && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?$/D', $typed)) {
            $typed .= ".$base";
        }
        $host = idn_to_ascii($typed, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: '';
        if (strlen($host) > 190 || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/D', $host)) {
            throw new Refused('host_wrong');
        }
        $under = $base !== '' && str_ends_with($host, ".$base");
        if ($under && (substr_count($host, '.') !== substr_count($base, '.') + 1 || in_array(strtok($host, '.'), ['www', 'mail', 'admin', 'api', 'panel', 'login', 'pay', 'billing', 'support', 'status', 'shop'], true))) {
            throw new Refused('host_taken');
        }
        // Names under the address of the owner would look like the owner.
        if (! $under && (! self::$set['own'] || $host === $main || $host === $base || str_ends_with($host, ".$main") || str_ends_with($main, ".$host"))) {
            throw new Refused('host_not');
        }
        if (Shop::where('host', $host)->when($shop, fn ($q) => $q->whereKeyNot($shop))->exists()) {
            throw new Refused('host_taken');
        }

        return $host;
    }

    /** Looks from outside, like a visitor. Opens the shop when its address leads here. @return string the word that says how it is */
    public static function look(Shop $shop): string
    {
        if (! $shop->host || ! in_array($shop->state, [Shop::ADDRESS, Shop::ON], true)) {
            return 'host_none';
        }
        $said = self::$ask ? (self::$ask)($shop->host) : self::ask($shop->host);
        $plain = str_starts_with(Frame::main(), 'http://');
        $is = match (true) {
            $said === 'https' => 'host_good',
            $said === 'http' && $plain => 'host_good',
            $said === 'http' => 'host_https',
            default => 'host_away',
        };
        $is === 'host_good'
            ? $shop->update(['state' => Shop::ON, 'is_https' => $said === 'https', 'checked_at' => now(), 'failed_at' => null])
            // After a day it is closed. It opens by itself as soon as the address leads here again.
            : $shop->update(['checked_at' => now(), 'failed_at' => $shop->failed_at ?? now()] + ($shop->failed_at?->lt(now()->subDay()) ? ['state' => Shop::ADDRESS] : []));

        return $is;
    }

    private static function ask(string $host): string
    {
        $ours = gethostbynamel((string) parse_url(Frame::main(), PHP_URL_HOST)) ?: [];
        $ips = array_merge(gethostbynamel($host) ?: [], array_column(rescue(fn (): array => dns_get_record("$host.", DNS_AAAA) ?: [], [], report: false), 'ipv6'));
        $own = parse_url(Frame::main(), PHP_URL_PORT);
        foreach (['https' => $own ?: 443, 'http' => $own ?: 80] as $way => $port) {
            foreach (array_slice($ips, 0, 4) as $ip) {
                // Nobody uses the shop to knock on doors inside its own network.
                if (! in_array($ip, $ours, true) && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    continue;
                }
                try {
                    $at = str_contains($ip, ':') ? "[$ip]" : $ip;
                    $said = Http::timeout(8)->connectTimeout(5)->withoutRedirecting()->withOptions(['curl' => [CURLOPT_RESOLVE => ["$host:$port:$at"]]])->get("$way://$host:$port/bxpartners/here");
                    if ($said->successful() && hash_equals(self::word($host), trim(substr($said->body(), 0, 100)))) {
                        return $way;
                    }
                } catch (Throwable) {
                    // The next way.
                }
            }
        }

        return '';
    }

    /** Every five minutes those that wait or do not answer, every half hour the others. */
    public static function sweep(): void
    {
        Shop::whereNotNull('host')->where(fn ($q) => $q->where(fn ($w) => $w->where('state', Shop::ADDRESS)->where(fn ($z) => $z->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(4))->where('updated_at', '>', now()->subDays(30))))
            ->orWhere(fn ($w) => $w->where('state', Shop::ON)->where(fn ($z) => $z->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(29))->orWhere(fn ($y) => $y->whereNotNull('failed_at')->where('checked_at', '<', now()->subMinutes(4))))))->orderBy('checked_at')->limit(60)->get()->each(fn (Shop $one): string => self::look($one));
    }
}
