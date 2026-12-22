<?php

namespace App\Support;

/**
 * Shipping as the store tells it. Port of resources/js/lib/shipping.ts (which the
 * browser keeps using to repaint the summary): both must resolve and word the same state.
 *
 * NO PRICE IS COMPUTED HERE. The amount, the distance, the city and the notice come from
 * the backend (`/api/shipping/quote`). Only FREE SHIPPING is resolved here, because it's
 * earned by crossing a cart amount the browser already knows: the summary turns "Gratis"
 * on the "+" that crosses it, without a round trip.
 *
 * Quote shape: {cost: ?number, regularCost: ?number, km: ?number, lat: ?number, lng: ?number,
 * quoteId: string, serviceable: bool, free: bool, notice: string}.
 * Result shape: {state: none|free|pending|quoted, cost: number, km?: ?number}.
 *
 * Free shipping rule (`delivery.freeShipping` of GET /api/store): {mode, threshold, maxKm}.
 * Modes: none, always, threshold (from a cart amount) and threshold_distance (from a cart
 * amount AND within `maxKm` road kilometres; otherwise the distance rate is charged).
 */
final class Shipping
{
    /** The notice when the backend marks a point out of area without a message. */
    public const AREA_NOTICE_FALLBACK = 'Entregamos a domicilio en Cancun, Quintana Roo. El costo de envio de tu pedido se confirmara al finalizarlo.';

    /**
     * A valid quote, or null. Two inputs come through here and neither is trustworthy:
     * the API's answer and the draft cookie the browser writes.
     */
    public static function parseQuote(mixed $value): ?array
    {
        if (! is_array($value) || $value === []) {
            return null;
        }

        $number = fn ($input) => (is_int($input) || is_float($input)) && is_finite($input) && $input >= 0 ? $input : null;
        $coordinate = fn ($input) => (is_int($input) || is_float($input)) && is_finite($input) ? $input : null;

        // Kilometers come with full float precision: cut to the decimal they're labelled with.
        $km = $number($value['km'] ?? null);

        return [
            'cost' => $number($value['cost'] ?? null),
            // What this point pays WITHOUT free shipping (tier + extra km). With a free quote
            // `cost` is 0, and this is what the store charges if the cart drops below the
            // amount, without quoting again. Null in drafts written before it existed.
            'regularCost' => $number($value['regularCost'] ?? null),
            'km' => $km === null ? null : round($km * 10) / 10,
            'lat' => $coordinate($value['lat'] ?? null),
            'lng' => $coordinate($value['lng'] ?? null),
            'quoteId' => is_string($value['quoteId'] ?? null) ? $value['quoteId'] : '',
            // Only an explicit `false` leaves a point out of area.
            'serviceable' => ($value['serviceable'] ?? null) !== false,
            'free' => ($value['free'] ?? null) === true,
            'notice' => is_string($value['notice'] ?? null) ? $value['notice'] : '',
        ];
    }

    /**
     * From the `/api/shipping/quote` response to the store's quote. The point is set by
     * whoever asked: when recovering a session's quote it's unknown (null).
     */
    public static function quoteFromResponse(?array $data, ?array $asked = null): ?array
    {
        if (! $data) {
            return null;
        }

        $serviceable = ($data['serviceable'] ?? null) !== false;

        return self::parseQuote([
            'cost' => $data['cost'] ?? null,
            'regularCost' => $data['regularCost'] ?? null,
            'km' => $data['distanceKm'] ?? null,
            'lat' => $asked['lat'] ?? null,
            'lng' => $asked['lng'] ?? null,
            'quoteId' => $data['quoteId'] ?? null,
            'serviceable' => $serviceable,
            'free' => ($data['free'] ?? null) === true,
            'notice' => $serviceable ? '' : (($data['message'] ?? '') ?: self::AREA_NOTICE_FALLBACK),
        ]);
    }

    /**
     * Which shipping this purchase shows. The order of the answers isn't casual: pickup
     * has none; out of area there's nothing to promise (before free shipping on purpose);
     * free shipping wins over the amount; then the amount; without one, "Por cotizar".
     *
     * With `threshold_distance` free shipping is the MAIN rule and the rate the secondary one,
     * so it has its own branch (see resolveByDistance()).
     *
     * @param  array{mode: string, threshold: ?number, maxKm?: ?number}|null  $freeShipping
     */
    public static function resolve(bool $pickup, ?array $quote, float|int $products, ?array $freeShipping): array
    {
        if ($pickup) {
            return ['state' => 'none', 'cost' => 0];
        }

        if ($quote && ! $quote['serviceable']) {
            return ['state' => 'pending', 'cost' => 0];
        }

        if (self::byDistance($freeShipping)) {
            return self::resolveByDistance($quote, $products, $freeShipping);
        }

        if ($quote['free'] ?? false) {
            return ['state' => 'free', 'cost' => 0];
        }

        if (($freeShipping['mode'] ?? null) === 'always') {
            return ['state' => 'free', 'cost' => 0];
        }

        if (($freeShipping['mode'] ?? null) === 'threshold'
            && ($freeShipping['threshold'] ?? null) !== null
            && $freeShipping['threshold'] > 0
            && $products >= $freeShipping['threshold']) {
            return ['state' => 'free', 'cost' => 0];
        }

        if (($quote['cost'] ?? null) === null) {
            return ['state' => 'pending', 'cost' => 0];
        }

        return ['state' => 'quoted', 'cost' => $quote['cost'], 'km' => $quote['km']];
    }

    /**
     * Free shipping from an amount AND within a distance. Port of resolveByDistance() in
     * resources/js/lib/shipping.ts.
     *
     *   1. Without a measured point nothing is promised: "Por cotizar". The distance is what
     *      decides, and only the backend measures it.
     *   2. Within `maxKm` (limit included, one decimal, like the rate tiers) and with the
     *      products reaching the amount: free.
     *   3. Otherwise the point's regular rate. It's `regularCost`, NOT `cost`: a quote that
     *      came out free has `cost` 0, and the cart may have dropped below the amount since.
     *      Without it (an old draft) a free quote can't be priced: "Por cotizar".
     *
     * The quote's own `free` is NOT trusted here: it was decided with the cart total at the
     * moment of quoting, and the "+" and "−" of the cart move it without quoting again.
     */
    private static function resolveByDistance(?array $quote, float|int $products, array $freeShipping): array
    {
        $km = $quote['km'] ?? null;

        if ($quote === null || $km === null) {
            return ['state' => 'pending', 'cost' => 0];
        }

        if (self::withinFreeDistance($freeShipping, $km) && self::reachesThreshold($freeShipping, $products)) {
            return ['state' => 'free', 'cost' => 0];
        }

        $cost = $quote['regularCost'] ?? ($quote['free'] ? null : $quote['cost']);

        if ($cost === null) {
            return ['state' => 'pending', 'cost' => 0];
        }

        return ['state' => 'quoted', 'cost' => $cost, 'km' => $km];
    }

    /**
     * The rule's amount, for the data-* the scripts read it from: with `threshold` and
     * `threshold_distance`, and 0 with the modes that have none.
     */
    public static function ruleThreshold(?array $freeShipping): float|int
    {
        $threshold = $freeShipping['threshold'] ?? null;

        return in_array($freeShipping['mode'] ?? null, ['threshold', 'threshold_distance'], true)
            && (is_int($threshold) || is_float($threshold)) && $threshold > 0
            ? $threshold
            : 0;
    }

    /** Whether the rule is free shipping by amount and distance. */
    private static function byDistance(?array $freeShipping): bool
    {
        return ($freeShipping['mode'] ?? null) === 'threshold_distance';
    }

    /** Within the free-shipping kilometres: limit included, compared at one decimal. */
    private static function withinFreeDistance(array $freeShipping, float|int $km): bool
    {
        $maxKm = $freeShipping['maxKm'] ?? null;

        return (is_int($maxKm) || is_float($maxKm)) && $maxKm > 0 && round($km * 10) / 10 <= $maxKm;
    }

    private static function reachesThreshold(array $freeShipping, float|int $products): bool
    {
        $threshold = $freeShipping['threshold'] ?? null;

        return (is_int($threshold) || is_float($threshold)) && $threshold > 0 && $products >= $threshold;
    }

    /**
     * The amount the progress bar towards free shipping tracks, or 0 when there's no bar.
     *
     * With `threshold` it's the amount, always. With `threshold_distance` the bar only
     * promises what the distance allows: it's shown while the point is unknown (with the
     * condition written under it, see freeShippingCondition()) and when it's within the
     * kilometres; a point farther away, or out of area, has no amount to reach.
     */
    public static function freeShippingTarget(?array $freeShipping, ?array $quote): float|int
    {
        $threshold = self::ruleThreshold($freeShipping);

        if ($threshold <= 0) {
            return 0;
        }

        if (! self::byDistance($freeShipping) || $quote === null || ($quote['serviceable'] && ($quote['km'] ?? null) === null)) {
            return $threshold;
        }

        return $quote['serviceable'] && self::withinFreeDistance($freeShipping, $quote['km']) ? $threshold : 0;
    }

    /**
     * Whether free shipping by distance still depends on a point nobody measured: no quote,
     * or one without kilometres. Out of area isn't "to confirm": there's no bar there.
     */
    public static function distanceToConfirm(?array $freeShipping, ?array $quote): bool
    {
        return self::byDistance($freeShipping) && ($quote === null || ($quote['serviceable'] && ($quote['km'] ?? null) === null));
    }

    /**
     * The CONDITION of free shipping by distance, without amounts: what goes under the
     * cart's progress bar (whose label already says how much is left). Empty with any
     * other mode, and out of area, where the area notice already speaks.
     */
    public static function freeShippingCondition(?array $freeShipping, ?array $quote): string
    {
        if (! self::byDistance($freeShipping) || ($quote !== null && ! $quote['serviceable'])) {
            return '';
        }

        $limit = self::formatKm($freeShipping['maxKm'] ?? 0);
        $km = $quote['km'] ?? null;

        if ($km === null) {
            return "El envio gratis aplica en entregas de hasta {$limit}. Lo confirmamos al indicar tu ubicacion.";
        }

        if (! self::withinFreeDistance($freeShipping, $km)) {
            return self::beyondDistance($limit, $km);
        }

        return 'Tu entrega esta a '.self::formatKm($km)." (el envio gratis aplica hasta {$limit}).";
    }

    /**
     * What /mamayaya/datos says about free shipping by distance once the location is
     * shared, in one short line. Port of freeShippingNote() in resources/js/lib/shipping.ts.
     *
     * On mobile that screen has no summary with the shipping row, so this line is what
     * says how the rule came out: free, how much is left, or that the distance is too
     * far. The payment screens don't repeat it: their summary already says "Gratis" or
     * the amount. Empty with any other mode, for pickup, out of area and while the point
     * is unknown (nothing is promised before measuring).
     */
    public static function freeShippingNote(?array $freeShipping, ?array $quote, float|int $products, bool $pickup = false): string
    {
        $km = $quote['km'] ?? null;

        if ($pickup || ! self::byDistance($freeShipping) || $quote === null || ! $quote['serviceable'] || $km === null) {
            return '';
        }

        $limit = self::formatKm($freeShipping['maxKm'] ?? 0);

        if (! self::withinFreeDistance($freeShipping, $km)) {
            return 'Tu entrega esta a '.self::formatKm($km)." y el envio gratis aplica hasta {$limit}.";
        }

        if (self::reachesThreshold($freeShipping, $products)) {
            return '¡Tu envio es gratis!';
        }

        return 'Te faltan '.Price::format(self::remainingForFreeShipping($products, $freeShipping['threshold'] ?? 0)).' para el envio gratis.';
    }

    private static function beyondDistance(string $limit, float|int $km): string
    {
        return "El envio gratis aplica en entregas de hasta {$limit}. Tu entrega esta a ".self::formatKm($km).', asi que el envio se cobra segun la distancia.';
    }

    /** How shipping is labelled in a summary. `none` has no label: its row isn't painted. */
    public static function label(array $shipping): string
    {
        return match ($shipping['state']) {
            'free' => 'Gratis',
            'pending' => 'Por cotizar',
            default => Price::format($shipping['cost']),
        };
    }

    /**
     * "8.4 km": the distance next to the amount, so it can be checked against the rate.
     * Like `Intl.NumberFormat('es-MX', {maximumFractionDigits: 1})`: one decimal at most,
     * none when it's zero, and a comma between thousands.
     */
    public static function formatKm(float|int $km): string
    {
        $formatted = number_format((float) $km, 1, '.', ',');

        return (str_ends_with($formatted, '.0') ? substr($formatted, 0, -2) : $formatted).' km';
    }

    /** What the progress bar towards free shipping says. */
    public static function freeShippingLabel(float|int $remaining, bool $toConfirm = false): string
    {
        // By distance, with the point still unknown, reaching the amount isn't free shipping
        // yet: it's said without promising it (the bar's condition explains the rest).
        if ($remaining <= 0) {
            return $toConfirm ? "¡Ya llegaste al monto del envio gratis! \u{1F389}" : "¡Ya tienes envio gratis! \u{1F389}";
        }

        return 'Estas a '.Price::format($remaining)." de obtener envio gratis \u{1F389}";
    }

    /** How much is left for free shipping. 0 once reached. */
    public static function remainingForFreeShipping(float|int $total, float|int $threshold): float|int
    {
        return max(0, $threshold - $total);
    }

    /** Progress towards free shipping, as a percentage capped at 100. */
    public static function progress(float|int $total, float|int $threshold): int
    {
        if ($threshold <= 0) {
            return 100;
        }

        // Math.round(): half up, also for .5 (PHP's round() rounds half away from zero,
        // which is the same for these positive values).
        return (int) min(100, round(($total / $threshold) * 100));
    }
}
