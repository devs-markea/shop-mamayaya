// ---------------------------------------------------------------------------
// La modalidad del CARRITO: a domicilio o para recoger.
//
// Hasta los combos la modalidad era solo del borrador (src/lib/checkout-draft.ts):
// decia que pedir en /mamayaya/datos y el ERP no se enteraba hasta el checkout. Un
// combo puede ser solo para recoger o solo a domicilio, y el carrito arma unicamente
// los que admiten la suya, asi que ahora el carrito tambien tiene que saberla: cada
// vez que se elige en un switch se le manda con PATCH /api/cart.
//
// Lo que vuelve es el carrito entero recalculado —elegir puede armar o deshacer un
// combo—, y con el se repintan los importes del pedido que haya a la vista: el chip
// de la barra de desktop y la cifra de la barra de arriba en movil.
//
// No es la unica via: si el PATCH no llega (sin red, un borrador viejo, una pestana
// que durmio), el servidor alinea el carrito con el borrador antes de pintarlo
// (CartService::alignMode). Por eso un fallo aqui se calla.
//
// Solo navegador, como src/lib/delivery-switch.ts.
// ---------------------------------------------------------------------------

import { cartChipLabel } from './cart-view';
import type { DeliveryType } from './checkout';
import { formatPrice } from './price';

/** Lo que se lee del carrito que vuelve. Es la forma de GET /api/cart. */
export interface CartAmounts {
  deliveryType?: DeliveryType;
  subtotal: number;
  discountTotal: number;
  total: number;
  itemsCount: number;
}

async function send(type: DeliveryType): Promise<CartAmounts | null> {
  try {
    const response = await fetch('/api/cart', {
      method: 'PATCH',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ deliveryType: type }),
    });

    // 204: la sesion aun no tiene carrito, y no hay nada que repintar.
    if (!response.ok || response.status === 204) return null;

    const body = (await response.json().catch(() => null)) as { data?: CartAmounts } | null;

    return body?.data ?? null;
  } catch {
    return null;
  }
}

// Una peticion detras de otra, y solo la ULTIMA eleccion repinta. Con dos toques
// seguidos, dos PATCH en paralelo podrian llegar al ERP en otro orden y dejar el
// carrito en la modalidad que se descarto.
let queue: Promise<unknown> = Promise.resolve();
let latest = 0;

/**
 * Manda la modalidad al carrito. Devuelve el carrito recalculado, o null si no hay
 * carrito, si fallo o si otra eleccion mas nueva ya la reemplazo.
 */
export function pushDeliveryType(type: DeliveryType): Promise<CartAmounts | null> {
  const ticket = ++latest;
  const run = queue.then(() => send(type));
  queue = run;

  return run.then((cart) => (ticket === latest ? cart : null));
}

/**
 * Repinta los importes del pedido que viven fuera de la pantalla: el chip de la
 * barra de desktop (importe, cifra y nombre accesible) y "Pedido $X" de la barra de
 * movil. Los que no esten en la pagina se saltan.
 */
export function paintCartAmounts(cart: CartAmounts): void {
  const chip = document.querySelector<HTMLElement>('[data-cart-chip]');
  const chipTotal = document.querySelector<HTMLElement>('[data-cart-chip-total]');
  const chipCount = document.querySelector<HTMLElement>('[data-cart-chip-count]');
  const topTotal = document.querySelector<HTMLElement>('[data-order-total]');

  if (chipTotal) chipTotal.textContent = formatPrice(cart.total);

  if (chipCount) {
    chipCount.textContent = String(cart.itemsCount);
    chipCount.hidden = cart.itemsCount <= 0;
  }

  chip?.setAttribute('aria-label', cartChipLabel(cart.total, cart.itemsCount));

  if (topTotal) topTotal.textContent = `Pedido ${formatPrice(cart.total)}`;
}
