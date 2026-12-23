<?php

namespace Tests\Concerns;

/**
 * Synthetic GET /api/cart responses covering every branch of the cart's view: plain
 * lines, discounts, incomplete "buy X get Y" hints, rows split between a line and a
 * group, groups with free units, dishes without photo or without page, and names that
 * need escaping.
 */
trait FakesCarts
{
    protected function cartLine(array $overrides = []): array
    {
        return array_replace([
            'kind' => 'item',
            'itemId' => 'a1',
            'productId' => '1',
            'productSlug' => 'tacos-al-pastor',
            'name' => 'Tacos al pastor',
            'image' => ['url' => 'https://erp.test/storage/tacos.jpg', 'alt' => 'Tacos'],
            'variantId' => '10',
            'variantName' => 'Orden grande',
            'options' => [
                ['optionId' => '51', 'label' => 'Roja', 'group' => 'Salsa', 'price' => 5, 'quantity' => 1],
                ['optionId' => '60', 'label' => 'Queso', 'group' => 'Extras', 'price' => 15, 'quantity' => 2],
            ],
            'quantity' => 2,
            'unitPrice' => 125,
            'originalTotal' => 250,
            'discount' => 0,
            'total' => 250,
            'promotion' => null,
            'promoHint' => null,
        ], $overrides);
    }

    /** A full row of the cart's `items` (what the closing screens' order detail lists). */
    protected function cartItem(array $overrides = []): array
    {
        return array_replace([
            'id' => 'a1',
            'productId' => '1',
            'productSlug' => 'tacos-al-pastor',
            'name' => 'Tacos al pastor',
            'image' => ['url' => 'https://erp.test/storage/tacos.jpg', 'alt' => 'Tacos'],
            'variantId' => '10',
            'variantName' => 'Orden grande',
            'quantity' => 2,
            'basePrice' => 90,
            'optionsTotal' => 35,
            'unitPrice' => 125,
            'originalUnitPrice' => 125,
            'originalLineTotal' => 250,
            'options' => [
                ['optionId' => '51', 'label' => 'Roja', 'group' => 'Salsa', 'price' => 5, 'quantity' => 1],
                ['optionId' => '60', 'label' => 'Queso', 'group' => 'Extras', 'price' => 15, 'quantity' => 2],
            ],
            'promotion' => null,
            'discount' => 0,
            'freeQuantity' => 0,
            'lineTotal' => 250,
        ], $overrides);
    }

    protected function cart(array $overrides = []): array
    {
        return array_replace([
            'id' => 'cart-1',
            'currency' => 'MXN',
            'itemsCount' => 7,
            'items' => [
                ['id' => 'a1', 'quantity' => 2],
                ['id' => 'b2', 'quantity' => 3],
                ['id' => 'c3', 'quantity' => 1],
                ['id' => 'd4', 'quantity' => 1],
            ],
            'lines' => [
                $this->cartLine(),
                // A discounted line whose row also gives units to the group below.
                $this->cartLine([
                    'itemId' => 'b2', 'productId' => '2', 'productSlug' => 'poke milanesa/especial', 'name' => 'Poke "Milanesa" & <Co>',
                    'image' => ['url' => '/storage/poke.jpg', 'alt' => "Poke d'Or"], 'variantName' => null, 'options' => [],
                    'quantity' => 1, 'unitPrice' => 100, 'originalTotal' => 100, 'discount' => 20, 'total' => 80,
                    'promotion' => ['id' => '1', 'name' => 'Promo 20', 'type' => 'percentage', 'source' => 'own', 'label' => '20%'],
                    'promoHint' => ['type' => 'buy_get', 'label' => '2x1', 'missing' => 1],
                ]),
                // A dish that left the catalog (no page) and has no photo.
                $this->cartLine([
                    'itemId' => 'c3', 'productSlug' => null, 'name' => 'Agua del día',
                    'image' => ['url' => '/images/placeholder-dish.svg', 'alt' => ''], 'variantName' => '', 'options' => [],
                    'quantity' => 1, 'unitPrice' => 35, 'originalTotal' => 35, 'total' => 35,
                ]),
                [
                    'kind' => 'promoGroup',
                    'productId' => '2',
                    'productSlug' => 'poke-milanesa',
                    'name' => 'Poke Milanesa',
                    'image' => ['url' => 'https://erp.test/storage/poke.jpg', 'alt' => 'Poke'],
                    'promotion' => ['id' => '2', 'name' => '2x1', 'type' => 'buy_get', 'source' => 'own', 'label' => '2x1'],
                    'units' => [
                        ['itemId' => 'd4', 'variantId' => '20', 'variantName' => 'Doble', 'options' => [['optionId' => '9', 'label' => 'Extra', 'group' => 'X', 'price' => 10, 'quantity' => 3]], 'unitPrice' => 110, 'isFree' => false],
                        ['itemId' => 'b2', 'variantId' => null, 'variantName' => null, 'options' => [], 'unitPrice' => 100, 'isFree' => true],
                        ['itemId' => 'b2', 'variantId' => null, 'variantName' => null, 'options' => [], 'unitPrice' => 100, 'isFree' => false],
                    ],
                    'originalTotal' => 310,
                    'discount' => 100,
                    'total' => 210,
                ],
            ],
            'subtotal' => 695,
            'discountTotal' => 120,
            'total' => 575,
            'shippingTotal' => 0,
            'tipTotal' => 0,
        ], $overrides);
    }

    /** One part of a `combo` line: the units of one row that went into the combo. */
    protected function comboPart(array $overrides = []): array
    {
        return array_replace([
            'itemId' => 't1',
            'productId' => '5',
            'productSlug' => 'taco',
            'name' => 'Taco',
            'image' => ['url' => 'https://erp.test/storage/taco.jpg', 'alt' => 'Taco'],
            'variantId' => '50',
            'variantName' => null,
            'options' => [],
            'quantity' => 3,
            'unitPrice' => 35,
            'originalTotal' => 105,
            'discount' => 21,
            'total' => 84,
        ], $overrides);
    }

    protected function comboLine(array $overrides = []): array
    {
        return array_replace([
            'kind' => 'combo',
            'combo' => ['id' => '12', 'name' => 'Taquiza', 'label' => '20%', 'deliveryScope' => 'pickup', 'sequence' => 1],
            'parts' => [
                $this->comboPart(),
                $this->comboPart([
                    'itemId' => 's1', 'productId' => '7', 'productSlug' => 'refresco', 'name' => 'Refresco',
                    'image' => ['url' => '/storage/refresco.jpg', 'alt' => 'Refresco'], 'variantId' => '70',
                    'quantity' => 1, 'unitPrice' => 25, 'originalTotal' => 25, 'discount' => 5, 'total' => 20,
                ]),
            ],
            'originalTotal' => 130,
            'discount' => 26,
            'total' => 104,
        ], $overrides);
    }

    /** A `comboHints` entry. */
    protected function comboHint(array $overrides = []): array
    {
        return array_replace([
            'type' => 'missing',
            'combo' => ['id' => '13', 'name' => 'Taco y torta', 'label' => '−$30', 'deliveryScope' => 'all'],
            'message' => 'Agrega 1× Taco y 2× Torta para completar Taco y torta.',
            'missing' => [
                ['productId' => '5', 'productSlug' => 'taco', 'name' => 'Taco', 'quantity' => 1, 'required' => true],
                ['productId' => '8', 'productSlug' => 'torta', 'name' => 'Torta', 'quantity' => 2, 'required' => true],
            ],
        ], $overrides);
    }

    /** What a combo with a maximum of 5 is missing (D45): one required dish and two to choose. */
    protected function pendingHint(array $overrides = []): array
    {
        return $this->comboHint(array_replace([
            'combo' => ['id' => '20', 'name' => 'Elige & <5>', 'label' => '20%', 'deliveryScope' => 'all', 'maxUnits' => 5],
            'message' => 'Agrega 1× Torta y 2 platillos a elegir para completar Elige & <5>.',
            'choose' => 2,
            'missing' => [
                ['productId' => '8', 'productSlug' => 'torta', 'name' => 'Torta', 'variantId' => null, 'variant' => null, 'quantity' => 1, 'required' => true],
                ['productId' => '5', 'productSlug' => 'taco', 'name' => 'Taco', 'variantId' => '51', 'variant' => 'Con queso', 'quantity' => 2, 'required' => false],
                ['productId' => '9', 'productSlug' => 'refresco', 'name' => 'Refresco', 'variantId' => null, 'variant' => null, 'quantity' => 1, 'required' => false],
            ],
        ], $overrides));
    }

    /**
     * Case E3 of the combo rules, for pickup: 4 tacos and a soda. The Taquiza takes three
     * tacos and the soda; the fourth taco is left over at list price. Plus a second,
     * repeated combo that mixes two variants of a dish with a customization, and a
     * hint of each kind.
     */
    protected function comboCart(array $overrides = []): array
    {
        return array_replace([
            'id' => 'cart-2',
            'currency' => 'MXN',
            'itemsCount' => 11,
            'deliveryType' => 'pickup',
            'items' => [
                ['id' => 't1', 'quantity' => 4],
                ['id' => 's1', 'quantity' => 1],
                ['id' => 't2', 'quantity' => 2],
                ['id' => 't3', 'quantity' => 4],
            ],
            'lines' => [
                $this->comboLine(),
                $this->comboLine([
                    'combo' => ['id' => '12', 'name' => 'Taquiza <"Doble">', 'label' => 'Por $150', 'deliveryScope' => 'all', 'sequence' => 2],
                    'parts' => [
                        $this->comboPart([
                            'itemId' => 't2', 'variantId' => '51', 'variantName' => 'Con queso', 'quantity' => 2,
                            'image' => ['url' => '/images/placeholder-dish.svg', 'alt' => ''],
                            'options' => [['optionId' => '31', 'label' => 'Extra queso', 'group' => 'Extras', 'price' => 10, 'quantity' => 1]],
                            'unitPrice' => 52, 'originalTotal' => 104, 'discount' => 16.8, 'total' => 87.2,
                        ]),
                        $this->comboPart([
                            'itemId' => 't3', 'quantity' => 1, 'originalTotal' => 35, 'discount' => 5.6, 'total' => 29.4,
                        ]),
                    ],
                    'originalTotal' => 139,
                    'discount' => 22.4,
                    'total' => 116.6,
                ]),
                // The taco left over from the first row: list price, no promotion (D34).
                $this->cartLine([
                    'itemId' => 't1', 'productId' => '5', 'productSlug' => 'taco', 'name' => 'Taco',
                    'image' => ['url' => 'https://erp.test/storage/taco.jpg', 'alt' => 'Taco'], 'variantName' => null, 'options' => [],
                    'quantity' => 1, 'unitPrice' => 35, 'originalTotal' => 35, 'discount' => 0, 'total' => 35,
                ]),
                // The three tacos of the last row that no combo took.
                $this->cartLine([
                    'itemId' => 't3', 'productId' => '5', 'productSlug' => 'taco', 'name' => 'Taco',
                    'image' => ['url' => 'https://erp.test/storage/taco.jpg', 'alt' => 'Taco'], 'variantName' => null, 'options' => [],
                    'quantity' => 3, 'unitPrice' => 35, 'originalTotal' => 105, 'discount' => 0, 'total' => 105,
                ]),
                // A kind this store doesn't know: not painted.
                ['kind' => 'bundle', 'name' => 'Algo nuevo'],
            ],
            'comboHints' => [
                $this->comboHint(),
                $this->comboHint([
                    'type' => 'deliveryType',
                    'combo' => ['id' => '14', 'name' => 'Pareja', 'label' => 'Por $150', 'deliveryScope' => 'delivery'],
                    'message' => 'Pareja es solo a domicilio.',
                    'missing' => [],
                ]),
                // Only an optional dish is missing, or the required one has no page: no button.
                $this->comboHint([
                    'combo' => ['id' => '15', 'name' => 'Desayuno & <café>', 'label' => '15%', 'deliveryScope' => 'all'],
                    'message' => 'Agrega 1× Chilaquiles para completar Desayuno & <café>.',
                    'missing' => [
                        ['productId' => '9', 'productSlug' => null, 'name' => 'Chilaquiles', 'quantity' => 1, 'required' => true],
                        ['productId' => '10', 'productSlug' => 'jugo', 'name' => 'Jugo', 'quantity' => 1, 'required' => false],
                    ],
                ]),
            ],
            'subtotal' => 409,
            'discountTotal' => 48.4,
            'total' => 360.6,
            'shippingTotal' => 0,
            'tipTotal' => 0,
        ], $overrides);
    }
}
