import type { Horario, Temporada } from './tipos';

/**
 * «Abierto ahora» a partir del horario de «Horarios PDI» (D21).
 * Las temporadas se comparan por día y mes (se repiten cada año): admite «2026-06-01», «01/06» o «1 de junio».
 */

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

/** Mes y día (mes*100 + día), o null si no se entiende. */
export function mesDia(texto: string | null): number | null {
  if (!texto) return null;
  const t = texto.toLowerCase();
  let m = /(\d{4})-(\d{1,2})-(\d{1,2})/.exec(t);
  if (m) return Number(m[2]) * 100 + Number(m[3]);
  m = /(\d{1,2})[/.-](\d{1,2})/.exec(t);
  if (m) return Number(m[2]) * 100 + Number(m[1]);
  const mes = MESES.findIndex((x) => t.includes(x));
  if (mes >= 0) {
    const d = /(\d{1,2})/.exec(t);
    return (mes + 1) * 100 + (d ? Number(d[1]) : 1);
  }
  return null;
}

/** Temporada que toca hoy: la que incluye la fecha; si no, la que no tiene fechas; si no, la primera. */
export function temporadaDeHoy(temporadas: Temporada[], hoy = new Date()): Temporada | null {
  const md = (hoy.getMonth() + 1) * 100 + hoy.getDate();
  for (const t of temporadas) {
    const a = mesDia(t.desde);
    const b = mesDia(t.hasta);
    if (a === null || b === null) continue;
    if (a <= b ? md >= a && md <= b : md >= a || md <= b) return t;
  }
  return temporadas.find((t) => !t.desde && !t.hasta) ?? temporadas[0] ?? null;
}

const minutos = (h: string) => {
  const [a, b] = h.split(':').map(Number);
  return a * 60 + b;
};

/** Día de la semana con el lunes como 0. */
export const diaSemana = (d: Date) => (d.getDay() + 6) % 7;

export type EstadoApertura =
  | { tipo: 'abierto'; cierra: string }
  | { tipo: 'cerrado'; abre: string; dia: number | null }
  | { tipo: 'cerrado-hoy' }
  | null;

/** ¿Está abierto ahora? null si el horario no lo dice (días sin hora entendible). */
export function estadoAhora(h: Horario | null, ahora = new Date()): EstadoApertura {
  const t = h ? temporadaDeHoy(h.temporadas, ahora) : null;
  if (!t) return null;
  const hoy = diaSemana(ahora);
  const franjas = t.dias[hoy];
  if (franjas === null || franjas === undefined) return null;
  const m = ahora.getHours() * 60 + ahora.getMinutes();
  for (const [a, c] of franjas) {
    const fin = minutos(c) <= minutos(a) ? minutos(c) + 24 * 60 : minutos(c);
    if (m >= minutos(a) && m < fin) return { tipo: 'abierto', cierra: c === '24:00' ? '00:00' : c };
  }
  const luego = franjas.find(([a]) => minutos(a) > m);
  if (luego) return { tipo: 'cerrado', abre: luego[0], dia: null };
  // Próximo día que abre (en la misma temporada)
  for (let i = 1; i <= 7; i++) {
    const d = (hoy + i) % 7;
    const f = t.dias[d];
    if (f === null || f === undefined) return franjas.length ? { tipo: 'cerrado', abre: '', dia: null } : { tipo: 'cerrado-hoy' };
    if (f.length) return { tipo: 'cerrado', abre: f[0][0], dia: i === 1 ? null : d };
  }
  return { tipo: 'cerrado-hoy' };
}
