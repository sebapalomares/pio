import { t, type Clave } from '../i18n';
import { diaSemana, estadoAhora, temporadaDeHoy } from '../lib/horario';
import type { Horario, Temporada } from '../lib/tipos';
import { Icono } from './Icono';

const nombreDia = (i: number) => t(`dia.${i}` as Clave);

function textoDia(tm: Temporada, i: number): string {
  const f = tm.dias[i];
  if (f === null || f === undefined) return tm.textos[i] ?? t('horario.sinDato');
  if (!f.length) return t('horario.cerradoDia');
  return f.map(([a, b]) => `${a}–${b}`).join(' · ');
}

function TablaSemana({ tm, hoy }: { tm: Temporada; hoy: number | null }) {
  return (
    <ul className="horario-dias">
      {tm.dias.map((_, i) => (
        <li key={i} className={i === hoy ? 'hoy' : undefined}>
          <span>{nombreDia(i)}</span>
          <span>{textoDia(tm, i)}</span>
        </li>
      ))}
    </ul>
  );
}

const cabecera = (tm: Temporada) =>
  [tm.nombre, tm.desde || tm.hasta ? t('horario.temporada', { desde: tm.desde ?? '…', hasta: tm.hasta ?? '…' }) : null].filter(Boolean).join(' · ');

/** Horario de la ficha (D21): «Abierto ahora», la semana, precios y notas. */
export function HorarioFicha({ horario }: { horario: Horario }) {
  const ahora = new Date();
  const actual = temporadaDeHoy(horario.temporadas, ahora);
  const estado = estadoAhora(horario, ahora);
  const otras = horario.temporadas.filter((x) => x !== actual);
  let chip: { texto: string; abierto: boolean } | null = null;
  if (estado?.tipo === 'abierto') chip = { texto: t('horario.cierra', { hora: estado.cierra }), abierto: true };
  else if (estado?.tipo === 'cerrado')
    chip = {
      texto: !estado.abre ? t('horario.cerrado') : estado.dia === null ? t('horario.abre', { hora: estado.abre }) : t('horario.abreDia', { dia: nombreDia(estado.dia).toLowerCase(), hora: estado.abre }),
      abierto: false,
    };
  else if (estado?.tipo === 'cerrado-hoy') chip = { texto: t('horario.cerradoHoy'), abierto: false };

  return (
    <section className="caja-horario" aria-label={t('ficha.horario')}>
      <div className="fila-entre">
        <h2 className="titulo-3 fila">
          <Icono nombre="reloj" tamano={20} />
          {t('ficha.horario')}
        </h2>
        {chip && <span className={chip.abierto ? 'chip chip-abierto' : 'chip chip-cerrado'}>{chip.texto}</span>}
      </div>
      {actual && (
        <>
          {cabecera(actual) && <p className="nota">{cabecera(actual)}</p>}
          <TablaSemana tm={actual} hoy={diaSemana(ahora)} />
        </>
      )}
      {!actual && horario.otros.length === 0 && horario.texto && <p>{horario.texto}</p>}
      {horario.otros.map((o, i) => (
        <p key={i} className="pequeno">
          <strong>{o.etiqueta}:</strong> {o.valor}
        </p>
      ))}
      {otras.length > 0 && (
        <details>
          <summary>{t('horario.otrasTemporadas')}</summary>
          {otras.map((tm, i) => (
            <div key={i}>
              <p className="nota">{cabecera(tm)}</p>
              <TablaSemana tm={tm} hoy={null} />
            </div>
          ))}
        </details>
      )}
      {horario.precios.length > 0 && (
        <div className="horario-precios">
          <span className="etiqueta-suave">{t('horario.precios')}</span>
          <ul>
            {horario.precios.map((p, i) => (
              <li key={i}>
                <span>{p.concepto}</span>
                <strong>{p.precio}</strong>
              </li>
            ))}
          </ul>
        </div>
      )}
      {horario.notas.map((n, i) => (
        <p key={i} className="nota">
          {n}
        </p>
      ))}
      <p className="nota">{horario.actualizado ? `${t('horario.actualizado', { fecha: horario.actualizado })}. ` : ''}{t('horario.aviso')}</p>
    </section>
  );
}
