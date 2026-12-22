{{--
    "Arma un combo": the combos the dish is in, on its page (D36 of the combo rules). One
    card per combo: name and discount label, where it applies, its dishes with their
    quantity (and which are optional) and the "from" price.

    The note up top is what keeps the buyer from expecting "Agregar" to add the combo:
    a combo isn't a product, the cart forms it when the order completes it.

    `offers`: CatalogService::comboOffers().
--}}
@props(['offers'])

<section class="combo-offers" aria-labelledby="combo-offers-label">
    <x-section-label id="combo-offers-label" as="h2">Arma un combo</x-section-label>

    <p class="combo-offers__hint">Agrega los platillos por separado: el descuento se aplica en tu pedido al completar el combo.</p>

    <div class="combo-offers__list">
        @foreach ($offers as $offer)
            <article class="combo-offer">
                <div class="combo-offer__head">
                    <h3 class="combo-offer__name">
                        <span>{{ $offer['name'] }}</span>
                        <x-promo-badge :label="$offer['label']" />
                    </h3>

                    @if ($offer['scope'])
                        <span class="tag tag--optional badge">{{ $offer['scope'] }}</span>
                    @endif
                </div>

                <ul class="combo-offer__items list-unstyled">
                    @foreach ($offer['items'] as $item)
                        <li>
                            {{ $item['quantity'] }}×
                            @if ($item['href'])
                                <a href="{{ $item['href'] }}">{{ $item['name'] }}</a>
                            @else
                                {{ $item['name'] }}
                            @endif
                            @unless ($item['required'])
                                <span class="combo-offer__optional">(opcional)</span>
                            @endunless
                        </li>
                    @endforeach
                </ul>

                <div class="combo-offer__foot">
                    {{-- A reference, like the cards': the cheapest variant of each dish,
                         optional ones included. Customizations are charged apart. --}}
                    <span class="combo-offer__prices">
                        <span class="combo-offer__from">Desde</span>
                        <span class="combo-offer__price">{{ \App\Support\Price::format($offer['finalPrice']) }}</span>

                        @if ($offer['originalPrice'] > $offer['finalPrice'])
                            <s class="price-was">{{ \App\Support\Price::format($offer['originalPrice']) }}</s>
                        @endif
                    </span>

                    <p class="combo-offer__note">{{ $offer['repeatable'] ? 'Se aplica las veces que lo completes.' : 'Se aplica una vez por pedido.' }}</p>
                </div>
            </article>
        @endforeach
    </div>
</section>
