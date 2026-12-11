import { useEffect, useState } from 'react';
import { cargarFicha, cargarPaquete, cargarSendero, type Paquete } from './api';
import { guardarFicha, guardarSendero } from './datos';
import type { FichaPunto } from './tipos';

/**
 * Mochila sin conexión (D12), como «Mi mochila» de turismocazorla.info.
 *
 * Guardar una ruta, un sendero o un lugar descarga:
 * - las fichas de sus paradas y el detalle del sendero (en el almacenamiento de la app, lib/datos.tsx);
 * - fotos y audioguías (lista de /paquete/{tipo}/{id} del plugin);
 * - las teselas del mapa «Calles» de la zona (OpenFreeMap, zoom 11–14: el mapa amplía la 14 al acercarse),
 *   el TileJSON, las letras y los iconos del estilo.
 * Los archivos van a Cache Storage (`pio-mochila-v1`) y el service worker los sirve sin cobertura
 * (public/sw-mochila.js). Al borrar, solo se quitan los archivos que no usa otro elemento de la mochila.
 */

export type TipoMochila = 'ruta' | 'sendero' | 'punto';

export interface ElementoMochila {
  clave: string;
  tipo: TipoMochila;
  id: string;
  nombre: string;
  /** Versión del paquete en WordPress: si cambia, hay novedades que descargar. */
  version: string | null;
  fecha: string;
  bytes: number;
  urls: string[];
  teselas: number;
  /** Archivos que no se pudieron descargar. */
  fallos: number;
}

export interface Progreso {
  hechos: number;
  total: number;
}

export const CACHE_MOCHILA = 'pio-mochila-v1';
const CLAVE = 'pio:mochila:v1';
const ESTILO = 'https://tiles.openfreemap.org/styles/positron';
const ZOOM_MIN = 11;
const ZOOM_MAX = 14;
const MAX_TESELAS = 600;
/** Tamaño medio de una tesela vectorial, para estimar antes de descargar. */
export const BYTES_TESELA = 35_000;

export const claveMochila = (tipo: TipoMochila, id: string) => `${tipo}-${id}`;

// ---------- Estado compartido ----------

function leer(): Record<string, ElementoMochila> {
  try {
    return JSON.parse(localStorage.getItem(CLAVE) || '{}') as Record<string, ElementoMochila>;
  } catch {
    return {};
  }
}
let elementos = leer();
let progresos: Record<string, Progreso> = {};
let errores: Record<string, string> = {};
const oyentes = new Set<() => void>();
const avisar = () => oyentes.forEach((o) => o());

function guardarEstado(nuevo: Record<string, ElementoMochila>) {
  elementos = nuevo;
  try {
    localStorage.setItem(CLAVE, JSON.stringify(nuevo));
  } catch {
    /* sin espacio: se queda en memoria */
  }
  avisar();
}

export function useMochila() {
  const [, refrescar] = useState(0);
  useEffect(() => {
    const o = () => refrescar((n) => n + 1);
    oyentes.add(o);
    return () => {
      oyentes.delete(o);
    };
  }, []);
  return {
    elementos: Object.values(elementos).sort((a, b) => b.fecha.localeCompare(a.fecha)),
    elemento: (tipo: TipoMochila, id: string) => elementos[claveMochila(tipo, id)] ?? null,
    progreso: (tipo: TipoMochila, id: string) => progresos[claveMochila(tipo, id)] ?? null,
    error: (tipo: TipoMochila, id: string) => errores[claveMochila(tipo, id)] ?? null,
    guardar: guardarEnMochila,
    borrar: borrarDeMochila,
  };
}

// ---------- Teselas del mapa ----------

const lon2x = (lng: number, z: number) => Math.floor(((lng + 180) / 360) * 2 ** z);
const lat2y = (lat: number, z: number) => {
  const r = (lat * Math.PI) / 180;
  return Math.floor(((1 - Math.log(Math.tan(r) + 1 / Math.cos(r)) / Math.PI) / 2) * 2 ** z);
};

/** Teselas {z,x,y} que cubren la zona, de ZOOM_MIN a ZOOM_MAX, sin pasar de MAX_TESELAS. */
export function teselasDeZona(bbox: [number, number, number, number]): { z: number; x: number; y: number }[] {
  const [minLng, minLat, maxLng, maxLat] = bbox;
  for (let max = ZOOM_MAX; max >= ZOOM_MIN; max--) {
    const lista: { z: number; x: number; y: number }[] = [];
    for (let z = ZOOM_MIN; z <= max; z++) {
      for (let x = lon2x(minLng, z); x <= lon2x(maxLng, z); x++) {
        for (let y = lat2y(maxLat, z); y <= lat2y(minLat, z); y++) lista.push({ z, x, y });
      }
    }
    if (lista.length <= MAX_TESELAS) return lista;
  }
  return [];
}

/** URLs del mapa «Calles» para la zona: TileJSON, teselas, letras e iconos del estilo. */
async function urlsMapa(bbox: [number, number, number, number] | null): Promise<string[]> {
  if (!bbox) return [];
  const estilo = await fetch(ESTILO).then((r) => (r.ok ? r.json() : null)).catch(() => null);
  if (!estilo) return [];
  const urls: string[] = [ESTILO];
  for (const fuente of Object.values(estilo.sources ?? {}) as { type?: string; url?: string }[]) {
    if (fuente.type !== 'vector' || !fuente.url) continue;
    const tj = await fetch(fuente.url).then((r) => (r.ok ? r.json() : null)).catch(() => null);
    const plantilla: string | undefined = tj?.tiles?.[0];
    if (!plantilla) continue;
    urls.push(fuente.url);
    for (const t of teselasDeZona(bbox)) urls.push(plantilla.replace('{z}', String(t.z)).replace('{x}', String(t.x)).replace('{y}', String(t.y)));
  }
  // Letras: las fuentes del estilo y la de los números de las paradas
  const fuentes = new Set<string>(['Noto Sans Bold']);
  for (const capa of estilo.layers ?? []) {
    const tf = capa?.layout?.['text-font'];
    if (Array.isArray(tf) && tf.every((f: unknown) => typeof f === 'string')) fuentes.add(tf.join(','));
  }
  if (typeof estilo.glyphs === 'string') {
    for (const f of fuentes) for (const rango of ['0-255', '256-511', '8192-8447']) urls.push(new URL(estilo.glyphs.replace('{fontstack}', f).replace('{range}', rango)).href);
  }
  if (typeof estilo.sprite === 'string') for (const s of ['', '@2x']) for (const ext of ['.json', '.png']) urls.push(`${estilo.sprite}${s}${ext}`);
  return urls;
}

// ---------- Descarga ----------

/** Descarga una URL a la caché de la mochila. Devuelve los bytes (0 si no se saben) o null si falla. */
async function descargar(cache: Cache, url: string): Promise<number | null> {
  try {
    let r = await fetch(url, { mode: 'cors', credentials: 'omit', cache: 'no-cache' }).catch(() => null);
    if (!r) {
      // Sin cabecera CORS: se guarda «opaca» (sirve para <img> y <audio>, sin saber el tamaño)
      r = await fetch(url, { mode: 'no-cors', credentials: 'omit' });
    }
    if (!r.ok && r.type !== 'opaque') return null;
    const bytes = r.type === 'opaque' ? 0 : (await r.clone().blob()).size;
    await cache.put(url, r);
    return bytes;
  } catch {
    return null;
  }
}

async function enParalelo<T>(lista: T[], n: number, fn: (x: T) => Promise<void>) {
  let i = 0;
  await Promise.all(
    Array.from({ length: Math.min(n, lista.length) }, async () => {
      while (i < lista.length) await fn(lista[i++]);
    }),
  );
}

function recursosDeFicha(f: FichaPunto): Paquete['recursos'] {
  const fotos = [...new Set([...(f.galeria ?? []).slice(0, 1), ...(f.foto ? [f.foto] : [])])];
  return [...fotos.map((url) => ({ url, tipo: 'foto' as const, bytes: null })), ...(f.audio ? [{ url: f.audio.url, tipo: 'audio' as const, bytes: f.audio.bytes }] : [])];
}

/** Guarda (o actualiza) una ruta, un sendero o un lugar en la mochila. */
export async function guardarEnMochila(tipo: TipoMochila, id: string, nombre: string): Promise<boolean> {
  const clave = claveMochila(tipo, id);
  if (progresos[clave]) return false;
  progresos = { ...progresos, [clave]: { hechos: 0, total: 1 } };
  const { [clave]: _quitado, ...resto } = errores;
  errores = resto;
  avisar();
  try {
    if (!('caches' in window)) throw new Error('sin-cache');
    // Que el navegador no borre la mochila si se queda sin espacio (sobre todo en iPhone)
    void navigator.storage?.persist?.().catch(() => false);

    let version: string | null = null;
    let recursos: Paquete['recursos'] = [];
    let bbox: [number, number, number, number] | null = null;
    if (tipo === 'punto') {
      const f = await cargarFicha(id);
      guardarFicha(f);
      recursos = recursosDeFicha(f);
      nombre = f.nombre;
    } else {
      const p = await cargarPaquete(tipo, id);
      version = p.version;
      recursos = p.recursos;
      bbox = p.bbox;
      nombre = p.nombre || nombre;
      if (tipo === 'sendero') guardarSendero(await cargarSendero(id));
      // Fichas de las paradas, con sus fotos aunque el paquete no las traiga
      for (const pid of p.puntos) {
        const f = await cargarFicha(pid).catch(() => null);
        if (f) {
          guardarFicha(f);
          recursos.push(...recursosDeFicha(f));
        }
      }
    }
    const mapa = await urlsMapa(bbox);
    const urls = [...new Set([...recursos.map((r) => r.url), ...mapa])];
    // Tamaño conocido por WordPress, para los archivos que llegan sin CORS (no se puede medir)
    const conocidos = new Map(recursos.filter((r) => r.bytes).map((r) => [r.url, r.bytes as number]));
    const cache = await caches.open(CACHE_MOCHILA);
    let hechos = 0;
    let bytes = 0;
    let fallos = 0;
    progresos = { ...progresos, [clave]: { hechos, total: urls.length } };
    avisar();
    await enParalelo(urls, 6, async (url) => {
      const b = await descargar(cache, url);
      if (b === null) fallos++;
      else bytes += b || conocidos.get(url) || (url.endsWith('.pbf') ? BYTES_TESELA : 0);
      hechos++;
      progresos = { ...progresos, [clave]: { hechos, total: urls.length } };
      avisar();
    });
    const teselas = mapa.filter((u) => u.endsWith('.pbf') && !u.includes('/fonts/')).length;
    guardarEstado({
      ...elementos,
      [clave]: { clave, tipo, id, nombre, version, fecha: new Date().toISOString(), bytes, urls, teselas, fallos },
    });
    return true;
  } catch (e) {
    console.warn('[pio] Mochila:', e);
    errores = { ...errores, [clave]: e instanceof Error && e.message === 'sin-cache' ? 'sin-cache' : 'red' };
    return false;
  } finally {
    const { [clave]: _fin, ...otros } = progresos;
    progresos = otros;
    avisar();
  }
}

/** Quita un elemento y los archivos que no usa ningún otro. */
export async function borrarDeMochila(clave: string) {
  const el = elementos[clave];
  if (!el) return;
  const { [clave]: _quitado, ...resto } = elementos;
  guardarEstado(resto);
  if (!('caches' in window)) return;
  const enUso = new Set(Object.values(resto).flatMap((e) => e.urls));
  const cache = await caches.open(CACHE_MOCHILA);
  await Promise.all(el.urls.filter((u) => !enUso.has(u)).map((u) => cache.delete(u)));
}

/** ¿Hay una versión más nueva en WordPress? null si no se puede saber (sin conexión). */
export async function hayNovedades(el: ElementoMochila): Promise<boolean | null> {
  if (el.tipo === 'punto' || !el.version) return null;
  try {
    return (await cargarPaquete(el.tipo, el.id)).version !== el.version;
  } catch {
    return null;
  }
}

/** Espacio usado y disponible en el móvil (si el navegador lo dice). */
export async function espacioMovil(): Promise<{ usado: number; total: number; persistente: boolean } | null> {
  try {
    const e = await navigator.storage?.estimate?.();
    const persistente = (await navigator.storage?.persisted?.()) ?? false;
    return e?.quota ? { usado: e.usage ?? 0, total: e.quota, persistente } : null;
  } catch {
    return null;
  }
}

export function formatearBytes(b: number): string {
  if (b < 1024 * 1024) return `${Math.max(1, Math.round(b / 1024))} KB`;
  if (b >= 1024 ** 3) return `${(b / 1024 ** 3).toFixed(1).replace('.', ',')} GB`;
  return `${(b / 1024 / 1024).toFixed(1).replace('.', ',')} MB`;
}
