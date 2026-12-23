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
            // What a combo with a maximum is missing: alone, and among several.
            ['cart' => $this->cart(['comboHints' => [$this->pendingHint()]]), 'assetBase' => 'https://erp.test'],
            ['cart' => $this->cart(['comboHints' => $this->severalPending()]), 'assetBase' => 'https://erp.test'],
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

    /** One without a maximum, two tied at one dish and one farther away. */
    private function severalPending(): array
    {
        $one = fn (string $id, string $name) => $this->pendingHint([
            'combo' => ['id' => $id, 'name' => $name, 'label' => '10%', 'deliveryScope' => 'all', 'maxUnits' => 3],
            'choose' => 1,
            'missing' => [['productId' => '9', 'productSlug' => null, 'name' => 'Refresco', 'variant' => null, 'quantity' => 1, 'required' => false]],
        ]);

        return [$this->comboHint(), $this->pendingHint(), $one('21', 'Cercano'), $one('22', 'Empatado')];
    }

    /** What a combo with a maximum is missing: count and dishes, as text (D45). */
    #[Test]
    public function un_combo_con_maximo_dice_que_platillos_le_faltan(): void
    {
        $html = CartView::renderComboHints([$this->pendingHint()]);

        $this->assertStringContainsString('<strong>Combo 20%</strong> · Te faltan 3 platillos para completar Elige &amp; &lt;5&gt;:', $html);
        $this->assertStringContainsString('<li>1× Torta (obligatorio)</li><li>Hasta 2× Taco Con queso (opcional)</li><li>Hasta 1× Refresco (opcional)</li>', $html);
        $this->assertStringNotContainsString('<button', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    /** A single notice: the closest to completion, and none next to a mode one (D45). */
    #[Test]
    public function solo_sale_un_aviso_de_lo_que_falta(): void
    {
        $html = CartView::renderComboHints($this->severalPending());

        $this->assertSame(1, substr_count($html, 'class="combo-hint '));
        $this->assertStringContainsString('Te falta 1 platillo para completar Cercano:', $html);

        $withMode = CartView::renderComboHints([...$this->comboCart()['comboHints'], $this->pendingHint()]);

        $this->assertStringContainsString('Pareja es solo a domicilio.', $withMode);
        $this->assertStringNotContainsString('para completar', $withMode);
    }

    /**
     * The mode notices, with their button. What a combo without a maximum is missing isn't
     * painted (D39): the cart doesn't offer combos.
     */
    #[Test]
    public function los_avisos_de_un_combo_sin_maximo_son_solo_los_de_modalidad(): void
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
