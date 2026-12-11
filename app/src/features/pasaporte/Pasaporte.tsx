import { Link } from 'react-router-dom';
import { t } from '../../i18n';
import { useAlmacen } from '../../lib/almacen';
import { useDatos } from '../../lib/datos';
import { BarraNavegacion } from '../../components/Comunes';
import { Icono, iconoRuta } from '../../components/Icono';
import { useViaje } from '../../lib/viaje';
import { useState } from 'react';
import { useSensores } from '../../lib/contexto';
import { CENTRO_CAZORLA, distancia } from '../../lib/geo';
import { resumenSendero } from '../senderos/Sendero';

/** Progreso de una ruta según los sellos guardados en el móvil. */
export function progresoRuta(paradas: string[], sellos: Record<string, string>) {
  const hechos = paradas.filter((id) => sellos[id]).length;
  const siguiente = paradas.find((id) => !sellos[id]) ?? null;
  return { hechos, total: paradas.length, siguiente, completa: hechos === paradas.length };
}

/** Pantalla 6 · Pasaporte con las rutas. */
export default function Pasaporte() {
  const { sellos, borrarSellos } = useAlmacen();
  const { datos, cargando } = useDatos();
  const { viaje } = useViaje();
  const s = useSensores();
  const [todosSenderos, setTodosSenderos] = useState(false);
  // Senderos (D10): los más cercanos primero (a ti o, si no hay posición, a Cazorla)
  const desde = s.posicion ?? CENTRO_CAZORLA;
  const senderos = [...(datos?.senderos ?? [])].sort(
    (a, b) =>
      (a.lat !== null && a.lng !== null ? distancia(desde, { lat: a.lat, lng: a.lng }) : Infinity) -
      (b.lat !== null && b.lng !== null ? distancia(desde, { lat: b.lat, lng: b.lng }) : Infinity),
  );
  const rutas = datos?.rutas ?? [];
  const progresos = rutas.map((r) => ({ r, ...progresoRuta(r.paradas, sellos) }));
  const total = Object.keys(sellos).length;
  const enMarcha = progresos.filter((p) => p.hechos > 0 && !p.completa).length;
  const completas = progresos.filter((p) => p.completa).length;

  return (
    <main className="pantalla pantalla-clara">
      <div className="contenido-desplazable">
        <h1 className="titulo-1">{t('pasaporte.titulo')}</h1>
        <div className="rejilla-3">
          <div className="dato-tarjeta"><strong>{total}</strong><span>{t('pasaporte.sellos')}</span></div>
          <div className="dato-tarjeta"><strong>{enMarcha}</strong><span>{t('pasaporte.enMarcha')}</span></div>
          <div className="dato-tarjeta"><strong>{completas}</strong><span>{t('pasaporte.completadas')}</span></div>
        </div>


        {/* Viaje del planificador de turismocazorla.info (D27); solo si hay uno guardado */}
        {viaje && (() => {
          const puntos = [...new Set(viaje.dias.flat())].filter((id) => viaje.lugares[id]?.esPunto);
          const { hechos, total: n } = progresoRuta(puntos, sellos);
          return (
            <Link to="/viaje" className="tarjeta-ruta">
              <span className="tarjeta-ruta-icono">
                <Icono nombre="calendario" />
              </span>
              <span className="tarjeta-ruta-texto">
                <span className="fila-entre">
                  <strong>{viaje.titulo || t('viaje.titulo')}</strong>
                  {n > 0 && <span className="texto-suave">{hechos} / {n}</span>}
                </span>
                {n > 0 && (
                  <span className="barra-progreso">
                    <span style={{ width: `${(hechos / n) * 100}%` }} />
                  </span>
                )}
                <span className="nota">
                  {t('viaje.tarjeta', {
                    dias: viaje.dias.length === 1 ? t('viaje.unDia') : t('viaje.dias', { n: viaje.dias.length }),
                    sellos: t('ruta.progreso', { hechos, total: n }),
                  })}
                </span>
              </span>
            </Link>
          );
        })()}

        <h2 className="etiqueta-suave">{t('pasaporte.rutas')}</h2>
        <div className="pila-8">
          {progresos.length === 0 && <p className="texto-suave">{!datos && cargando ? t('comun.cargando') : t('pasaporte.sinRutas')}</p>}
          {progresos.map(({ r, hechos, total: n, siguiente, completa }) => (
            <Link key={r.id} to={`/ruta/${r.id}`} className={completa ? 'tarjeta-ruta completa' : 'tarjeta-ruta'}>
              <span className="tarjeta-ruta-icono">
                <Icono nombre={iconoRuta(r.icono)} />
              </span>
              <span className="tarjeta-ruta-texto">
                <span className="fila-entre">
                  <strong>{r.nombre}</strong>
                  <span className="texto-suave">{hechos} / {n}</span>
                </span>
                <span className="barra-progreso">
                  <span style={{ width: `${n ? (hechos / n) * 100 : 0}%` }} />
                </span>
                <span className="nota">
                  {completa
                    ? t('pasaporte.completada')
                    : hechos === 0
                      ? t('pasaporte.sinEmpezar', { n })
                      : t('pasaporte.siguiente', { nombre: r.nombres[siguiente ?? ''] ?? '' })}
                </span>
              </span>
            </Link>
          ))}
        </div>

        {senderos.length > 0 && (
          <>
            <h2 className="etiqueta-suave">{t('sendero.lista')}</h2>
            <div className="pila-8">
              {(todosSenderos ? senderos : senderos.slice(0, 6)).map((sd) => (
                <Link key={sd.id} to={`/sendero/${sd.id}`} className="tarjeta-ruta">
                  <span className="tarjeta-ruta-icono icono-sendero">
                    <Icono nombre="montana" />
                  </span>
                  <span className="tarjeta-ruta-texto">
                    <strong>{sd.nombre}</strong>
                    <span className="nota">{resumenSendero(sd)}</span>
                  </span>
                </Link>
              ))}
              {senderos.length > 6 && (
                <button type="button" className="boton-texto" onClick={() => setTodosSenderos((v) => !v)}>
                  {todosSenderos ? t('sendero.verMenos') : t('sendero.verTodos', { n: senderos.length })}
                </button>
              )}
            </div>
          </>
        )}

        {total > 0 && (
          <button type="button" className="boton-texto" onClick={borrarSellos}>
            {t('pasaporte.borrar')}
          </button>
        )}
      </div>
      <BarraNavegacion />
    </main>
  );
}
