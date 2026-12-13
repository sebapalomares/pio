import type { Coordenadas } from './geo';

/**
 * Tipos con los que trabaja la app. Salen de la API del plugin (/wp-json/pio/v1,
 * ver 03-modelo-datos-api.md) ya convertidos por `lib/api.ts`: ids como texto,
 * entidades HTML resueltas y descripciones saneadas.
 */

export interface Categoria {
  id?: number;
  nombre: string;
  slug: string;
  /** Icono elegido en WordPress («Icono en Pío», plugin 0.6.1); sin él, el de su slug (ver iconoCategoria). */
  icono?: string | null;
}

/** Punto para el mapa, la lista y la RA. Siempre tiene coordenadas (D19: los que no, no entran). */
export interface Punto extends Coordenadas {
  id: string;
  nombre: string;
  categoria: Categoria;
  altitud: number | null;
  /** Foto principal (tamaño medio) o null. */
  foto: string | null;
  /** true si la ubicación está confirmada en «Verificar en el mapa» del plugin (D18). */
  verificado: boolean;
}

/** Franja de apertura: ["10:00", "14:00"]. */
export type Franja = [string, string];

/** Una temporada del horario (D21). `dias[0]` es el lunes; null = sin dato; [] = cerrado. */
export interface Temporada {
  nombre: string | null;
  desde: string | null;
  hasta: string | null;
  dias: (Franja[] | null)[];
  /** Texto original de cada día, por si no se entiende la hora. */
  textos: (string | null)[];
}

/** Horario del grupo «Horarios PDI» de turismocazorla.info (D21). */
export interface Horario {
  texto: string;
  temporadas: Temporada[];
  precios: { concepto: string; precio: string }[];
  notas: string[];
  actualizado: string | null;
  otros: { etiqueta: string; valor: string }[];
}

/** Audioguía de un punto o sendero (D12). */
export interface Audio {
  url: string;
  bytes: number | null;
  /** Segundos. */
  duracion: number | null;
}

/** Ficha completa (/puntos/{id}). Puede no tener coordenadas. */
export interface FichaPunto extends Omit<Punto, 'lat' | 'lng'> {
  lat: number | null;
  lng: number | null;
  /** HTML saneado, listo para pintar. */
  descripcion: string;
  /** La descripción en texto plano, para leerla en voz alta. */
  texto: string;
  galeria: string[];
  direccion: string | null;
  horario: string | null;
  /** Horario por días y temporadas, si la web lo tiene en «Horarios PDI». */
  horarios: Horario | null;
  precio: string | null;
  telefono: string | null;
  web: string | null;
  reserva_url: string | null;
  video_url: string | null;
  audio_url: string | null;
  audio: Audio | null;
  /** Ficha del punto en la web. */
  enlace: string | null;
}

export interface Ruta {
  id: string;
  nombre: string;
  descripcion: string;
  color: string | null;
  icono: string | null;
  /** Ids de los puntos, en orden. */
  paradas: string[];
  /** Nombre de cada parada, para las que no salen en el mapa (sin coordenadas). */
  nombres: Record<string, string>;
  /** Recorrido a pie entre paradas, [lng, lat], calculado en WordPress (D25). Null si aún no lo hay. */
  trazado: [number, number][] | null;
  /** Metros y segundos andando de toda la ruta, si hay trazado. */
  distancia: number | null;
  duracion: number | null;
}

/** Sendero del tipo `senderos` de la web (D10, D20), para listas. */
export interface Sendero {
  id: string;
  nombre: string;
  descripcion: string;
  foto: string | null;
  /** Punto de inicio. */
  lat: number | null;
  lng: number | null;
  /** Metros, segundos y metros de desnivel. */
  distancia: number | null;
  duracion: number | null;
  subida: number | null;
  bajada: number | null;
  dificultad: string | null;
  tipoRecorrido: string | null;
  senalizacion: string | null;
  tieneTrazado: boolean;
  enlace: string | null;
}

/** Detalle de un sendero (/senderos/{id}). */
export interface DetalleSendero extends Sendero {
  altitudMax: number | null;
  altitudMin: number | null;
  /** [lng, lat] del GPX, simplificado. */
  trazado: [number, number][] | null;
  /** [metros desde el inicio, altitud]. */
  perfil: [number, number][];
  bbox: [number, number, number, number] | null;
  gpx: string | null;
  waypoints: { nombre: string; descripcion: string; lat: number; lng: number }[];
  /** Ids de los puntos de Pío que son paradas del sendero. */
  paradas: string[];
  nombres: Record<string, string>;
  audio: Audio | null;
  /** HTML saneado. */
  html: string;
}

export interface Datos {
  puntos: Punto[];
  categorias: Categoria[];
  rutas: Ruta[];
  /** Vacío si el plugin aún no tiene /senderos (antes de la 0.6.0). */
  senderos: Sendero[];
  /**
   * Marcador de la cámara, elegido solo en WordPress (Ajustes → Pío, GET /ajustes, plugin 0.6.1).
   * null o ausente (plugin anterior o datos guardados antes): el punto.
   */
  marcador?: Marcador | null;
}

/** Cómo se marca cada lugar en la cámara RA: punto con línea, icono de su categoría o recuadro de esquinas. */
export type Marcador = 'punto' | 'icono' | 'mira';

/** Lo que devuelve /qr/{codigo}, reducido a lo que usa la app. */
export interface PuntoQr {
  id: string;
  nombre: string;
}

/** Un lugar de un viaje del planificador (D27): un punto de Pío u otro contenido de la web. */
export interface LugarViaje {
  id: string;
  nombre: string;
  /** Tipo de contenido de WordPress (puntos-de-interes, alojamientos…). */
  tipo: string;
  tipoNombre: string | null;
  /** true: tiene ficha en Pío y se puede sellar; false: se abre en la web. */
  esPunto: boolean;
  lat: number | null;
  lng: number | null;
  foto: string | null;
  verificado: boolean;
  enlace: string | null;
}

/** Viaje armado en el planificador de turismocazorla.info y abierto en Pío (D27). */
export interface Viaje {
  titulo: string | null;
  /** IDs de WordPress por día, en orden. */
  dias: string[][];
  lugares: Record<string, LugarViaje>;
  /** IDs que ya no están publicados en la web. */
  faltan: string[];
  /** Cuándo se abrió y cuándo se resolvieron los lugares por última vez (ISO). */
  abierto: string;
  actualizado: string | null;
}

export const tieneCoordenadas = <T extends { lat: number | null; lng: number | null }>(p: T): p is T & Coordenadas =>
  typeof p.lat === 'number' && typeof p.lng === 'number';
