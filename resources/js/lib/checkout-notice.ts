// ---------------------------------------------------------------------------
// El aviso que sobrevive a una recarga de las pantallas de pago.
//
// Cuando el checkout rechaza porque el total cambio —la modalidad armo o deshizo
// un combo, o una promocion empezo o termino (ver `cartChanged` en checkout.ts)—,
// la pantalla se recarga para que el servidor la pinte entera con el carrito ya
// recalculado: el resumen, el envio, el detalle y el total. El aviso que lo explica
// tiene que seguir ahi despues, y por eso se guarda un momento en sessionStorage:
// es de esta pestana y se borra al leerlo.
//
// Solo navegador.
// ---------------------------------------------------------------------------

const KEY = 'sf_checkout_notice';

/** Guarda el aviso para la siguiente carga de la pantalla. */
export function keepNotice(message: string): void {
  try {
    sessionStorage.setItem(KEY, message);
  } catch {
    // Sin almacenamiento (modo privado estricto) se pierde el aviso, no el pedido:
    // la pantalla se pinta igual con el total nuevo.
  }
}

/** El aviso guardado, una sola vez: leerlo lo borra. */
export function takeNotice(): string | null {
  try {
    const message = sessionStorage.getItem(KEY);
    sessionStorage.removeItem(KEY);

    return message;
  } catch {
    return null;
  }
}
