import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { t, type Clave } from '../../i18n';
import { espacioMovil, formatearBytes, hayNovedades, useMochila, type ElementoMochila } from '../../lib/mochila';
import { BarraNavegacion } from '../../components/Comunes';
import { Icono, type NombreIcono } from '../../components/Icono';

const ICONO: Record<ElementoMochila['tipo'], NombreIcono> = { ruta: 'pasaporte', sendero: 'montana', punto: 'ubicacion' };
const enlace = (e: ElementoMochila) => (e.tipo === 'ruta' ? `/ruta/${e.id}` : e.tipo === 'sendero' ? `/sendero/${e.id}` : `/lugar/${e.id}`);
const fecha = (iso: string) => new Date(iso).toLocaleDateString('es-ES', { day: 'numeric', month: 'short' });

/** Pestaña Mochila (D12): lo guardado para usar sin cobertura, su tamaño, novedades y borrado. */
export default function Mochila() {
  const m = useMochila();
  const [espacio, setEspacio] = useState<Awaited<ReturnType<typeof espacioMovil>>>(null);
  const [novedades, setNovedades] = useState<Record<string, boolean | null>>({});
  const claves = m.elementos.map((e) => `${e.clave}:${e.version}`).join('|');

  useEffect(() => {
    void espacioMovil().then(setEspacio);
  }, [claves]);

  // ¿Ha cambiado algo en la web desde que se guardó? Solo con conexión
  useEffect(() => {
    if (!navigator.onLine) return;
    let vivo = true;
    for (const e of m.elementos) {
      void hayNovedades(e).then((n) => vivo && setNovedades((x) => ({ ...x, [e.clave]: n })));
    }
    return () => {
      vivo = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [claves]);

  return (
    <main className="pantalla pantalla-clara">
      <div className="contenido-desplazable">
        <h1 className="titulo-1">{t('mochila.titulo')}</h1>
        <p className="texto-suave">{t('mochila.texto')}</p>

        {m.elementos.length === 0 && (
          <div className="caja-vacia">
            <Icono nombre="mochila" tamano={40} />
            <p>{t('mochila.vacia')}</p>
            <Link to="/pasaporte" className="boton-secundario">
              {t('nav.pasaporte')}
            </Link>
          </div>
        )}

        <div className="pila-8">
          {m.elementos.map((e) => {
            const prog = m.progreso(e.tipo, e.id);
            const nov = novedades[e.clave];
            return (
              <article key={e.clave} className="tarjeta-mochila">
                <Link to={enlace(e)} className="tarjeta-ruta">
                  <span className="tarjeta-ruta-icono">
                    <Icono nombre={ICONO[e.tipo]} />
                  </span>
                  <span className="tarjeta-ruta-texto">
                    <span className="nota">{t(`mochila.tipo.${e.tipo}` as Clave)}</span>
                    <strong>{e.nombre}</strong>
                    <span className="nota">
                      {[
                        t('mochila.detalle', { tamano: formatearBytes(e.bytes), fecha: fecha(e.fecha) }),
                        e.teselas ? t('mochila.teselas', { n: e.teselas }) : null,
                      ]
                        .filter(Boolean)
                        .join(' · ')}
                    </span>
                    {e.fallos > 0 && <span className="nota texto-aviso">{t('mochila.fallos', { n: e.fallos })}</span>}
                    {nov === true && <span className="chip chip-aprox">{t('mochila.novedades')}</span>}
                    {nov === false && <span className="nota texto-verde">{t('mochila.alDia')}</span>}
                  </span>
                </Link>
                <div className="fila-botones">
                  <button type="button" className="boton-secundario" disabled={Boolean(prog)} onClick={() => void m.guardar(e.tipo, e.id, e.nombre)}>
                    {prog ? t('mochila.guardando', { hechos: prog.hechos, total: prog.total }) : t('mochila.actualizar')}
                  </button>
                  <button type="button" className="boton-texto" disabled={Boolean(prog)} onClick={() => void m.borrar(e.clave)}>
                    {t('mochila.borrar')}
                  </button>
                </div>
              </article>
            );
          })}
        </div>

        {espacio && (
          <p className="nota">
            {t('mochila.espacio', { usado: formatearBytes(espacio.usado), total: formatearBytes(espacio.total) })}{' '}
            {espacio.persistente ? t('mochila.persistente') : t('mochila.noPersistente')}
          </p>
        )}
      </div>
      <BarraNavegacion />
    </main>
  );
}
