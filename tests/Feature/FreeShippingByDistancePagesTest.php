<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\FakesCarts;
use Tests\Concerns\FakesShopApi;
use Tests\TestCase;

/**
 * Free shipping from an amount AND within a distance (`threshold_distance`), screen by
 * screen: free shipping is the main rule and the distance rate the secondary one. The
 * example is the business's: free from $399 within 3 km; 2 km costs $45, 5 km costs $60.
 */
class FreeShippingByDistancePagesTest extends TestCase
{
    use FakesCarts;
    use FakesShopApi;

    private const RULE = ['mode' => 'threshold_distance', 'threshold' => 399, 'maxKm' => 3];

    /** 2 km: within the distance. Quoted with a big cart, so it came out free. */
    private const NEAR = ['cost' => 0, 'regularCost' => 45, 'km' => 2, 'quoteId' => 'q1', 'serviceable' => true, 'free' => true];

    /** 5 km: farther than the 3 km, so it always pays its tier. */
    private const FAR = ['cost' => 60, 'regularCost' => 60, 'km' => 5, 'quoteId' => 'q2', 'serviceable' => true, 'free' => false];

    private const CUSTOMER = [
        'name' => 'Ana', 'phone' => '9981112233', 'neighborhood' => 'Centro', 'street' => 'Coba',
        'exteriorNumber' => '45', 'locationUrl' => 'https://www.google.com/maps?q=21.16,-86.85',
    ];

    private function visit(string $path, float|int $total, ?array $quote = null, array $more = [], array $draft = [])
    {
        $this->fakeShopApi(
            store: Http::response(['data' => $this->store([
                'delivery' => ['freeShipping' => self::RULE],
                'bankTransfer' => ['holder' => 'Tienda de Prueba SA', 'bank' => 'BBVA', 'clabe' => '012180001234567895'],
            ])]),
            more: [
                'erp.test/api/cart' => Http::response(['data' => $this->cart([
                    'items' => [$this->cartItem()],
                    'total' => $total, 'subtotal' => $total, 'discountTotal' => 0,
                ])]),
                ...$more,
            ],
        );

        $draft = [...($quote === null ? [] : ['customer' => self::CUSTOMER, 'shipping' => $quote]), ...$draft];

        return $this->withUnencryptedCookie('sf_cart', '01JAAAAAAAAAAAAAAAAAAAAAAA')
            ->withUnencryptedCookie('sf_checkout', rawurlencode(json_encode($draft)))
            ->get($path);
    }

    #[Test]
    public function el_menu_promete_el_monto_con_su_distancia(): void
    {
        $this->fakeShopApi(store: Http::response(['data' => $this->store(['delivery' => ['freeShipping' => self::RULE]])]));

        $this->get('/mamayaya')
            ->assertOk()
            ->assertSee('Envio gratis desde $399.00 (hasta 3 km)');
    }

    #[Test]
    public function sin_ubicacion_el_carrito_ensena_la_barra_con_su_condicion(): void
    {
        $this->visit('/mamayaya/carrito', 299)
            ->assertOk()
            ->assertSee('data-threshold="399"', false)
            ->assertSee('data-max-km="3"', false)
            ->assertSee('data-free-shipping="threshold_distance"', false)
            ->assertSee('Estas a $100.00 de obtener envio gratis')
            ->assertSee('El envio gratis aplica en entregas de hasta 3 km. Lo confirmamos al indicar tu ubicacion.')
            // Without the point the distance is unknown: nothing is promised.
            ->assertSee('data-state="pending" data-cart-shipping>Por cotizar', false);
    }

    #[Test]
    public function sin_ubicacion_llegar_al_monto_no_promete_el_envio_gratis(): void
    {
        $content = $this->visit('/mamayaya/carrito', 499)
            ->assertOk()
            ->assertSee("¡Ya llegaste al monto del envio gratis! \u{1F389}")
            ->assertDontSee('¡Ya tienes envio gratis!')
            ->getContent();

        // The script keeps the same wording on every "+" and "−".
        $this->assertMatchesRegularExpression('/data-shipping-label\s+data-to-confirm\s*>/', $content);
    }

    #[Test]
    public function a_2_km_y_con_el_monto_el_carrito_si_dice_que_es_gratis(): void
    {
        $this->visit('/mamayaya/carrito', 499, self::NEAR)
            ->assertOk()
            ->assertSee("¡Ya tienes envio gratis! \u{1F389}")
            ->assertDontSee('data-to-confirm', false)
            ->assertSee('data-state="free" data-cart-shipping>Gratis', false);
    }

    #[Test]
    public function a_2_km_y_sin_llegar_al_monto_el_carrito_cobra_el_tramo_y_dice_cuanto_falta(): void
    {
        // The session's quote came out free (a bigger cart): with $299 it charges the tier.
        $this->visit('/mamayaya/carrito', 299, self::NEAR)
            ->assertOk()
            ->assertSee('Estas a $100.00 de obtener envio gratis')
            ->assertSee('Tu entrega esta a 2 km (el envio gratis aplica hasta 3 km).')
            ->assertSee('data-state="quoted" data-cart-shipping>$45.00', false);
    }

    #[Test]
    public function a_5_km_el_carrito_no_ensena_barra_y_explica_el_cobro(): void
    {
        $this->visit('/mamayaya/carrito', 575, self::FAR)
            ->assertOk()
            ->assertDontSee('data-shipping-progress', false)
            ->assertSee('El envio gratis aplica en entregas de hasta 3 km. Tu entrega esta a 5 km, asi que el envio se cobra segun la distancia.')
            ->assertSee('data-state="quoted" data-cart-shipping>$60.00', false);
    }

    /** To pick up, neither the bar nor its distance condition: there's no shipping. */
    #[Test]
    public function para_recoger_el_carrito_no_ensena_barra_ni_condicion(): void
    {
        $this->visit('/mamayaya/carrito', 299, draft: ['deliveryType' => 'pickup'])
            ->assertOk()
            ->assertDontSee('data-shipping-progress', false)
            ->assertDontSee('envio gratis aplica')
            ->assertDontSee('obtener envio gratis');
    }

    #[Test]
    public function los_datos_de_entrega_explican_el_envio_y_viajan_los_km(): void
    {
        $content = $this->visit('/mamayaya/datos', 499, self::NEAR)
            ->assertOk()
            ->assertSee('data-max-km="3"', false)
            ->assertSee('data-state="free" data-cart-shipping>Gratis', false)
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<div class="info-note"\s+data-free-note\s*>.*?¡Tu envio es gratis!/s',
            $content,
        );
    }

    #[Test]
    public function con_otro_modo_la_nota_de_los_datos_queda_oculta(): void
    {
        $this->fakeShopApi(more: ['erp.test/api/cart' => Http::response(['data' => $this->cart()])]);

        $content = $this->withUnencryptedCookie('sf_cart', '01JAAAAAAAAAAAAAAAAAAAAAAA')->get('/mamayaya/datos')->assertOk()->getContent();

        // In the markup for the script, hidden and empty.
        $this->assertMatchesRegularExpression('/<div class="info-note"\s+hidden\s+data-free-note\s*>/', $content);
    }

    /**
     * The payment screens don't explain the shipping in a notice: their summary already says
     * "Gratis" or the amount (decision 2026-12-21).
     */
    #[Test]
    public function el_resumen_de_pago_dice_gratis_sin_aviso_aparte(): void
    {
        $this->visit('/mamayaya/pago', 499, self::NEAR)
            ->assertOk()
            ->assertSee('Gratis')
            ->assertDontSee('envio es gratis')
            ->assertDontSee('para el envio gratis');
    }

    #[Test]
    public function la_transferencia_cobra_el_tramo_sin_aviso_aparte(): void
    {
        $this->visit('/mamayaya/pago/transferencia', 299, self::NEAR)
            ->assertOk()
            ->assertDontSee('para el envio gratis')
            ->assertSee('<span class="order-detail__hint">2 km</span>', false)
            ->assertSee('<dd class="order-detail__value">$45.00</dd>', false)
            // 299 + 45.
            ->assertSee('<span class="order-detail__total-value">$344.00</span>', false);
    }

    #[Test]
    public function el_efectivo_a_5_km_cobra_la_distancia_aunque_llegue_al_monto(): void
    {
        $this->visit('/mamayaya/pago/efectivo', 575, self::FAR)
            ->assertOk()
            ->assertDontSee('envio gratis aplica')
            ->assertSee('<dd class="order-detail__value">$60.00</dd>', false)
            ->assertSee('<span class="order-detail__total-value">$635.00</span>', false);
    }

    #[Test]
    public function el_efectivo_a_2_km_y_con_el_monto_no_cobra_envio(): void
    {
        $this->visit('/mamayaya/pago/efectivo', 499, self::NEAR)
            ->assertOk()
            ->assertSee('<dd class="order-detail__value order-detail__value--free">Gratis</dd>', false)
            ->assertSee('<span class="order-detail__total-value">$499.00</span>', false);
    }
}
