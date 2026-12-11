import { useNavigate } from 'react-router-dom';
import { t } from '../i18n';
import { useMochila, type TipoMochila } from '../lib/mochila';
import { Icono } from './Icono';

/**
 * Guardar en la mochila (D12). Si ya está guardado, lleva a la mochila (para actualizar o quitar).
 * `cuadrado`: el botón pequeño de la barra de la ruta; `fila`: la fila de la ficha.
 */
export function BotonMochila({ tipo, id, nombre, forma = 'fila' }: { tipo: TipoMochila; id: string; nombre: string; forma?: 'fila' | 'cuadrado' }) {
  const m = useMochila();
  const navegar = useNavigate();
  const guardado = m.elemento(tipo, id);
  const progreso = m.progreso(tipo, id);
  const error = m.error(tipo, id);
  const pulsar = () => {
    if (progreso) return;
    if (guardado) navegar('/mochila');
    else void m.guardar(tipo, id, nombre);
  };
  const titulo = progreso
    ? t('mochila.guardando', { hechos: progreso.hechos, total: progreso.total })
    : guardado
      ? t('mochila.guardada')
      : tipo === 'punto'
        ? t('ficha.mochila')
        : t('mochila.guardarRuta');
  const nota = error ? (error === 'sin-cache' ? t('mochila.errorCache') : t('mochila.error')) : guardado ? t('mochila.guardadaNota') : t('ficha.mochilaNota');

  if (forma === 'cuadrado') {
    return (
      <button type="button" className="boton-cuadrado" aria-label={titulo} aria-pressed={Boolean(guardado)} aria-busy={Boolean(progreso)} onClick={pulsar}>
        {progreso ? <span className="pequeno">{Math.round((progreso.hechos / Math.max(1, progreso.total)) * 100)}%</span> : <Icono nombre={guardado ? 'check' : 'mochila'} tamano={22} />}
      </button>
    );
  }
  return (
    <button type="button" className="fila-dato enlace" onClick={pulsar} aria-busy={Boolean(progreso)}>
      <Icono nombre={guardado ? 'check' : 'mochila'} tamano={20} />
      <span>
        <strong className="texto-azul">{titulo}</strong>
        <span className={error ? 'nota texto-aviso' : 'nota'}>{nota}</span>
      </span>
    </button>
  );
}
