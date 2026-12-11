/*
 * Service worker de la mochila sin conexión (D12). Se carga dentro del service worker de la PWA
 * (vite.config.ts → workbox.importScripts) y responde antes que Workbox a:
 * - Teselas, letras e iconos del mapa (tiles.openfreemap.org): de la mochila si están; si no, de la red.
 *   El estilo y el TileJSON, al revés: primero la red (cambian cada semana) y, sin cobertura, la mochila.
 * - Fotos y audios de WordPress (/wp-content/uploads/, también por su CDN): de la mochila si están;
 *   las fotos ya vistas, de la caché «pio-fotos» (últimas 200).
 * Los audios se sirven por trozos (206) cuando el reproductor los pide así, como hace Safari.
 */
const MOCHILA = 'pio-mochila-v1';
const FOTOS = 'pio-fotos';
const MAX_FOTOS = 200;

async function deMochila(url) {
  const c = await caches.open(MOCHILA);
  return c.match(url, { ignoreVary: true });
}

async function conRango(req, resp) {
  const rango = req.headers.get('range');
  if (!rango || resp.type === 'opaque' || resp.status !== 200) return resp;
  const m = /bytes=(\d*)-(\d*)/.exec(rango);
  if (!m) return resp;
  const datos = await resp.arrayBuffer();
  const total = datos.byteLength;
  const ini = m[1] ? parseInt(m[1], 10) : Math.max(0, total - parseInt(m[2] || '0', 10));
  const fin = m[1] && m[2] ? Math.min(parseInt(m[2], 10), total - 1) : total - 1;
  if (ini >= total || ini > fin) return new Response(null, { status: 416, headers: { 'Content-Range': `bytes */${total}` } });
  return new Response(datos.slice(ini, fin + 1), {
    status: 206,
    headers: {
      'Content-Type': resp.headers.get('Content-Type') || 'audio/mpeg',
      'Content-Range': `bytes ${ini}-${fin}/${total}`,
      'Content-Length': String(fin - ini + 1),
      'Accept-Ranges': 'bytes',
    },
  });
}

async function recortarFotos(cache) {
  const claves = await cache.keys();
  for (const k of claves.slice(0, Math.max(0, claves.length - MAX_FOTOS))) await cache.delete(k);
}

async function primeroRed(req) {
  try {
    const r = await Promise.race([fetch(req), new Promise((_, no) => setTimeout(() => no(new Error('lento')), 6000))]);
    if (r.ok) return r;
    throw new Error(String(r.status));
  } catch (e) {
    const g = await deMochila(req.url);
    if (g) return g;
    throw e;
  }
}

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  let url;
  try {
    url = new URL(req.url);
  } catch {
    return;
  }
  const esMapa = url.hostname === 'tiles.openfreemap.org';
  const esArchivo = url.pathname.includes('/wp-content/uploads/');
  if (!esMapa && !esArchivo) return;

  if (esMapa && !/\.(pbf|png|json)$/.test(url.pathname)) {
    // Estilo y TileJSON
    e.respondWith(primeroRed(req));
    return;
  }
  e.respondWith(
    (async () => {
      const guardada = await deMochila(req.url);
      if (guardada) return conRango(req, guardada);
      if (esArchivo && /\.(jpe?g|png|webp|gif|avif)$/i.test(url.pathname)) {
        const c = await caches.open(FOTOS);
        const vista = await c.match(req.url, { ignoreVary: true });
        if (vista) return vista;
        const r = await fetch(req);
        if (r.ok || r.type === 'opaque') {
          await c.put(req.url, r.clone());
          recortarFotos(c);
        }
        return r;
      }
      return fetch(req);
    })(),
  );
});
