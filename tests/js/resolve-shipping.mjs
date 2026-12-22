// Resolves shipping with the browser's resolveShipping() and freeShippingNote()
// (resources/js/lib/shipping.ts), for tests/Feature/Support/ShippingParityTest.php: the
// server's PHP port (App\Support\Shipping) must reach the same amount and the same text.
//
// Reads [{pickup, quote, products, freeShipping}, ...] as JSON on stdin (the quote raw, as
// the cookie keeps it) and writes [{shipping, note}, ...] as JSON on stdout. The
// TypeScript is loaded through Vite, the same way the build reads it.
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

const root = fileURLToPath(new URL('../..', import.meta.url));

let input = '';
for await (const chunk of process.stdin) input += chunk;

const server = await createServer({
    root,
    configFile: false,
    logLevel: 'silent',
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

try {
    const { parseQuote, resolveShipping, freeShippingNote } = await server.ssrLoadModule('/resources/js/lib/shipping.ts');
    const output = JSON.parse(input).map(({ pickup, quote, products, freeShipping }) => {
        const options = { pickup, quote: parseQuote(quote), products, freeShipping };

        return { shipping: resolveShipping(options), note: freeShippingNote(options) };
    });

    process.stdout.write(JSON.stringify(output));
} finally {
    await server.close();
}
