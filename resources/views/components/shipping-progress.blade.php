{{--
    The progress bar towards free shipping. The screen decides whether it's mounted (not
    with an empty order). Reaching the threshold changes the text, not the color; the copy
    lives in App\Support\Shipping / resources/js/lib/shipping.ts, because the script
    rewrites it on every quantity change. Port of src/components/ShippingProgress.astro.

    `note`: the condition of free shipping by distance ("aplica en entregas de hasta 3
    km…"), under the bar. It doesn't depend on the amount, so the script leaves it alone.

    `toConfirm`: free shipping by distance with the point still unknown. Reaching the amount
    then isn't promised as free shipping; it travels as data-to-confirm so the script keeps
    the same wording (the point doesn't change on the cart).
--}}
@props(['remaining', 'progress', 'note' => '', 'toConfirm' => false])

<section class="shipping-progress" aria-label="Progreso hacia el envio gratis">
    <p class="shipping-progress__label" data-shipping-label @if ($toConfirm) data-to-confirm @endif>{{ \App\Support\Shipping::freeShippingLabel($remaining, $toConfirm) }}</p>

    {{-- Bootstrap's .progress is the track and .progress-bar the fill. --}}
    <div
        class="progress"
        role="progressbar"
        aria-label="Avance del pedido hacia el envio gratis"
        aria-valuenow="{{ $progress }}"
        aria-valuemin="0"
        aria-valuemax="100"
        data-shipping-progress
    >
        <div class="progress-bar" style="width: {{ $progress }}%"></div>
    </div>

    @if ($note !== '')
        <p class="shipping-progress__note" data-shipping-note>{{ $note }}</p>
    @endif
</section>
