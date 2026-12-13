import { idioma, t } from '../i18n';
import type { Audio, Categoria, Datos, DetalleSendero, FichaPunto, Franja, Horario, LugarViaje, Marcador, Punto, PuntoQr, Ruta, Sendero, Temporada } from './tipos';

/**
 * Cliente de la API del plugin `pio` (D2, D19): https://turismocazorla.info/wp-json/pio/v1
 *
 * - Siempre con `?lang=` (D11), aunque de momento solo haya español.
 * - Peticiones GET «simples» (sin cabeceras propias), para que el navegador no haga
 *   petición previa de CORS desde pio.turismocazorla.info (D9).
 * - `cache: 'no-cache'`: el navegador revalida con el servidor, así un cambio en
 *   WordPress se ve al volver a abrir la app.
 */
export const URL_API = (import.meta.env.VITE_PIO_API || 'https://turismocazorla.info/wp-json/pio/v1').replace(/\/+$/, '');

export class ErrorApi extends Error {
  estado: number;
  constructor(estado: number, mensaje: string) {
    super(mensaje);
    this.estado = estado;
  }
}

async function pedir<T>(ruta: string, params: Record<string, string | number> = {}): Promise<T> {
  const url = new URL(URL_API + ruta);
  url.searchParams.set('lang', idioma);
  for (const [k, v] of Object.entries(params)) url.searchParams.set(k, String(v));
  const r = await fetch(url, { cache: 'no-cache', credentials: 'omit' });
  if (!r.ok) throw new ErrorApi(r.status, `${ruta}: ${r.status}`);
  return (await r.json()) as T;
}

// ---------- Forma cruda de la API ----------

interface CategoriaApi {
  id: number;
  nombre: string;
  slug: string;
  icono?: string | null; // plugin 0.6.1
}
interface ResumenApi {
  id: number;
  nombre: string;
  categoria: CategoriaApi | null;
  lat: number | null;
  lng: number | null;
  altitud: number | null;
  foto: string | null;
  verificado?: boolean;
}
interface FichaApi extends ResumenApi {
  descripcion?: string;
  galeria?: string[];
  direccion?: string | null;
  horario?: string | null;
  precio?: string | null;
  telefono?: string | null;
  web?: string | null;
  reserva_url?: string | null;
  video_url?: string | null;
  audio_url?: string | null;
  audio?: AudioApi | null;
  horarios?: HorarioApi | null;
  enlace?: string | null;
}
interface AudioApi {
  url: string;
  bytes: number | null;
  duracion: number | null;
}
interface HorarioApi {
  texto?: string;
  temporadas?: { nombre?: string | null; desde?: string | null; hasta?: string | null; dias?: unknown[]; textos?: unknown[] }[];
  precios?: { concepto?: string; precio?: string }[];
  notas?: string[];
  actualizado?: string | null;
  otros?: { etiqueta?: string; valor?: string }[];
}
interface SenderoApi {
  id: number;
  nombre: string;
  descripcion?: string;
  foto?: string | null;
  lat?: number | null;
  lng?: number | null;
  distancia?: number | null;
  duracion?: number | null;
  desnivel_subida?: number | null;
  desnivel_bajada?: number | null;
  dificultad?: string | null;
  tipo_recorrido?: string | null;
  senalizacion?: string | null;
  tiene_trazado?: boolean;
  enlace?: string | null;
  altitud_max?: number | null;
  altitud_min?: number | null;
  trazado?: unknown;
  perfil?: unknown;
  bbox?: unknown;
  gpx_url?: string | null;
  waypoints?: { nombre?: string; descripcion?: string; lat?: number; lng?: number }[];
  paradas?: ResumenApi[];
  audio?: AudioApi | null;
  descripcion_html?: string;
}
/** Lo que hay que descargar para la mochila (D12): /paquete/{ruta|sendero}/{id}. */
export interface Paquete {
  tipo: 'ruta' | 'sendero';
  id: string;
  nombre: string;
  version: string;
  puntos: string[];
  bbox: [number, number, number, number] | null;
  recursos: { url: string; tipo: 'foto' | 'audio'; bytes: number | null }[];
  bytes: number;
}
interface RutaApi {
  id: number;
  nombre: string;
  descripcion?: string;
  color: string | null;
  icono: string | null;
  num_paradas: number;
  distancia?: number | null;
  duracion?: number | null;
  paradas?: ResumenApi[];
  trazado?: [number, number][] | null;
}

// ---------- Limpieza ----------

const analizador = typeof DOMParser !== 'undefined' ? new DOMParser() : null;

/** Resuelve entidades HTML (&#8220;, &amp;…) que a veces deja WordPress en los títulos. */
export function textoPlano(html: string | null | undefined): string {
  if (!html) return '';
  if (!analizador) return html;
  return (analizador.parseFromString(html, 'text/html').body.textContent ?? '').replace(/\s+/g, ' ').trim();
}

const ETIQUETAS_FUERA = 'script,style,iframe,object,embed,form,input,button,textarea,select,link,meta,base,noscript';

/** Deja el HTML de la descripción sin scripts, estilos ni atributos peligrosos. */
export function sanearHtml(html: string | null | undefined): string {
  if (!html) return '';
  if (!analizador) return '';
  const doc = analizador.parseFromString(html, 'text/html');
  doc.body.querySelectorAll(ETIQUETAS_FUERA).forEach((el) => el.remove());
  doc.body.querySelectorAll('*').forEach((el) => {
    for (const a of [...el.attributes]) {
      const nombre = a.name.toLowerCase();
      const valor = a.value.trim().toLowerCase();
      if (nombre.startsWith('on') || nombre === 'style' || nombre === 'class' || nombre === 'id') el.removeAttribute(a.name);
      else if ((nombre === 'href' || nombre === 'src' || nombre === 'srcset') && valor.startsWith('javascript:')) el.removeAttribute(a.name);
    }
    if (el.tagName === 'A') {
      el.setAttribute('target', '_blank');
      el.setAttribute('rel', 'noopener');
    }
    if (el.tagName === 'IMG') el.setAttribute('loading', 'lazy');
  });
  return doc.body.innerHTML.trim();
}

const numero = (v: unknown): number | null => (typeof v === 'number' && Number.isFinite(v) ? v : null);
const textoONulo = (v: unknown): string | null => (typeof v === 'string' && v.trim() ? textoPlano(v) : null);
const urlONula = (v: unknown): string | null => (typeof v === 'string' && /^https?:\/\//i.test(v.trim()) ? v.trim() : null);

function aCategoria(c: CategoriaApi | null): Categoria {
  if (!c) return { nombre: t('comun.lugar'), slug: '' };
  return { id: c.id, nombre: textoPlano(c.nombre), slug: c.slug, icono: typeof c.icono === 'string' ? c.icono : null };
}

function aResumen(r: ResumenApi) {
  return {
    id: String(r.id),
    nombre: textoPlano(r.nombre),
    categoria: aCategoria(r.categoria),
    lat: numero(r.lat),
    lng: numero(r.lng),
    altitud: numero(r.altitud),
    foto: urlONula(r.foto),
    verificado: r.verificado === true,
  };
}

/** Punto para mapa y RA, o null si no tiene coordenadas (D19: 1 de los 42 de la web). */
export function aPunto(r: ResumenApi): Punto | null {
  const p = aResumen(r);
  return p.lat !== null && p.lng !== null ? { ...p, lat: p.lat, lng: p.lng } : null;
}

const HORA = /^\d{1,2}:\d{2}$/;

function aFranjas(v: unknown): Franja[] | null {
  if (!Array.isArray(v)) return null;
  return v.filter((f): f is [string, string] => Array.isArray(f) && HORA.test(String(f[0])) && HORA.test(String(f[1]))).map(([a, b]) => [a, b]);
}

export function aHorario(h: HorarioApi | null | undefined): Horario | null {
  if (!h || typeof h !== 'object') return null;
  const temporadas: Temporada[] = (h.temporadas ?? []).map((t) => ({
    nombre: textoONulo(t.nombre),
    desde: textoONulo(t.desde),
    hasta: textoONulo(t.hasta),
    dias: Array.from({ length: 7 }, (_, i) => aFranjas(t.dias?.[i])),
    textos: Array.from({ length: 7 }, (_, i) => textoONulo(t.textos?.[i])),
  }));
  const precios = (h.precios ?? []).filter((p) => p.precio).map((p) => ({ concepto: textoPlano(p.concepto), precio: textoPlano(p.precio) }));
  const notas = (h.notas ?? []).map(textoPlano).filter(Boolean);
  const otros = (h.otros ?? []).filter((o) => o.valor).map((o) => ({ etiqueta: textoPlano(o.etiqueta), valor: textoPlano(o.valor) }));
  if (!temporadas.length && !precios.length && !notas.length && !otros.length) return null;
  return { texto: textoPlano(h.texto), temporadas, precios, notas, actualizado: textoONulo(h.actualizado), otros };
}

function aAudio(a: AudioApi | null | undefined, url?: string | null): Audio | null {
  const u = urlONula(a?.url) ?? urlONula(url);
  return u ? { url: u, bytes: numero(a?.bytes), duracion: numero(a?.duracion) } : null;
}

export function aFicha(r: FichaApi): FichaPunto {
  const descripcion = sanearHtml(r.descripcion);
  return {
    ...aResumen(r),
    descripcion,
    texto: textoPlano(descripcion),
    galeria: (r.galeria ?? []).map(urlONula).filter((u): u is string => u !== null),
    direccion: textoONulo(r.direccion),
    horario: textoONulo(r.horario),
    horarios: aHorario(r.horarios),
    precio: textoONulo(r.precio),
    telefono: textoONulo(r.telefono),
    web: urlONula(r.web),
    reserva_url: urlONula(r.reserva_url),
    video_url: urlONula(r.video_url),
    audio_url: urlONula(r.audio?.url) ?? urlONula(r.audio_url),
    audio: aAudio(r.audio, r.audio_url),
    enlace: urlONula(r.enlace),
  };
}

function aSendero(s: SenderoApi): Sendero {
  return {
    id: String(s.id),
    nombre: textoPlano(s.nombre),
    descripcion: textoPlano(s.descripcion),
    foto: urlONula(s.foto),
    lat: numero(s.lat),
    lng: numero(s.lng),
    distancia: numero(s.distancia),
    duracion: numero(s.duracion),
    subida: numero(s.desnivel_subida),
    bajada: numero(s.desnivel_bajada),
    dificultad: textoONulo(s.dificultad),
    tipoRecorrido: textoONulo(s.tipo_recorrido),
    senalizacion: textoONulo(s.senalizacion),
    tieneTrazado: s.tiene_trazado === true,
    enlace: urlONula(s.enlace),
  };
}

export function aDetalleSendero(s: SenderoApi): DetalleSendero {
  const paradas = s.paradas ?? [];
  const bbox = Array.isArray(s.bbox) && s.bbox.length === 4 && s.bbox.every((n) => numero(n) !== null) ? (s.bbox as [number, number, number, number]) : null;
  const perfil = Array.isArray(s.perfil)
    ? s.perfil.filter((p): p is [number, number] => Array.isArray(p) && numero(p[0]) !== null && numero(p[1]) !== null)
    : [];
  return {
    ...aSendero(s),
    altitudMax: numero(s.altitud_max),
    altitudMin: numero(s.altitud_min),
    trazado: aTrazado(s.trazado),
    perfil,
    bbox,
    gpx: urlONula(s.gpx_url),
    waypoints: (s.waypoints ?? [])
      .filter((w) => numero(w.lat) !== null && numero(w.lng) !== null)
      .map((w) => ({ nombre: textoPlano(w.nombre), descripcion: textoPlano(w.descripcion), lat: w.lat as number, lng: w.lng as number })),
    paradas: paradas.map((p) => String(p.id)),
    nombres: Object.fromEntries(paradas.map((p) => [String(p.id), textoPlano(p.nombre)])),
    audio: aAudio(s.audio),
    html: sanearHtml(s.descripcion_html),
  };
}

/** Lista de [lng, lat] válida, o null. */
export function aTrazado(v: unknown): [number, number][] | null {
  if (!Array.isArray(v)) return null;
  const c = v.filter((x): x is [number, number] => Array.isArray(x) && numero(x[0]) !== null && numero(x[1]) !== null);
  return c.length >= 2 ? c.map(([lng, lat]) => [lng, lat]) : null;
}

function aRuta(r: RutaApi): Ruta {
  const paradas = r.paradas ?? [];
  return {
    id: String(r.id),
    nombre: textoPlano(r.nombre),
    descripcion: textoPlano(r.descripcion),
    color: r.color || null,
    icono: r.icono || null,
    paradas: paradas.map((p) => String(p.id)),
    nombres: Object.fromEntries(paradas.map((p) => [String(p.id), textoPlano(p.nombre)])),
    trazado: aTrazado(r.trazado),
    distancia: numero(r.distancia),
    duracion: numero(r.duracion),
  };
}

// ---------- Llamadas ----------

const MARCADORES: Marcador[] = ['punto', 'icono', 'mira'];

/** Puntos, categorías, rutas (con sus paradas), senderos y ajustes de la app de una vez. */
export async function cargarDatos(): Promise<Datos> {
  const [puntos, categorias, rutas, senderos, ajustes] = await Promise.all([
    pedir<ResumenApi[]>('/puntos'),
    pedir<CategoriaApi[]>('/categorias'),
    pedir<RutaApi[]>('/rutas'),
    // /senderos llega con el plugin 0.6.0: con uno anterior (404), sin senderos
    pedir<SenderoApi[]>('/senderos').catch((e) => {
      if (e instanceof ErrorApi && e.estado === 404) return [] as SenderoApi[];
      throw e;
    }),
    // /ajustes llega con el plugin 0.6.1: con uno anterior o si falla, sin ajustes (marcador por defecto)
    pedir<{ marcador?: unknown }>('/ajustes').catch(() => null),
  ]);
  // /rutas solo da el número de paradas: el detalle de cada una trae las paradas en orden
  const detalles = await Promise.all(rutas.map((r) => pedir<RutaApi>(`/rutas/${r.id}`)));
  return {
    puntos: puntos.map(aPunto).filter((p): p is Punto => p !== null),
    categorias: categorias.map((c) => aCategoria(c)),
    rutas: detalles.map(aRuta),
    senderos: senderos.map(aSendero),
    marcador: MARCADORES.find((m) => m === ajustes?.marcador) ?? null,
  };
}

export async function cargarSendero(id: string): Promise<DetalleSendero> {
  return aDetalleSendero(await pedir<SenderoApi>(`/senderos/${encodeURIComponent(id)}`));
}

/** Lista de recursos de una ruta o un sendero para la mochila (D12). */
export async function cargarPaquete(tipo: 'ruta' | 'sendero', id: string): Promise<Paquete> {
  const r = await pedir<{ id: number; nombre: string; version: string; puntos: number[]; bbox: unknown; recursos: { url: string; tipo: string; bytes: number | null }[]; bytes: number }>(
    `/paquete/${tipo}/${encodeURIComponent(id)}`,
  );
  const bbox = Array.isArray(r.bbox) && r.bbox.length === 4 ? (r.bbox as [number, number, number, number]) : null;
  return {
    tipo,
    id: String(r.id),
    nombre: textoPlano(r.nombre),
    version: String(r.version),
    puntos: (r.puntos ?? []).map(String),
    bbox,
    recursos: (r.recursos ?? [])
      .filter((x) => urlONula(x.url))
      .map((x) => ({ url: x.url, tipo: x.tipo === 'audio' ? 'audio' : 'foto', bytes: numero(x.bytes) })),
    bytes: numero(r.bytes) ?? 0,
  };
}

export async function cargarFicha(id: string): Promise<FichaPunto> {
  return aFicha(await pedir<FichaApi>(`/puntos/${encodeURIComponent(id)}`));
}

/** Punto al que pertenece un QR. Lanza ErrorApi 404 si el código no es de Pío. */
export async function cargarQr(codigo: string): Promise<PuntoQr> {
  const r = await pedir<ResumenApi>(`/qr/${encodeURIComponent(codigo)}`);
  return { id: String(r.id), nombre: textoPlano(r.nombre) };
}

// ---------- Viaje del planificador (D27) ----------

interface LugarViajeApi {
  id: number;
  nombre: string;
  tipo: string;
  tipo_nombre: string | null;
  es_punto: boolean;
  lat: number | null;
  lng: number | null;
  foto: string | null;
  verificado?: boolean;
  enlace: string | null;
}

/**
 * Lugares de un viaje del planificador de turismocazorla.info (GET /viaje?ids=…).
 * Devuelve también los IDs que ya no están publicados. 404 si la sincronización está apagada.
 */
export async function cargarLugaresViaje(ids: string[]): Promise<{ lugares: LugarViaje[]; faltan: string[] }> {
  const r = await pedir<{ lugares: LugarViajeApi[]; faltan: number[] }>('/viaje', { ids: ids.join(',') });
  return {
    lugares: (r.lugares ?? []).map((l) => ({
      id: String(l.id),
      nombre: textoPlano(l.nombre),
      tipo: l.tipo,
      tipoNombre: textoONulo(l.tipo_nombre),
      esPunto: l.es_punto === true,
      lat: numero(l.lat),
      lng: numero(l.lng),
      foto: urlONula(l.foto),
      verificado: l.verificado === true,
      enlace: urlONula(l.enlace),
    })),
    faltan: (r.faltan ?? []).map(String),
  };
}
