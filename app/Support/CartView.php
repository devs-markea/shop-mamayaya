<?php

namespace App\Support;

use App\Services\Catalog\CatalogService;

/**
 * The cart's VIEW: the `lines` of GET /api/cart as HTML. PHP port of renderLines() in
 * resources/js/lib/cart-view.ts.
 *
 * The browser repaints the whole list with that TS function after every quantity change
 * (a "buy X get Y" group takes units from several rows, so a change can rebuild the
 * groups and reorder everything). The server paints the first render with this one.
 * BOTH MUST WRITE THE SAME BYTES: tests/Feature/Support/CartViewParityTest.php runs the
 * two on the same carts. A change here is a change there, and the other way around.
 *
 * Paints `lines` and only `lines`, branching by `kind` and never by the presence of
 * `promotion`: a normal line can bring one too.
 */
final class CartView
{
    private const SEPARATOR = ' · ';

    /**
     * The whole list. Rows give two things: the real quantity (the PATCH base) and the
     * entry order, which picks the row a group's controls edit.
     *
     * @param  array{lines: list<array>, items: list<array{id: string, quantity: int}>}  $cart
     * @param  string  $assetBase  The API host, to resolve relative image URLs.
     */
    public static function renderLines(array $cart, string $assetBase): string
    {
        $rows = [];

        foreach (array_values($cart['items'] ?? []) as $index => $item) {
            $rows[(string) $item['id']] = ['quantity' => $item['quantity'], 'index' => $index];
        }

        $host = rtrim($assetBase, '/');
        $resolve = fn (string $url) => str_starts_with($url, '/') ? $host.$url : $url;

        // The rows that gave units to some combo: their loose line says so.
        $inCombos = [];

        foreach ($cart['lines'] ?? [] as $line) {
            if (($line['kind'] ?? null) === 'combo') {
                foreach ($line['parts'] as $part) {
                    $inCombos[(string) $part['itemId']] = true;
                }
            }
        }

        // An unknown `kind` isn't painted: it isn't a plain line (it has no `itemId`).
        return implode('', array_map(fn (array $line) => match ($line['kind'] ?? null) {
            'promoGroup' => self::groupLineHtml($line, $rows, $resolve),
            'combo' => self::comboLineHtml($line, $rows, $resolve),
            'item' => self::itemLineHtml(
                $line,
                $rows[(string) $line['itemId']]['quantity'] ?? $line['quantity'],
                $resolve,
                isset($inCombos[(string) $line['itemId']]),
            ),
            default => '',
        }, $cart['lines'] ?? []));
    }

    /**
     * The combos' notices, in a single block. PHP port of renderComboHints() in
     * cart-view.ts. Two kinds, never together:
     *
     *   - MODE ("Taquiza es solo para recoger"), one row each, written by the ERP and
     *     with the button that switches it. They go first: the combo is already complete.
     *   - Without any, what ONE combo with a maximum is missing (D45): how many dishes and
     *     which ones, only to read. If several are started, the closest to completion.
     *
     * What a combo without a maximum is missing isn't painted, by the user's decision
     * (D39, 2026-12-21). The API still sends it, and the AI agent uses it.
     *
     * @param  list<array>  $hints  `comboHints` of GET /api/cart.
     */
    public static function renderComboHints(array $hints): string
    {
        $modes = array_filter($hints, fn (array $hint) => ($hint['type'] ?? null) === 'deliveryType');

        if ($modes === []) {
            return self::pendingComboHtml($hints);
        }

        return implode('', array_map(function (array $hint) {
            $info = Icons::html('info', 'sm');
            $label = Js::escapeHtml((string) $hint['combo']['label']);
            $message = Js::escapeHtml((string) $hint['message']);
            $action = self::hintActionHtml($hint);

            return <<<HTML
            <div class="combo-hint">
              {$info}
              <p class="combo-hint__text"><strong>Combo {$label}</strong> · {$message}</p>
              {$action}
            </div>
            HTML;
        }, $modes));
    }

    /**
     * What the combo with a maximum closest to completion is missing: the count and its
     * dishes, required or optional. No button: the buyer only reads it. Empty without one.
     */
    private static function pendingComboHtml(array $hints): string
    {
        $pending = null;
        $left = 0;

        foreach ($hints as $hint) {
            if (($hint['type'] ?? null) !== 'missing' || empty($hint['combo']['maxUnits'])) {
                continue;
            }

            $units = self::unitsLeft($hint);

            if ($units > 0 && ($pending === null || $units < $left)) {
                $pending = $hint;
                $left = $units;
            }
        }

        if ($pending === null) {
            return '';
        }

        $info = Icons::html('info', 'sm');
        $label = Js::escapeHtml((string) $pending['combo']['label']);
        $name = Js::escapeHtml((string) $pending['combo']['name']);
        $count = $left === 1 ? 'Te falta 1 platillo' : "Te faltan {$left} platillos";
        $items = implode('', array_map(function (array $item) {
            $dish = Js::escapeHtml(trim($item['name'].' '.($item['variant'] ?? '')));

            return $item['required']
                ? "<li>{$item['quantity']}× {$dish} (obligatorio)</li>"
                : "<li>Hasta {$item['quantity']}× {$dish} (opcional)</li>";
        }, $pending['missing']));

        return <<<HTML
        <div class="combo-hint combo-hint--pending">
          {$info}
          <div class="combo-hint__text"><strong>Combo {$label}</strong> · {$count} para completar {$name}:<ul class="combo-hint__items list-unstyled">{$items}</ul></div>
        </div>
        HTML;
    }

    /** Units a combo with a maximum still needs: its required dishes plus the ones to choose. */
    private static function unitsLeft(array $hint): int
    {
        $required = array_filter($hint['missing'], fn (array $item) => $item['required']);

        return (int) ($hint['choose'] ?? 0) + array_sum(array_column($required, 'quantity'));
    }

    /** A mode notice's action: the combo would form in the other mode, so switch it right here. */
    private static function hintActionHtml(array $hint): string
    {
        $pickup = ($hint['combo']['deliveryScope'] ?? null) === 'pickup';

        return '<button class="combo-hint__action btn-plain" type="button" data-switch-delivery="'.($pickup ? 'pickup' : 'delivery').'">'
            .($pickup ? 'Pedir para recoger' : 'Pedir a domicilio').'</button>';
    }

    /** "Grande · Guacamole x2": what tells two lines of the same dish apart. */
    public static function describeSelection(array $selection, string $separator = self::SEPARATOR): string
    {
        $options = self::describeOptions($selection['options'] ?? [], $separator);
        $variant = $selection['variantName'] ?? null;

        if (! $variant) {
            return $options;
        }

        return $options !== '' ? $variant.$separator.$options : $variant;
    }

    /** Only the customizations: "Guacamole x2 · Queso". Empty when there are none. */
    public static function describeOptions(array $options, string $separator = self::SEPARATOR): string
    {
        return implode($separator, array_map(
            fn (array $option) => $option['quantity'] > 1 ? "{$option['label']} x{$option['quantity']}" : $option['label'],
            $options,
        ));
    }

    /** The dish name, linked to its page while there still is one (`productSlug` null: removed). */
    private static function titleHtml(array $line): string
    {
        $name = Js::escapeHtml((string) $line['name']);

        if (empty($line['productSlug'])) {
            return $name;
        }

        return '<a class="text-reset" href="/mamayaya/'.Js::encodeURIComponent((string) $line['productSlug']).'">'.$name.'</a>';
    }

    /** Mirror of <x-quantity-stepper>, as a string. */
    private static function stepperHtml(int|float $quantity, string $itemName, bool $canDecrease): string
    {
        $name = Js::escapeHtml($itemName);
        $disabled = $canDecrease ? '' : ' disabled';
        $plus = Icons::html('plus', 'sm');

        return <<<HTML
        <div class="stepper" data-stepper>
          <button class="stepper__button stepper__button--minus btn-plain" type="button" aria-label="Quitar una unidad de {$name}" data-step="-1"{$disabled}><span class="stepper__minus"></span></button>
          <span class="stepper__value" aria-live="polite" data-quantity>{$quantity}</span>
          <button class="stepper__button stepper__button--plus btn-plain" type="button" aria-label="Agregar una unidad de {$name}" data-step="1">{$plus}</button>
        </div>
        HTML;
    }

    /**
     * A line's controls: trash, price pair and counter. They always act on a ROW of
     * cart_items (what PATCH can change), so the three numbers may differ: the row's real
     * quantity, what the trash takes, and what is shown.
     */
    private static function controlsHtml(
        string $itemId,
        string $name,
        int|float $rowQuantity,
        int|float $removeQuantity,
        int|float $display,
        bool $canDecrease,
        string $removeLabel,
        string $pricing = '',
    ): string {
        $id = Js::escapeHtml($itemId);
        $label = Js::escapeHtml($removeLabel);
        $trash = Icons::html('trash', 'sm');
        $stepper = self::stepperHtml($display, $name, $canDecrease);

        return <<<HTML
        <div class="order-item__actions" data-row data-line-id="{$id}" data-row-quantity="{$rowQuantity}" data-line-quantity="{$removeQuantity}">
          <button class="order-item__remove btn-plain" type="button" aria-label="Quitar {$label} del pedido" data-remove-line>{$trash}</button>
          {$pricing}
          {$stepper}
        </div>
        HTML;
    }

    /** The photo box, or nothing: a dish without a photo leaves no gap. */
    private static function mediaHtml(mixed $image, callable $resolve): string
    {
        if (! CatalogService::hasImage($image)) {
            return '';
        }

        $src = Js::escapeHtml($resolve($image['url']));
        $alt = Js::escapeHtml((string) ($image['alt'] ?? ''));

        return <<<HTML
        <div class="order-item__media">
          <img class="order-item__image" src="{$src}" width="70" height="70" alt="{$alt}" loading="lazy" decoding="async">
        </div>
        HTML;
    }

    /**
     * The badge next to the name; the promotion's name goes in the title. A combo line uses
     * the same one ("Combo · 20%"), with the combo's name.
     *
     * @param  array{name: string, label: string}  $promotion
     */
    private static function badgeHtml(array $promotion): string
    {
        return '<span class="promo-badge order-item__badge" title="'.Js::escapeHtml((string) $promotion['name']).'">'
            .Icons::html('tag', 'sm')
            .'<span class="promo-badge__label">'.Js::escapeHtml((string) $promotion['label']).'</span></span>';
    }

    /** The original + final pair, only with a discount: without it there's nothing to compare. */
    private static function pricingHtml(int|float $originalTotal, int|float $total, int|float $discount): string
    {
        if ($discount <= 0 || $originalTotal <= $total) {
            return '';
        }

        return '<span class="order-item__pricing"><s class="price-was">'.Price::format($originalTotal)
            .'</s><span class="order-item__pricing-final">'.Price::format($total).'</span></span>';
    }

    private static function itemLineHtml(array $line, int|float $rowQuantity, callable $resolve, bool $inCombo): string
    {
        $selection = self::describeSelection($line);

        // The row gives units to a group or a combo besides this line.
        $split = $rowQuantity > $line['quantity'];
        $hint = $line['promoHint'] ?? null;

        $notes = [];

        if ($hint) {
            $notes[] = ['text' => "Agrega {$hint['missing']} ".($hint['missing'] === 1 ? 'unidad' : 'unidades')." mas y aprovecha el {$hint['label']}", 'muted' => false];
        }

        if ($split) {
            $notes[] = [
                'text' => $inCombo ? 'Las demás unidades ya están en el combo.' : 'Las demas unidades de esta configuracion ya estan en la promocion.',
                'muted' => true,
            ];
        }

        $media = self::mediaHtml($line['image'] ?? null, $resolve);
        $title = self::titleHtml($line).(! empty($line['promotion']) ? self::badgeHtml($line['promotion']) : '');
        $custom = $selection !== '' ? '<p class="order-item__custom">'.Js::escapeHtml($selection).'</p>' : '';
        $price = Price::format($line['total']);
        $notesHtml = implode('', array_map(
            fn (array $note) => '<p class="order-item__hint'.($note['muted'] ? ' order-item__hint--muted' : '').'">'.Js::escapeHtml($note['text']).'</p>',
            $notes,
        ));
        $controls = self::controlsHtml(
            itemId: (string) $line['itemId'],
            name: (string) $line['name'],
            rowQuantity: $rowQuantity,
            removeQuantity: $line['quantity'],
            display: $line['quantity'],
            canDecrease: $line['quantity'] > 1,
            removeLabel: (string) $line['name'],
            pricing: self::pricingHtml($line['originalTotal'], $line['total'], $line['discount']),
        );

        return <<<HTML
        <li class="order-item">
          {$media}
          <div class="order-item__body">
            <div class="order-item__head">
              <div class="order-item__info">
                <h2 class="order-item__title">{$title}</h2>
                {$custom}
              </div>
              <span class="order-item__price">{$price}</span>
            </div>
            {$notesHtml}
            {$controls}
          </div>
        </li>
        HTML;
    }

    /** A unit of the group, named as the dish it is ("Hamburguesa - Doble"). */
    private static function unitHtml(array $unit, string $productName): string
    {
        $title = Js::escapeHtml(! empty($unit['variantName']) ? "{$productName} - {$unit['variantName']}" : $productName);
        $options = self::describeOptions($unit['options'] ?? []);
        $optionsHtml = $options !== '' ? '<span class="promo-unit__options">'.Js::escapeHtml($options).'</span>' : '';

        // "GRATIS" alone: the free unit is free whole, customizations included.
        $amount = ! empty($unit['isFree'])
            ? '<span class="promo-unit__free">GRATIS</span>'
            : '<span class="promo-unit__price">'.Price::format($unit['unitPrice']).'</span>';

        $class = ! empty($unit['isFree']) ? 'promo-unit promo-unit--free' : 'promo-unit';

        return <<<HTML
        <li class="{$class}">
          <span class="promo-unit__info">
            <span class="promo-unit__label">{$title}</span>
            {$optionsHtml}
          </span>
          {$amount}
        </li>
        HTML;
    }

    /**
     * The row a group's counter and trash edit: the LAST one into the cart of those giving
     * it units (by `items` order, not `units`, which the promotion engine orders).
     */
    private static function lastRow(array $units, array $rows): ?array
    {
        $last = null;

        foreach ($units as $unit) {
            $row = $rows[(string) $unit['itemId']] ?? null;
            // Without a row there's nothing to edit; it stays behind any other.
            $index = $row['index'] ?? -1;

            if ($last && $index < $last['index']) {
                continue;
            }

            $last = ['itemId' => (string) $unit['itemId'], 'quantity' => $row['quantity'] ?? 1, 'unit' => $unit, 'index' => $index];
        }

        return $last;
    }

    private static function groupLineHtml(array $line, array $rows, callable $resolve): string
    {
        $units = implode('', array_map(fn (array $unit) => self::unitHtml($unit, (string) $line['name']), $line['units']));
        $count = count($line['units']);

        // ONE control for the whole group, outside the accordion, pointing at the last
        // row in: "+" and "−" move it and the trash removes it whole.
        $target = self::lastRow($line['units'], $rows);
        $targetLabel = $target ? self::describeSelection($target['unit']) : '';

        $controls = $target
            ? self::controlsHtml(
                itemId: $target['itemId'],
                name: (string) $line['name'],
                rowQuantity: $target['quantity'],
                removeQuantity: $target['quantity'],
                // The counter shows the GROUP's units, which is what the buyer takes.
                display: $count,
                // A group has two units or more: "−" always has something to remove.
                canDecrease: true,
                removeLabel: $targetLabel !== '' ? "{$line['name']} - {$targetLabel}" : (string) $line['name'],
                pricing: self::pricingHtml($line['originalTotal'], $line['total'], $line['discount']),
            )
            : '';

        $media = self::mediaHtml($line['image'] ?? null, $resolve);
        $title = self::titleHtml($line).self::badgeHtml($line['promotion']);
        $price = Price::format($line['total']);

        return <<<HTML
        <li class="order-item order-item--promo">
          {$media}
          <div class="order-item__body">
            <div class="order-item__head">
              <div class="order-item__info">
                <h2 class="order-item__title">{$title}</h2>
              </div>
              <span class="order-item__price">{$price}</span>
            </div>

            <details class="promo-group">
              <summary class="promo-group__summary">Ver las {$count} unidades</summary>
              <ul class="promo-group__units list-unstyled">{$units}</ul>
            </details>

            {$controls}
          </div>
        </li>
        HTML;
    }

    /**
     * "3× Taco · 1× Refresco": per dish, so two rows (two variants) of a dish add up.
     */
    private static function comboSummary(array $parts): string
    {
        $totals = [];

        foreach ($parts as $part) {
            $key = (string) $part['productId'];

            if (isset($totals[$key])) {
                $totals[$key]['quantity'] += $part['quantity'];
            } else {
                $totals[$key] = ['name' => (string) $part['name'], 'quantity' => $part['quantity']];
            }
        }

        return implode(self::SEPARATOR, array_map(fn (array $entry) => "{$entry['quantity']}× {$entry['name']}", $totals));
    }

    /** A combo part in the breakdown: "3× Taco - Con queso" and its discounted amount. */
    private static function comboPartHtml(array $part): string
    {
        $name = ! empty($part['variantName']) ? "{$part['name']} - {$part['variantName']}" : (string) $part['name'];
        $title = Js::escapeHtml("{$part['quantity']}× {$name}");
        $options = self::describeOptions($part['options'] ?? []);
        $optionsHtml = $options !== '' ? '<span class="promo-unit__options">'.Js::escapeHtml($options).'</span>' : '';
        $price = Price::format($part['total']);

        return <<<HTML
        <li class="promo-unit">
          <span class="promo-unit__info">
            <span class="promo-unit__label">{$title}</span>
            {$optionsHtml}
          </span>
          <span class="promo-unit__price">{$price}</span>
        </li>
        HTML;
    }

    /**
     * A formed combo. No counter, only the trash, which removes the combo whole: each row
     * goes down by the units it put in THIS combo (`row:row-quantity:units` in
     * `data-combo-parts`, since PATCH takes what's LEFT in the row).
     */
    private static function comboLineHtml(array $line, array $rows, callable $resolve): string
    {
        $parts = $line['parts'] ?? [];
        $name = (string) $line['combo']['name'];
        $escapedName = Js::escapeHtml($name);

        $partsHtml = implode('', array_map(fn (array $part) => self::comboPartHtml($part), $parts));
        $summary = self::comboSummary($parts);
        $custom = $summary !== '' ? '<p class="order-item__custom">'.Js::escapeHtml($summary).'</p>' : '';

        $removal = Js::escapeHtml(implode(' ', array_map(
            fn (array $part) => $part['itemId'].':'.($rows[(string) $part['itemId']]['quantity'] ?? $part['quantity']).':'.$part['quantity'],
            $parts,
        )));

        $media = self::mediaHtml($parts[0]['image'] ?? null, $resolve);
        $badge = self::badgeHtml(['name' => $name, 'label' => "Combo · {$line['combo']['label']}"]);
        $price = Price::format($line['total']);
        $trash = Icons::html('trash', 'sm');
        $pricing = self::pricingHtml($line['originalTotal'], $line['total'], $line['discount']);

        return <<<HTML
        <li class="order-item order-item--promo order-item--combo">
          {$media}
          <div class="order-item__body">
            <div class="order-item__head">
              <div class="order-item__info">
                <h2 class="order-item__title">{$escapedName}{$badge}</h2>
                {$custom}
              </div>
              <span class="order-item__price">{$price}</span>
            </div>

            <details class="promo-group">
              <summary class="promo-group__summary">Lo que incluye</summary>
              <ul class="promo-group__units list-unstyled">{$partsHtml}</ul>
            </details>

            <div class="order-item__actions" data-combo-parts="{$removal}">
              <button class="order-item__remove btn-plain" type="button" aria-label="Quitar el combo {$escapedName} del pedido" data-remove-combo>{$trash}</button>
              {$pricing}
            </div>
          </div>
        </li>
        HTML;
    }
}
