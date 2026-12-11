import { Link, useParams } from 'react-router-dom';
import { t } from '../../i18n';
import { useSensores } from '../../lib/contexto';
import { buscarPunto, buscarSendero, useDatos, useSendero } from '../../lib/datos';
import { distancia, formatearDistancia } from '../../lib/geo';
import { formatearDuracion } from '../../lib/trazado';
import type { DetalleSendero, Sendero as TSendero } from '../../lib/tipos';
import { Icono } from '../../components/Icono';
import { BotonMochila } from '../../components/BotonMochila';

const VERDE = '#1F5C4A';

/** Perfil de altitud del GPX: área verde con la altitud máxima y mínima. */
function Perfil({ perfil }: { perfil: [number, number][] }) {
  if (perfil.length < 2) return null;
  const maxD = perfil[perfil.length - 1][0] || 1;
  const eles = perfil.map((p) => p[1]);
  const [min, max] = [Math.min(...eles), Math.max(...eles)];
  const x = (d: number) => 8 + (d / maxD) * 342;
  const y = (e: number) => 96 - ((e - min) / (max - min || 1)) * 80;
  const linea = perfil.map(([d, e]) => `${x(d).toFixed(1)},${y(e).toFixed(1)}`).join(' ');
  return (
    <figure className="perfil-sendero">
      <svg viewBox="0 0 358 110" role="img" aria-label={`${t('sendero.perfil')}: ${max} m – ${min} m`}>
        <polygon points={`8,104 ${linea} 350,104`} fill="#DCE7D4" />
        <polyline points={linea} fill="none" stroke={VERDE} strokeWidth="2.5" strokeLinejoin="round" />
        <text x="10" y="12" fontSize="11" fill="#4A5861">{max} m</text>
        <text x="10" y="102" fontSize="11" fill="#4A5861">{min} m</text>
        <text x="348" y="102" fontSize="11" fill="#4A5861" textAnchor="end">{formatearDistancia(maxD)}</text>
      </svg>
      <figcaption className="nota">{t('sendero.perfil')}</figcaption>
    </figure>
  );
}

/** Mini mapa esquemático del trazado con el inicio, las paradas y los waypoints. */
function MiniMapa({ s, paradas }: { s: DetalleSendero; paradas: { id: string; lat: number; lng: number }[] }) {
  const tr = s.trazado ?? [];
  if (tr.length < 2) return null;
  const lats = [...tr.map((c) => c[1]), ...paradas.map((p) => p.lat)];
  const lngs = [...tr.map((c) => c[0]), ...paradas.map((p) => p.lng)];
  const [minLat, maxLat, minLng, maxLng] = [Math.min(...lats), Math.max(...lats), Math.min(...lngs), Math.max(...lngs)];
  // Misma escala en los dos ejes (aprox. a esta latitud)
  const kx = Math.cos((((minLat + maxLat) / 2) * Math.PI) / 180);
  const ancho = (maxLng - minLng) * kx || 1e-6;
  const alto = maxLat - minLat || 1e-6;
  const escala = Math.min(326 / ancho, 160 / alto);
  const ox = 16 + (326 - ancho * escala) / 2;
  const oy = 12 + (160 - alto * escala) / 2;
  const xy = (lng: number, lat: number) => ({ x: ox + (lng - minLng) * kx * escala, y: oy + (maxLat - lat) * escala });
  const ini = xy(tr[0][0], tr[0][1]);
  return (
    <svg className="mini-mapa" viewBox="0 0 358 184" role="img" aria-label={s.nombre}>
      <polyline
        points={tr.map(([lng, lat]) => `${xy(lng, lat).x.toFixed(1)},${xy(lng, lat).y.toFixed(1)}`).join(' ')}
        fill="none"
        stroke={VERDE}
        strokeWidth="3"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
      {s.waypoints.map((w, i) => {
        const p = xy(w.lng, w.lat);
        return <circle key={`w${i}`} cx={p.x} cy={p.y} r="4" fill="#FFFFFF" stroke={VERDE} strokeWidth="2" />;
      })}
      {paradas.map((pt, i) => {
        const p = xy(pt.lng, pt.lat);
        return (
          <g key={pt.id}>
            <circle cx={p.x} cy={p.y} r="9" fill="#FFFFFF" stroke="#1B6E8A" strokeWidth="2" />
            <text x={p.x} y={p.y + 4} textAnchor="middle" fontSize="11" fontWeight="700" fill="#22313A">
              {i + 1}
            </text>
          </g>
        );
      })}
      <circle cx={ini.x} cy={ini.y} r="7" fill="#F2B705" stroke="#FFFFFF" strokeWidth="2" />
    </svg>
  );
}

const desnivel = (s: TSendero) =>
  [s.subida !== null ? t('sendero.subida', { m: s.subida }) : null, s.bajada !== null ? t('sendero.bajada', { m: s.bajada }) : null].filter(Boolean).join(' / ');

/** Datos de un sendero en una línea, para listas y tarjetas. */
export function resumenSendero(s: TSendero): string {
  return [s.distancia ? formatearDistancia(s.distancia) : null, s.duracion ? formatearDuracion(s.duracion) : null, s.subida ? t('sendero.subida', { m: s.subida }) : null, s.dificultad]
    .filter(Boolean)
    .join(' · ');
}

/** Pantalla de un sendero (D10, D20): datos, perfil, trazado, paradas y mochila. */
export default function Sendero() {
  const { id = '' } = useParams();
  const s = useSensores();
  const { datos, cargando } = useDatos();
  const { sendero: detalle, estado } = useSendero(id);
  const sd: TSendero | DetalleSendero | undefined = detalle ?? buscarSendero(datos, id);

  if (!sd) {
    return (
      <main className="pantalla pantalla-texto">
        <Link to="/pasaporte" className="enlace-volver">
          <Icono nombre="atras" />
          {t('sendero.volver')}
        </Link>
        <p>{estado === 'cargando' || (!datos && cargando) ? t('comun.cargando') : estado === 'sin-conexion' ? t('sendero.sinConexion') : t('sendero.noEncontrado')}</p>
      </main>
    );
  }

  const paradas = (detalle?.paradas ?? []).map((pid) => buscarPunto(s.puntos, pid) ?? { id: pid, nombre: detalle?.nombres[pid] ?? pid, lat: null, lng: null });
  const conCoords = paradas.filter((p): p is typeof p & { lat: number; lng: number } => p.lat !== null && p.lng !== null);
  const dInicio = s.posicion && sd.lat !== null && sd.lng !== null ? distancia(s.posicion, { lat: sd.lat, lng: sd.lng }) : null;
  const datosFila: { k: string; v: string }[] = [
    sd.distancia ? { k: t('sendero.distancia'), v: formatearDistancia(sd.distancia) } : null,
    sd.duracion ? { k: t('sendero.duracion'), v: formatearDuracion(sd.duracion) } : null,
    sd.subida !== null || sd.bajada !== null ? { k: t('sendero.desnivel'), v: desnivel(sd) } : null,
    detalle?.altitudMax && detalle.altitudMin ? { k: t('sendero.altitud'), v: t('sendero.altitudValor', { max: detalle.altitudMax, min: detalle.altitudMin }) } : null,
    sd.dificultad ? { k: t('sendero.dificultad'), v: sd.dificultad } : null,
    sd.tipoRecorrido ? { k: t('sendero.recorrido'), v: sd.tipoRecorrido } : null,
    sd.senalizacion ? { k: t('sendero.senalizacion'), v: sd.senalizacion } : null,
  ].filter((x): x is { k: string; v: string } => x !== null);

  return (
    <main className="pantalla pantalla-clara">
      <div className="contenido-desplazable con-barra-accion">
        <Link to="/pasaporte" className="enlace-volver">
          <Icono nombre="atras" />
          {t('sendero.volver')}
        </Link>
        {sd.foto && <img className="foto-sendero" src={sd.foto} alt="" />}
        <div>
          <span className="etiqueta-verde">{[t('mochila.tipo.sendero'), dInicio !== null ? t('comun.aDistancia', { distancia: formatearDistancia(dInicio) }) : null].filter(Boolean).join(' · ')}</span>
          <h1 className="titulo-1">{sd.nombre}</h1>
        </div>

        {datosFila.length > 0 && (
          <dl className="datos-sendero">
            {datosFila.map((d) => (
              <div key={d.k}>
                <dt>{d.k}</dt>
                <dd>{d.v}</dd>
              </div>
            ))}
          </dl>
        )}

        {detalle && <MiniMapa s={detalle} paradas={conCoords} />}
        {detalle && !detalle.trazado && <p className="nota">{t('sendero.sinTrazado')}</p>}
        {detalle && <Perfil perfil={detalle.perfil} />}

        {detalle?.audio && (
          <div className="caja-audio">
            <span className="etiqueta-suave">{t('audio.titulo')}</span>
            <audio controls preload="none" src={detalle.audio.url} />
          </div>
        )}

        {detalle?.html ? <div className="cuerpo ficha-texto" dangerouslySetInnerHTML={{ __html: detalle.html }} /> : sd.descripcion && <p className="cuerpo">{sd.descripcion}</p>}

        {paradas.length > 0 && (
          <>
            <h2 className="etiqueta-suave">{t('sendero.paradas')}</h2>
            <ol className="lista-paradas">
              {paradas.map((p, i) => (
                <li key={p.id}>
                  <Link to={`/lugar/${p.id}`} className="fila-parada">
                    <span className="num-parada">{i + 1}</span>
                    <span className="fila-lista-texto">
                      <strong>{p.nombre}</strong>
                    </span>
                  </Link>
                </li>
              ))}
            </ol>
          </>
        )}

        {detalle && detalle.waypoints.length > 0 && (
          <>
            <h2 className="etiqueta-suave">{t('sendero.puntosGpx')}</h2>
            <ul className="lista-waypoints">
              {detalle.waypoints.map((w, i) => (
                <li key={i}>
                  <strong>{w.nombre || `${i + 1}`}</strong>
                  {w.descripcion && <span className="nota">{w.descripcion}</span>}
                </li>
              ))}
            </ul>
          </>
        )}

        <div className="caja-datos">
          <BotonMochila tipo="sendero" id={sd.id} nombre={sd.nombre} />
          {sd.lat !== null && sd.lng !== null && (
            <a href={`https://www.google.com/maps/dir/?api=1&destination=${sd.lat},${sd.lng}`} className="fila-dato enlace" target="_blank" rel="noopener">
              <Icono nombre="ubicacion" tamano={20} />
              <strong className="texto-azul">{t('sendero.llegar')}</strong>
            </a>
          )}
          {detalle?.gpx && (
            <a href={detalle.gpx} className="fila-dato enlace" download>
              <Icono nombre="enlace" tamano={20} />
              <strong className="texto-azul">{t('sendero.gpx')}</strong>
            </a>
          )}
          {sd.enlace && (
            <a href={sd.enlace} className="fila-dato enlace" target="_blank" rel="noopener">
              <Icono nombre="info" tamano={20} />
              <strong className="texto-azul">{t('sendero.enLaWeb')}</strong>
            </a>
          )}
        </div>
      </div>

      <div className="barra-accion">
        <BotonMochila tipo="sendero" id={sd.id} nombre={sd.nombre} forma="cuadrado" />
        <Link to={`/mapa?ruta=sendero-${encodeURIComponent(sd.id)}`} className="boton-principal ancho">
          <Icono nombre="mapa" tamano={18} />
          {t('ruta.verEnMapa')}
        </Link>
      </div>
    </main>
  );
}
