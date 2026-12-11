<?php
/**
 * Horarios de los puntos desde el grupo de campos «Horarios PDI» de Toolset (D21).
 *
 * No se conoce de antemano cómo se llaman los campos del grupo, así que se leen por su nombre:
 * - Campos de un día (lunes…domingo): franjas «10:00–14:00 y 17:00–20:00», «Cerrado», «24 h».
 *   Si un día tiene varios campos (apertura, cierre, mañana, tarde), se juntan en su orden.
 * - Desde / hasta: fechas de la temporada.  Precio, tarifa, entrada: precios.
 * - Nota, observaciones, aviso: notas.  Actualizado: fecha de la última revisión.
 * - Cualquier otro campo: «otros», con su nombre y su valor.
 * - Un campo con un JSON del tipo [{desde, hasta, dias:[[["10:00","14:00"]],…]}] se usa tal cual.
 * - Si el grupo es repetible (una fila por temporada), cada fila es una temporada.
 *
 * Resultado (o null si el punto no tiene horario):
 *   { texto, temporadas: [{ nombre, desde, hasta, dias: [7 × (null | [] | [["10:00","14:00"], …])], textos: [7 × string|null] }],
 *     precios: [{ concepto, precio }], notas: [], actualizado, otros: [{ etiqueta, valor }] }
 *   `dias[0]` es el lunes. null = sin dato; [] = cerrado.
 * Se puede cambiar o completar con el filtro `pio_horario_punto`.
 * Ajustes → Pío → «Campos de Toolset» enseña los campos encontrados y el resultado para un punto.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PIO_DIAS = array( 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo' );

function pio_nombre_dia( int $i ): string {
	$nombres = array( __( 'Lunes', 'pio' ), __( 'Martes', 'pio' ), __( 'Miércoles', 'pio' ), __( 'Jueves', 'pio' ), __( 'Viernes', 'pio' ), __( 'Sábado', 'pio' ), __( 'Domingo', 'pio' ) );
	return $nombres[ $i ] ?? '';
}

/** Nombre del grupo de Toolset con los horarios (filtrable). */
function pio_grupo_horarios(): ?array {
	return pio_toolset_grupo_por_nombre( (string) apply_filters( 'pio_nombre_grupo_horarios', 'Horarios PDI' ) );
}

/** Horario de un punto, o null. */
function pio_horario_punto( int $id ): ?array {
	$h     = null;
	$grupo = pio_grupo_horarios();
	if ( $grupo ) {
		$h = pio_horario_de_grupo( $id, $grupo );
	}
	// En el tipo propio de Pío (sin Toolset) el horario es un texto en la meta `horario`
	if ( ! $h && ! pio_usa_tipo_externo() ) {
		$texto = trim( (string) get_post_meta( $id, 'horario', true ) );
		if ( '' !== $texto ) {
			$h = pio_horario_vacio();
			$t = pio_horario_temporada_de_textos( array( 'texto' => $texto ) );
			if ( $t ) {
				$h['temporadas'][] = $t;
			} else {
				$h['otros'][] = array( 'etiqueta' => __( 'Horario', 'pio' ), 'valor' => $texto );
			}
		}
	}
	if ( $h ) {
		$h['texto'] = pio_horario_resumen( $h );
	}
	return apply_filters( 'pio_horario_punto', $h, $id );
}

function pio_horario_vacio(): array {
	return array( 'texto' => '', 'temporadas' => array(), 'precios' => array(), 'notas' => array(), 'actualizado' => null, 'otros' => array() );
}

/** Lee el grupo (y sus grupos repetibles) para un punto. */
function pio_horario_de_grupo( int $id, array $grupo ): ?array {
	$h       = pio_horario_vacio();
	$normal  = array();
	foreach ( $grupo['campos'] as $campo ) {
		$rfg = pio_toolset_id_rfg( $campo );
		if ( null === $rfg ) {
			$normal[] = $campo;
			continue;
		}
		$sub = pio_toolset_grupo_por_id( $rfg );
		if ( ! $sub ) {
			continue;
		}
		$sub['slug'] = $sub['slug'] ?: get_post_field( 'post_name', $rfg );
		foreach ( pio_toolset_elementos_rfg( $id, $sub ) as $hijo ) {
			pio_horario_leer_bloque( $hijo, $sub['campos'], $h );
		}
	}
	pio_horario_leer_bloque( $id, $normal, $h );

	$vacio = ! $h['temporadas'] && ! $h['precios'] && ! $h['notas'] && ! $h['otros'];
	return $vacio ? null : $h;
}

/**
 * Lee un bloque de campos (el punto o una fila del grupo repetible) y lo añade al horario.
 */
function pio_horario_leer_bloque( int $post_id, array $slugs, array &$h ): void {
	$textos_dia = array();
	$temporada  = array( 'nombre' => null, 'desde' => null, 'hasta' => null );
	foreach ( $slugs as $slug ) {
		if ( null !== pio_toolset_id_rfg( $slug ) ) {
			continue;
		}
		$valor = pio_toolset_valor( $post_id, $slug );
		if ( null === $valor ) {
			continue;
		}
		$texto    = is_array( $valor ) ? implode( ' · ', array_map( 'strval', array_filter( $valor, 'is_scalar' ) ) ) : (string) $valor;
		$texto    = trim( wp_strip_all_tags( $texto ) );
		$etiqueta = pio_toolset_etiqueta( $slug );
		$clave    = pio_normalizar( $slug . ' ' . $etiqueta );
		if ( '' === $texto ) {
			continue;
		}

		// ¿Un JSON con el horario ya estructurado?
		if ( preg_match( '/^\s*[\[{]/', $texto ) ) {
			$json = json_decode( is_array( $valor ) ? (string) reset( $valor ) : (string) $valor, true );
			$json = isset( $json['dias'] ) ? array( $json ) : $json;
			if ( is_array( $json ) && isset( $json[0]['dias'] ) ) {
				foreach ( $json as $t ) {
					$h['temporadas'][] = pio_horario_temporada_normalizada( $t );
				}
				continue;
			}
		}

		$dias_campo = pio_horario_dias_de_clave( $clave );
		if ( $dias_campo ) {
			foreach ( $dias_campo as $dia ) {
				$textos_dia[ $dia ][] = $texto;
			}
		} elseif ( preg_match( '/actualiz/', $clave ) ) {
			$h['actualizado'] = $texto;
		} elseif ( preg_match( '/(^|-)(desde|inicio|comienzo|empieza|apertura-temporada)(-|$)/', $clave ) ) {
			$temporada['desde'] = $texto;
		} elseif ( preg_match( '/(^|-)(hasta|fin|final|termina|cierre-temporada)(-|$)/', $clave ) ) {
			$temporada['hasta'] = $texto;
		} elseif ( preg_match( '/precio|tarifa|entrada|coste|importe/', $clave ) ) {
			$h['precios'][] = array( 'concepto' => $etiqueta, 'precio' => $texto );
		} elseif ( preg_match( '/nota|observ|aviso|comentario|advertencia/', $clave ) ) {
			$h['notas'][] = $texto;
		} elseif ( preg_match( '/temporada|periodo|nombre|titulo/', $clave ) ) {
			$temporada['nombre'] = $texto;
		} else {
			$h['otros'][] = array( 'etiqueta' => $etiqueta, 'valor' => $texto );
		}
	}
	if ( $textos_dia ) {
		$t = pio_horario_temporada_de_textos( $textos_dia );
		if ( $t ) {
			$h['temporadas'][] = array_merge( $t, array_filter( $temporada ) );
		}
	} elseif ( array_filter( $temporada ) && $h['otros'] ) {
		// Una fila de temporada sin días: sus datos quedan en «otros»
		foreach ( array_filter( $temporada ) as $k => $v ) {
			$h['otros'][] = array( 'etiqueta' => ucfirst( $k ), 'valor' => $v );
		}
	}
}

/**
 * Días a los que se refiere un campo por su nombre: [0] lunes … [6] domingo.
 * «Lunes a viernes» / «laborables»: 0–4; «fin de semana»: 5–6; «todos los días» / «diario»: 0–6.
 */
function pio_horario_dias_de_clave( string $clave ): array {
	if ( preg_match( '/lunes-a-viernes|laborable|entre-semana/', $clave ) ) {
		return array( 0, 1, 2, 3, 4 );
	}
	if ( preg_match( '/fin-de-semana|sabado-y-domingo/', $clave ) ) {
		return array( 5, 6 );
	}
	if ( preg_match( '/todos-los-dias|diario|lunes-a-domingo/', $clave ) ) {
		return array( 0, 1, 2, 3, 4, 5, 6 );
	}
	foreach ( PIO_DIAS as $i => $d ) {
		if ( preg_match( '/(^|-)' . $d . '(-|$)/', $clave ) ) {
			return array( $i );
		}
	}
	return array();
}

/**
 * Temporada a partir de los textos de cada día ([0 => ['10:00-14:00'], …]) o de un texto general
 * (['texto' => 'Todos los días, de 10:00 a 14:00']). null si no se entiende nada.
 */
function pio_horario_temporada_de_textos( array $textos ): ?array {
	$dias   = array_fill( 0, 7, null );
	$crudos = array_fill( 0, 7, null );
	if ( isset( $textos['texto'] ) ) {
		// Texto general: solo se entiende «todos los días» / «a diario» con sus franjas
		$texto = (string) $textos['texto'];
		if ( ! preg_match( '/todos los d[ií]as|a diario|diariamente|lunes a domingo/i', $texto ) ) {
			return null;
		}
		$franjas = pio_horario_franjas( $texto );
		if ( null === $franjas ) {
			return null;
		}
		return array( 'nombre' => null, 'desde' => null, 'hasta' => null, 'dias' => array_fill( 0, 7, $franjas ), 'textos' => array_fill( 0, 7, $texto ) );
	}
	foreach ( $textos as $i => $lista ) {
		$texto        = implode( ' ', (array) $lista );
		$crudos[ $i ] = $texto;
		$dias[ $i ]   = pio_horario_franjas( $texto );
	}
	return array( 'nombre' => null, 'desde' => null, 'hasta' => null, 'dias' => $dias, 'textos' => $crudos );
}

/**
 * Franjas de un texto: [["10:00","14:00"],["17:00","20:00"]]; [] si está cerrado; null si no se entiende.
 */
function pio_horario_franjas( string $texto ): ?array {
	$t = mb_strtolower( $texto );
	if ( preg_match( '/24\s*h|24 horas|todo el d[ií]a|siempre abierto/u', $t ) ) {
		return array( array( '00:00', '24:00' ) );
	}
	preg_match_all( '/\b([01]?\d|2[0-4])\s*[:.h]\s*([0-5]\d)\b/u', $t, $m, PREG_SET_ORDER );
	$horas = array_map( fn( $x ) => sprintf( '%02d:%s', (int) $x[1], $x[2] ), $m );
	if ( count( $horas ) >= 2 ) {
		$franjas = array();
		for ( $i = 0; $i + 1 < count( $horas ); $i += 2 ) {
			$franjas[] = array( $horas[ $i ], $horas[ $i + 1 ] );
		}
		return $franjas;
	}
	if ( preg_match( '/cerrad|no abre|sin apertura/u', $t ) ) {
		return array();
	}
	return null;
}

/** Temporada que llega ya en JSON: se limpia para que tenga siempre la misma forma. */
function pio_horario_temporada_normalizada( array $t ): array {
	$dias = array();
	for ( $i = 0; $i < 7; $i++ ) {
		$d = $t['dias'][ $i ] ?? null;
		if ( ! is_array( $d ) ) {
			$dias[] = null;
			continue;
		}
		$franjas = array();
		foreach ( $d as $f ) {
			if ( is_array( $f ) && isset( $f[0], $f[1] ) && preg_match( '/^\d{1,2}:\d{2}$/', (string) $f[0] ) && preg_match( '/^\d{1,2}:\d{2}$/', (string) $f[1] ) ) {
				$franjas[] = array( (string) $f[0], (string) $f[1] );
			}
		}
		$dias[] = $franjas;
	}
	return array(
		'nombre' => isset( $t['nombre'] ) && '' !== $t['nombre'] ? (string) $t['nombre'] : null,
		'desde'  => isset( $t['desde'] ) && '' !== $t['desde'] ? (string) $t['desde'] : null,
		'hasta'  => isset( $t['hasta'] ) && '' !== $t['hasta'] ? (string) $t['hasta'] : null,
		'dias'   => $dias,
		'textos' => array_fill( 0, 7, null ),
	);
}

/** «Lunes a viernes: 10:00–14:00 · 17:00–20:00. Sábado y domingo: cerrado.» */
function pio_horario_resumen( array $h ): string {
	$partes = array();
	foreach ( $h['temporadas'] as $t ) {
		$grupos = array();
		foreach ( $t['dias'] as $i => $franjas ) {
			$firma = null === $franjas ? ( $t['textos'][ $i ] ?? null ) : wp_json_encode( $franjas );
			if ( null === $firma || '' === $firma ) {
				continue;
			}
			$ultimo = count( $grupos ) - 1;
			if ( $ultimo >= 0 && $grupos[ $ultimo ]['firma'] === $firma && $grupos[ $ultimo ]['fin'] === $i - 1 ) {
				$grupos[ $ultimo ]['fin'] = $i;
			} else {
				$grupos[] = array( 'firma' => $firma, 'ini' => $i, 'fin' => $i, 'franjas' => $franjas, 'texto' => $t['textos'][ $i ] ?? '' );
			}
		}
		$frases = array();
		foreach ( $grupos as $g ) {
			if ( 0 === $g['ini'] && 6 === $g['fin'] ) {
				$dias = __( 'Todos los días', 'pio' );
			} elseif ( $g['ini'] === $g['fin'] ) {
				$dias = pio_nombre_dia( $g['ini'] );
			} elseif ( $g['fin'] === $g['ini'] + 1 ) {
				/* translators: 1: día, 2: día */
				$dias = sprintf( __( '%1$s y %2$s', 'pio' ), pio_nombre_dia( $g['ini'] ), mb_strtolower( pio_nombre_dia( $g['fin'] ) ) );
			} else {
				/* translators: 1: día, 2: día */
				$dias = sprintf( __( '%1$s a %2$s', 'pio' ), pio_nombre_dia( $g['ini'] ), mb_strtolower( pio_nombre_dia( $g['fin'] ) ) );
			}
			if ( null === $g['franjas'] ) {
				$horas = $g['texto'];
			} elseif ( ! $g['franjas'] ) {
				$horas = __( 'cerrado', 'pio' );
			} else {
				$horas = implode( ' · ', array_map( fn( $f ) => $f[0] . '–' . $f[1], $g['franjas'] ) );
			}
			$frases[] = $dias . ': ' . $horas;
		}
		if ( ! $frases ) {
			continue;
		}
		$cab = array_filter( array( $t['nombre'] ?? null, ( $t['desde'] ?? null ) || ( $t['hasta'] ?? null ) ? trim( ( $t['desde'] ?? '' ) . ' – ' . ( $t['hasta'] ?? '' ), ' –' ) : null ) );
		$partes[] = ( $cab ? implode( ', ', $cab ) . ' · ' : '' ) . implode( '. ', $frases );
	}
	if ( ! $partes ) {
		foreach ( $h['otros'] as $o ) {
			$partes[] = $o['etiqueta'] . ': ' . $o['valor'];
		}
	}
	return implode( '. ', $partes );
}

/** Precio en texto para la ficha (cuando el punto no tiene campo `precio` propio). */
function pio_precio_de_horario( ?array $h ): ?string {
	if ( ! $h || ! $h['precios'] ) {
		return null;
	}
	if ( 1 === count( $h['precios'] ) ) {
		return $h['precios'][0]['precio'];
	}
	return implode( ' · ', array_map( fn( $p ) => $p['concepto'] . ': ' . $p['precio'], $h['precios'] ) );
}
