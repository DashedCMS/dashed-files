<?php

namespace Dashed\DashedFiles\Classes;

use Throwable;
use Dashed\DashedCore\Classes\Sites;
use Dashed\DashedCore\Models\Customsetting;

/**
 * Snellere afbeeldingen voor Core Web Vitals, per site aan te zetten en
 * standaard uit. Zolang de stand uit staat verandert er niets aan de
 * uitvoer van `<x-dashed-files::image>`.
 *
 * Met de stand aan doet het component twee dingen:
 *
 * - Een afbeelding met `:manipulations="['widen' => 1400]"` (of `fit`)
 *   krijgt een srcset met kleinere breedtes uit LADDER, nooit breder dan de
 *   gevraagde breedte. Een telefoon haalt dan geen 1400 pixels meer. Alleen
 *   breedtes die al gegenereerd zijn komen erin; de rest gaat naar de pomp.
 * - Alleen de eerste grote eager-afbeelding van de pagina krijgt
 *   `fetchpriority="high"`, de andere eager-afbeeldingen `auto`. Anders
 *   vechten logo, hero en de eerste productfoto's om dezelfde voorrang.
 *
 * Los van de stand werkt de prop `priority` altijd: dat is het LCP-beeld.
 */
final class ImagePerformance
{
    public const SETTING = 'image_performance_mode';

    /** Breedtes voor de automatische srcset. */
    public const LADDER = [400, 800, 1200, 1600];

    /** Vanaf deze breedte telt een eager-afbeelding als kandidaat voor het LCP-beeld. */
    public const LARGE_MIN_WIDTH = 600;

    private const MEMO = 'dashed-files.image-performance';

    private const PRIORITY_MEMO = 'dashed-files.image-priority-claimed';

    /**
     * Of de stand aanstaat voor de actieve site (of de gegeven site).
     * `dashed-files.images.performance_mode` (env
     * DASHED_IMAGE_PERFORMANCE_MODE) gaat erboven. Per verzoek onthouden.
     */
    public static function enabled(?string $siteId = null): bool
    {
        // Leeg volgt de instelling; true/false/1/0/on/off dwingt af.
        $forced = config('dashed-files.images.performance_mode');
        $forced = is_bool($forced) ? $forced : ($forced === null || $forced === '' ? null : filter_var($forced, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE));

        if (is_bool($forced)) {
            return $forced;
        }

        $request = app()->bound('request') ? request() : null;

        try {
            $siteId ??= (string) Sites::getActive();
        } catch (Throwable) {
            return false;
        }

        $memo = $request?->attributes->get(self::MEMO, []) ?? [];

        if (is_array($memo) && array_key_exists($siteId, $memo)) {
            return $memo[$siteId];
        }

        try {
            $enabled = (bool) Customsetting::get(self::SETTING, $siteId, false);
        } catch (Throwable) {
            $enabled = false;
        }

        if ($request) {
            $memo = is_array($memo) ? $memo : [];
            $memo[$siteId] = $enabled;
            $request->attributes->set(self::MEMO, $memo);
        }

        return $enabled;
    }

    /** De opgeslagen stand van een site, zonder de config erboven. */
    public static function stored(string $siteId): bool
    {
        try {
            return (bool) Customsetting::get(self::SETTING, $siteId, false);
        } catch (Throwable) {
            return false;
        }
    }

    public static function set(bool $enabled, string $siteId): void
    {
        Customsetting::set(self::SETTING, $enabled ? '1' : '0', $siteId);
        self::forget();
    }

    public static function forget(): void
    {
        if (app()->bound('request')) {
            request()->attributes->remove(self::MEMO);
            request()->attributes->remove(self::PRIORITY_MEMO);
        }
    }

    /**
     * De automatische ladder onder een basisbreedte: alleen kleiner dan
     * wat er gevraagd is, plus de basis zelf. Minder dan twee breedtes is
     * geen keuze, dan een lege lijst.
     *
     * @return array<int, int>
     */
    public static function autoWidths(?int $baseWidth): array
    {
        if (! $baseWidth || $baseWidth < 1) {
            return [];
        }

        $widths = array_values(array_filter(self::LADDER, fn (int $width) => $width < $baseWidth));
        $widths[] = $baseWidth;

        return count($widths) > 1 ? $widths : [];
    }

    /** De standaard `sizes` bij een automatische ladder. */
    public static function defaultSizes(string $loading): string
    {
        // `auto` laat de browser de echte breedte van de lay-out nemen,
        // maar mag alleen bij lazy; 100vw is de terugval voor oudere browsers.
        return $loading === 'lazy' ? 'auto, 100vw' : '100vw';
    }

    /**
     * Claimt de hoge voorrang voor dit verzoek. Alleen de eerste aanroep
     * krijgt true.
     */
    public static function claimHighPriority(): bool
    {
        $request = app()->bound('request') ? request() : null;

        if (! $request) {
            return false;
        }

        if ($request->attributes->get(self::PRIORITY_MEMO)) {
            return false;
        }

        $request->attributes->set(self::PRIORITY_MEMO, true);

        return true;
    }

    /** Een expliciete `priority` of `fetchpriority="high"` telt ook als geclaimd. */
    public static function markHighPriorityUsed(): void
    {
        if (app()->bound('request')) {
            request()->attributes->set(self::PRIORITY_MEMO, true);
        }
    }
}
