<?php

namespace Tests\Feature\Support;

use App\Support\CartView;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Concerns\FakesCarts;
use Tests\TestCase;

/**
 * The cart's lines are painted by the server (App\Support\CartView) and repainted by the
 * browser (renderLines() in resources/js/lib/cart-view.ts) after every change. If the two
 * drift apart, the list changes shape on the first "+". This runs both on the same carts.
 */
class CartViewParityTest extends TestCase
{
    use FakesCarts;

    #[Test]
    public function el_servidor_y_el_navegador_pintan_lo_mismo(): void
    {
        if (! (new ExecutableFinder)->find('node') || ! is_dir(base_path('node_modules/vite'))) {
            $this->markTestSkipped('Needs node and the npm dependencies (npm install).');
        }

        $cases = [
            ['cart' => $this->cart(), 'assetBase' => 'https://erp.test/'],
            ['cart' => $this->cart(['lines' => [], 'items' => []]), 'assetBase' => 'https://erp.test'],
            ['cart' => $this->cart(['items' => []]), 'assetBase' => 'https://erp.test/tienda'],
            // Combos: the `combo` line, the leftover units and the "add more" notices.
            ['cart' => $this->comboCart(), 'assetBase' => 'https://erp.test/'],
            ['cart' => $this->comboCart(['items' => [], 'comboHints' => []]), 'assetBase' => 'https://erp.test/tienda'],
        ];

        $process = new Process(['node', base_path('tests/js/render-cart-lines.mjs')], base_path(), timeout: 60);
        $process->setInput(json_encode($cases));
        $process->mustRun();

        $browser = json_decode($process->getOutput(), true);

        foreach ($cases as $index => $case) {
            $this->assertSame($browser[$index]['lines'], CartView::renderLines($case['cart'], $case['assetBase']), "Lines, case {$index}");
            $this->assertSame($browser[$index]['hints'], CartView::renderComboHints($case['cart']['comboHints'] ?? []), "Hints, case {$index}");
        }
    }

    #[Test]
    public function un_combo_armado_ya_no_rompe_el_carrito(): void
    {
        // Until phase E, CartView read `itemId` from every line that wasn't a group: a
        // `combo` line (it has none) turned the cart page into a 500.
        $html = CartView::renderLines($this->comboCart(), 'https://erp.test');

        $this->assertStringContainsString('order-item--combo', $html);
        // The same badge as a promotion's line, with the combo's name as its title.
        $this->assertStringContainsString('<span class="promo-badge order-item__badge" title="Taquiza">', $html);
        $this->assertStringContainsString('Combo · 20%', $html);
        $this->assertStringContainsString('3× Taco · 1× Refresco', $html);
        // Two rows of the same dish (two variants) count together in the summary.
        $this->assertStringContainsString('3× Taco</p>', $html);
        $this->assertStringContainsString('2× Taco - Con queso', $html);
        $this->assertStringContainsString('Extra queso', $html);
        // The trash takes what each row put into THIS combo: row:row-quantity:units.
        $this->assertStringContainsString('data-combo-parts="t1:4:3 s1:1:1"', $html);
        $this->assertStringContainsString('data-combo-parts="t2:2:2 t3:4:1"', $html);
        // The leftover taco says where the rest of its row went.
        $this->assertStringContainsString('Las demás unidades ya están en el combo.', $html);
        // Names from the API are escaped.
        $this->assertStringContainsString('Taquiza &lt;&quot;Doble&quot;&gt;', $html);
        // An unknown kind isn't painted.
        $this->assertStringNotContainsString('Algo nuevo', $html);
    }

    /**
     * Only the mode notices, with their button. The "add more products" ones aren't painted
     * (2026-12-21): the cart doesn't offer combos.
     */
    #[Test]
    public function solo_se_pintan_los_avisos_de_modalidad(): void
    {
        $hints = $this->comboCart()['comboHints'];
        $html = CartView::renderComboHints($hints);

        $this->assertStringContainsString('<strong>Combo Por $150</strong> · Pareja es solo a domicilio.', $html);
        $this->assertStringContainsString('data-switch-delivery="delivery">Pedir a domicilio</button>', $html);
        $this->assertSame(1, substr_count($html, 'class="combo-hint"'));
        $this->assertStringNotContainsString('para completar', $html);
        $this->assertStringNotContainsString('Agregar', $html);

        $missing = array_values(array_filter($hints, fn (array $hint) => $hint['type'] === 'missing'));

        $this->assertSame('', CartView::renderComboHints($missing));
        $this->assertSame('', CartView::renderComboHints([]));
    }
}
