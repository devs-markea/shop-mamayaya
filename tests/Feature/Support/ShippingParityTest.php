<?php

namespace Tests\Feature\Support;

use App\Support\Shipping;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Shipping is resolved twice: by the server when it paints a screen (App\Support\Shipping)
 * and by the browser on every "+" and every shared location (resources/js/lib/shipping.ts).
 * If the two drift apart, the amount changes on its own with the first click. This runs
 * both on the same orders, with every free shipping mode.
 */
class ShippingParityTest extends TestCase
{
    #[Test]
    public function el_servidor_y_el_navegador_resuelven_el_mismo_envio(): void
    {
        if (! (new ExecutableFinder)->find('node') || ! is_dir(base_path('node_modules/vite'))) {
            $this->markTestSkipped('Needs node and the npm dependencies (npm install).');
        }

        $byDistance = ['mode' => 'threshold_distance', 'threshold' => 399, 'maxKm' => 3];
        $near = ['cost' => 0, 'regularCost' => 45, 'km' => 2, 'quoteId' => 'q1', 'serviceable' => true, 'free' => true];
        $far = ['cost' => 60, 'regularCost' => 60, 'km' => 5.04, 'quoteId' => 'q2', 'serviceable' => true, 'free' => false];

        $cases = [];

        foreach ([499, 399, 299, 0] as $products) {
            foreach ([null, $near, $far, [...$near, 'km' => 3.04], [...$near, 'km' => 3.06], [...$near, 'regularCost' => null], [...$near, 'serviceable' => false], [...$near, 'km' => null]] as $quote) {
                $cases[] = ['pickup' => false, 'quote' => $quote, 'products' => $products, 'freeShipping' => $byDistance];
            }

            $cases[] = ['pickup' => true, 'quote' => $near, 'products' => $products, 'freeShipping' => $byDistance];
            $cases[] = ['pickup' => false, 'quote' => $far, 'products' => $products, 'freeShipping' => ['mode' => 'threshold', 'threshold' => 400]];
            $cases[] = ['pickup' => false, 'quote' => $near, 'products' => $products, 'freeShipping' => ['mode' => 'always', 'threshold' => null]];
            $cases[] = ['pickup' => false, 'quote' => $far, 'products' => $products, 'freeShipping' => ['mode' => 'none', 'threshold' => null]];
        }

        $process = new Process(['node', base_path('tests/js/resolve-shipping.mjs')], base_path(), timeout: 60);
        $process->setInput(json_encode($cases));
        $process->mustRun();

        $browser = json_decode($process->getOutput(), true);

        foreach ($cases as $index => $case) {
            $quote = Shipping::parseQuote($case['quote']);
            $label = "Case {$index}: ".json_encode($case);

            // Loose on numbers only: JSON writes 2.0 as 2.
            $this->assertEquals($browser[$index]['shipping'], Shipping::resolve($case['pickup'], $quote, $case['products'], $case['freeShipping']), $label);
            $this->assertSame($browser[$index]['note'], Shipping::freeShippingNote($case['freeShipping'], $quote, $case['products'], $case['pickup']), $label);
        }
    }
}
