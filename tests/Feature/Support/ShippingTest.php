<?php

namespace Tests\Feature\Support;

use App\Support\CheckoutDraft;
use App\Support\Shipping;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ShippingTest extends TestCase
{
    private const THRESHOLD = ['mode' => 'threshold', 'threshold' => 400];

    /** Free from $399 within 3 km; the distance rate charges the rest. */
    private const BY_DISTANCE = ['mode' => 'threshold_distance', 'threshold' => 399, 'maxKm' => 3];

    private function quote(array $overrides = []): array
    {
        return Shipping::parseQuote([...['cost' => 45, 'km' => 3.3999999, 'quoteId' => 'q1', 'serviceable' => true], ...$overrides]);
    }

    #[Test]
    public function resuelve_el_envio_en_su_orden(): void
    {
        $this->assertSame('none', Shipping::resolve(true, $this->quote(), 500, self::THRESHOLD)['state']);
        // Out of area wins over free shipping: it can't promise a delivery it won't make.
        $this->assertSame('pending', Shipping::resolve(false, $this->quote(['serviceable' => false]), 500, self::THRESHOLD)['state']);
        $this->assertSame('free', Shipping::resolve(false, $this->quote(), 400, self::THRESHOLD)['state']);
        $this->assertSame(['state' => 'quoted', 'cost' => 45, 'km' => 3.4], Shipping::resolve(false, $this->quote(), 399, self::THRESHOLD));
        $this->assertSame('pending', Shipping::resolve(false, null, 100, self::THRESHOLD)['state']);
        $this->assertSame('free', Shipping::resolve(false, null, 1, ['mode' => 'always', 'threshold' => null])['state']);
    }

    #[Test]
    public function por_distancia_el_monto_y_los_km_deciden_y_la_tarifa_cobra_lo_demas(): void
    {
        $near = fn (array $more = []) => $this->quote(['km' => 2, 'cost' => 0, 'regularCost' => 45, 'free' => true, ...$more]);

        // 2 km and $499: both conditions hold.
        $this->assertSame(['state' => 'free', 'cost' => 0], Shipping::resolve(false, $near(), 499, self::BY_DISTANCE));
        // 2 km and $299: within the distance, below the amount. It charges the tier even
        // though the quote came out free (it was quoted with a bigger cart).
        $this->assertSame(['state' => 'quoted', 'cost' => 45, 'km' => 2.0], Shipping::resolve(false, $near(), 299, self::BY_DISTANCE));
        // 5 km and $499: the amount is there, the distance isn't.
        $this->assertSame(
            ['state' => 'quoted', 'cost' => 60, 'km' => 5.0],
            Shipping::resolve(false, $this->quote(['km' => 5, 'cost' => 60, 'regularCost' => 60]), 499, self::BY_DISTANCE),
        );
        // The limit is included, at one decimal: 3.04 km is 3.0.
        $this->assertSame('free', Shipping::resolve(false, $near(['km' => 3.04]), 399, self::BY_DISTANCE)['state']);
        $this->assertSame('quoted', Shipping::resolve(false, $near(['km' => 3.06]), 399, self::BY_DISTANCE)['state']);
        // A quote that was charged also crosses to free with the "+": the cart decides.
        $this->assertSame('free', Shipping::resolve(false, $this->quote(['km' => 2, 'cost' => 45, 'regularCost' => 45]), 400, self::BY_DISTANCE)['state']);
        // Without the measured point nothing is promised, not even with a big cart.
        $this->assertSame('pending', Shipping::resolve(false, null, 900, self::BY_DISTANCE)['state']);
        $this->assertSame('pending', Shipping::resolve(false, $this->quote(['km' => null]), 900, self::BY_DISTANCE)['state']);
        // A free quote from an old draft, without regularCost: it can't be priced.
        $this->assertSame('pending', Shipping::resolve(false, $near(['regularCost' => null]), 299, self::BY_DISTANCE)['state']);
        // Out of area and pickup come first.
        $this->assertSame('pending', Shipping::resolve(false, $near(['serviceable' => false]), 499, self::BY_DISTANCE)['state']);
        $this->assertSame('none', Shipping::resolve(true, $near(), 499, self::BY_DISTANCE)['state']);
    }

    #[Test]
    public function por_distancia_la_barra_solo_promete_lo_que_la_distancia_permite(): void
    {
        $this->assertSame(399, Shipping::ruleThreshold(self::BY_DISTANCE));
        $this->assertSame(400, Shipping::ruleThreshold(self::THRESHOLD));
        $this->assertSame(0, Shipping::ruleThreshold(['mode' => 'always', 'threshold' => null]));
        $this->assertSame(0, Shipping::ruleThreshold(null));

        $this->assertSame(400, Shipping::freeShippingTarget(self::THRESHOLD, $this->quote(['km' => 9])));
        // Unknown point: the bar, with the condition under it.
        $this->assertSame(399, Shipping::freeShippingTarget(self::BY_DISTANCE, null));
        $this->assertSame(399, Shipping::freeShippingTarget(self::BY_DISTANCE, $this->quote(['km' => 2])));
        // Farther away or out of area: no amount makes it free.
        $this->assertSame(0, Shipping::freeShippingTarget(self::BY_DISTANCE, $this->quote(['km' => 5])));
        $this->assertSame(0, Shipping::freeShippingTarget(self::BY_DISTANCE, $this->quote(['km' => 2, 'serviceable' => false])));
    }

    #[Test]
    public function por_distancia_explica_el_importe_del_envio(): void
    {
        $this->assertSame(
            'El envio gratis aplica en entregas de hasta 3 km. Lo confirmamos al indicar tu ubicacion.',
            Shipping::freeShippingCondition(self::BY_DISTANCE, null),
        );
        $this->assertSame(
            'Tu entrega esta a 2 km (el envio gratis aplica hasta 3 km).',
            Shipping::freeShippingCondition(self::BY_DISTANCE, $this->quote(['km' => 2])),
        );
        $this->assertSame(
            'El envio gratis aplica en entregas de hasta 3 km. Tu entrega esta a 5 km, asi que el envio se cobra segun la distancia.',
            Shipping::freeShippingCondition(self::BY_DISTANCE, $this->quote(['km' => 5])),
        );

        // One short line, only once the point is measured.
        $this->assertSame('¡Tu envio es gratis!', Shipping::freeShippingNote(self::BY_DISTANCE, $this->quote(['km' => 2]), 499));
        $this->assertSame('Te faltan $100.00 para el envio gratis.', Shipping::freeShippingNote(self::BY_DISTANCE, $this->quote(['km' => 2]), 299));
        $this->assertSame(
            'Tu entrega esta a 5 km y el envio gratis aplica hasta 3 km.',
            Shipping::freeShippingNote(self::BY_DISTANCE, $this->quote(['km' => 5]), 499),
        );

        // Nothing to say: before measuring (nothing is promised), other modes, pickup, out
        // of area (the area notice speaks).
        $this->assertSame('', Shipping::freeShippingNote(self::BY_DISTANCE, null, 499));
        $this->assertSame('', Shipping::freeShippingNote(self::BY_DISTANCE, $this->quote(['km' => null]), 499));
        $this->assertSame('', Shipping::freeShippingNote(self::THRESHOLD, $this->quote(['km' => 2]), 299));
        $this->assertSame('', Shipping::freeShippingNote(self::BY_DISTANCE, $this->quote(['km' => 2]), 299, true));
        $this->assertSame('', Shipping::freeShippingNote(self::BY_DISTANCE, $this->quote(['serviceable' => false]), 299));
        $this->assertSame('', Shipping::freeShippingCondition(self::THRESHOLD, null));
    }

    #[Test]
    public function la_cotizacion_conserva_su_tarifa_normal(): void
    {
        $quote = Shipping::quoteFromResponse(['quoteId' => 'q', 'serviceable' => true, 'distanceKm' => 2, 'cost' => 0, 'regularCost' => 45, 'free' => true]);

        $this->assertSame(45, $quote['regularCost']);
        $this->assertSame(0, $quote['cost']);
        $this->assertNull($this->quote(['regularCost' => '45'])['regularCost']);
    }

    #[Test]
    public function descarta_cotizaciones_que_no_son_de_fiar(): void
    {
        $this->assertNull(Shipping::parseQuote('x'));
        $this->assertNull($this->quote(['cost' => -5])['cost']);
        $this->assertNull($this->quote(['cost' => '45'])['cost']);
    }

    #[Test]
    public function el_aviso_de_fuera_de_zona_tiene_respaldo(): void
    {
        $quote = Shipping::quoteFromResponse(['quoteId' => 'q', 'serviceable' => false, 'message' => null]);

        $this->assertSame(Shipping::AREA_NOTICE_FALLBACK, $quote['notice']);
    }

    #[Test]
    public function rotula_el_avance_hacia_el_envio_gratis(): void
    {
        $this->assertSame(81, Shipping::progress(325, 400));
        $this->assertSame(100, Shipping::progress(500, 400));
        $this->assertSame(75, Shipping::remainingForFreeShipping(325, 400));
        $this->assertSame("Estas a \$75.00 de obtener envio gratis \u{1F389}", Shipping::freeShippingLabel(75));
        // By distance with the point unknown, the amount alone doesn't promise free shipping.
        $this->assertSame("¡Ya tienes envio gratis! \u{1F389}", Shipping::freeShippingLabel(0));
        $this->assertSame("¡Ya llegaste al monto del envio gratis! \u{1F389}", Shipping::freeShippingLabel(0, true));
        $this->assertTrue(Shipping::distanceToConfirm(self::BY_DISTANCE, null));
        $this->assertTrue(Shipping::distanceToConfirm(self::BY_DISTANCE, $this->quote(['km' => null])));
        $this->assertFalse(Shipping::distanceToConfirm(self::BY_DISTANCE, $this->quote(['km' => 2])));
        $this->assertFalse(Shipping::distanceToConfirm(self::THRESHOLD, null));
    }

    #[Test]
    public function valida_el_borrador_campo_a_campo(): void
    {
        $draft = CheckoutDraft::parse(json_encode([
            'deliveryType' => 'drone',
            'tip' => -100,
            'customer' => ['name' => 'Ana'],
            'shipping' => ['cost' => 'mucho'],
            'comments' => ['no', 'es', 'texto'],
        ]));

        $this->assertSame('delivery', $draft['deliveryType']);
        $this->assertSame(0, $draft['tip']);
        $this->assertSame(['name' => 'Ana', 'phone' => ''], $draft['customer']);
        $this->assertNull($draft['shipping']['cost']);
        $this->assertSame('', $draft['comments']);
        $this->assertSame(30, CheckoutDraft::parseTipAmount('30'));
        $this->assertNull(CheckoutDraft::parseTipAmount(12.5));
        $this->assertFalse(CheckoutDraft::hasSharedLocation($draft));
    }
}
