{{--
    "Arma un combo": the combos the dish is in, on its page (D36 of the combo rules). One
    card per combo: name and discount label, where it applies, its dishes with their
    quantity (and which are optional) and the "from" price.

    A dish whose row asks for one variant says it ("3× Taco Con queso"), and a combo that
    asks for variants of this page's dish says which one to pick ("Aplica con Taco Con
    queso", D43). Same card and same styles: the line reuses the card's note.

    A combo with `maxUnits` lets the buyer choose (D44): it says how many dishes complete it,
    and an optional dish's quantity is its cap ("Hasta 2×"), or "puedes repetirlo" when it has
    none (0).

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

                @if ($offer['maxUnits'])
                    <p class="combo-offer__note">Elige {{ $offer['maxUnits'] }} platillos en total{{ collect($offer['items'])->contains('required', true) ? ', contando los obligatorios' : '' }}</p>
                @endif

                <ul class="combo-offer__items list-unstyled">
                    @foreach ($offer['items'] as $item)
                        <li>
                            @if ($item['quantity'] > 0)
                                {{ $offer['maxUnits'] && ! $item['required'] ? 'Hasta ' : '' }}{{ $item['quantity'] }}×
                            @endif
                            @if ($item['href'])
                                <a href="{{ $item['href'] }}">{{ $item['name'] }}@if ($item['variant']) {{ $item['variant'] }}@endif</a>
                            @else
                                {{ $item['name'] }}@if ($item['variant']) {{ $item['variant'] }}@endif
                            @endif
                            @unless ($item['required'])
                                <span class="combo-offer__optional">({{ $offer['maxUnits'] && $item['quantity'] === 0 ? 'opcional, puedes repetirlo' : 'opcional' }})</span>
                            @endunless
                        </li>
                    @endforeach
                </ul>

                @if ($offer['appliesWith'])
                    <p class="combo-offer__note">Aplica con {{ $offer['appliesWith'] }}</p>
                @endif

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
