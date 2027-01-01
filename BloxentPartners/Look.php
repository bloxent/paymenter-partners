<?php

namespace Paymenter\Extensions\Others\BloxentPartners;

use Illuminate\Support\Facades\View;

/** The design of a partner: one of the ready ones of Roost with an own colour, or only the colour where the shop wears another theme. */
final class Look
{
    private const string ROOST = 'Paymenter\\Extensions\\Others\\Roost\\';

    /** @return list<array{id: string, name: string, line: string, settings: array<string, mixed>}> */
    public static function all(): array
    {
        $ui = self::ROOST.'Ui';

        return isset(View::getFinder()->getHints()['roost']) && class_exists($ui) ? rescue(fn (): array => array_values((array) $ui::data('designs')), [], report: false) : [];
    }

    /** @param array<string, mixed> $look {design, colour} */
    public static function design(array $look): ?string
    {
        if (self::all() === []) {
            return null;
        }
        $one = collect(self::all())->firstWhere('id', $look['design'] ?? '');
        // Without a choice it is the design of the owner, but without their pictures and words.
        $set = $one['settings'] ?? array_filter((array) (json_decode((string) config('settings.roost_design'), true)['settings'] ?? []), fn (string $key): bool => ! preg_match('/^(?:logo|footer|picture|shot\d\d|signin(?:Title|Text|Hello|Button|Picture))$/', $key), ARRAY_FILTER_USE_KEY);
        if ($ink = self::ink($look)) {
            $set = ['darkPrimary' => $ink, 'lightPrimary' => $ink, 'darkMark' => self::readable($ink, (string) ($set['darkSurface'] ?? '#292940')), 'lightMark' => self::readable($ink, (string) ($set['lightSurface'] ?? '#f9f9fe'))] + $set;
        }

        return json_encode(['from' => 'partner', 'design' => $one['id'] ?? null, 'settings' => $set], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, mixed> $look */
    public static function ink(array $look): ?string
    {
        return is_string($ink = $look['colour'] ?? null) && preg_match('/^#[0-9a-f]{6}$/iD', $ink) ? strtolower($ink) : null;
    }

    /** As the theme of Paymenter writes a colour. @param array<string, mixed> $look */
    public static function hsl(array $look): ?string
    {
        if (! $ink = self::ink($look)) {
            return null;
        }
        [$r, $g, $b] = array_map(fn (int $c): float => $c / 255, sscanf($ink, '#%02x%02x%02x'));
        [$top, $low] = [max($r, $g, $b), min($r, $g, $b)];
        [$l, $d] = [($top + $low) / 2, $top - $low];
        $h = match (true) {
            $d == 0 => 0,
            $top === $r => fmod(($g - $b) / $d + 6, 6),
            $top === $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return sprintf('hsl(%d, %d%%, %d%%)', round($h * 60), round($d == 0 ? 0 : $d / (1 - abs(2 * $l - 1)) * 100), round($l * 100));
    }

    /** The same colour, as much lighter or darker as it needs to be read on this ground. */
    public static function readable(string $ink, string $ground): string
    {
        if (! preg_match('/^#[0-9a-f]{6}$/iD', $ground)) {
            return $ink;
        }
        $to = self::light($ground) > 0.35 ? 0 : 255;
        [$r, $g, $b] = sscanf($ink, '#%02x%02x%02x');
        for ($part = 0.0; $part <= 1; $part += 0.05) {
            $try = sprintf('#%02x%02x%02x', ...array_map(fn (int $c): int => (int) round($c + ($to - $c) * $part), [$r, $g, $b]));
            [$a, $z] = [self::light($try), self::light($ground)];
            if ((max($a, $z) + 0.05) / (min($a, $z) + 0.05) >= 4.6) {
                return $try;
            }
        }

        return $to ? '#ffffff' : '#000000';
    }

    private static function light(string $ink): float
    {
        [$r, $g, $b] = array_map(fn (int $c): float => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, sscanf($ink, '#%02x%02x%02x'));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
