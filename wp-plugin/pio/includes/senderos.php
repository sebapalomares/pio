<?php
/**
 * Senderos desde el tipo `senderos` de la web (D10, D20).
 *
 * - Datos (distancia, duración, desnivel, dificultad, punto de inicio…) de sus campos de Toolset.
 *   Pío adivina qué campo es cada cosa por su nombre; en Ajustes → Pío se puede corregir.
 * - Trazado del GPX del sendero (caja «Pío» del editor o un campo de Toolset con el archivo):
 *   se lee una vez, se simplifica (≈ 4 m) y se guarda en la meta protegida `_pio_gpx_cache`.
 *   Si faltan distancia o desnivel en los campos, salen del GPX.
 * - API: GET /senderos y GET /senderos/{id}.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PIO_OPCION_CAMPOS_SENDERO = 'pio_campos_sendero';
/** Tolerancia de la simplificación del trazado, en metros. */
const PIO_GPX_TOLERANCIA = 4;
const PIO_GPX_MAX_PUNTOS = 2500;

/** Qué puede venir de un campo del sendero y cómo reconocerlo por el nombre. */
function pio_roles_sendero(): array {
	return array(
		'gpx'             => array( __( 'Archivo GPX', 'pio' ), '/gpx|track|traza|kml/' ),
		'distancia'       => array( __( 'Distancia', 'pio' ), '/distancia|longitud|recorrido-km|kilometr/' ),
		'duracion'        => array( __( 'Duración', 'pio' ), '/duracion|tiempo|horas/' ),
		'desnivel_subida' => array( __( 'Desnivel de subida', 'pio' ), '/desnivel-(positivo|subida|acumulado-positivo)|subida|ascenso/' ),
		'desnivel_bajada' => array( __( 'Desnivel de bajada', 'pio' ), '/desnivel-(negativo|bajada)|bajada|descenso/' ),
		'desnivel'        => array( __( 'Desnivel (los dos)', 'pio' ), '/desnivel/' ),
		'dificultad'      => array( __( 'Dificultad', 'pio' ), '/dificultad|nivel/' ),
		'tipo_recorrido'  => array( __( 'Tipo de recorrido', 'pio' ), '/tipo-de-recorrido|circular|lineal|^tipo$|trayecto/' ),
		'inicio'          => array( __( 'Punto de inicio', 'pio' ), '/inicio|salida|punto-gps|ubicacion|coordenada/' ),
		'altitud_max'     => array( __( 'Altitud máxima', 'pio' ), '/altitud-max|cota-max|altura-max/' ),
		'altitud_min'     => array( __( 'Altitud mínima', 'pio' ), '/altitud-min|cota-min|altura-min/' ),
		'senalizacion'    => array( __( 'Señalización', 'pio' ), '/senaliz|homolog|matricula/' ),
	);
}

function pio_sanear_campos_sendero( $valor ): array {
	$limpio = array();
	foreach ( (array) $valor as $tipo => $roles ) {
		foreach ( (array) $roles as $rol => $slug ) {
			if ( isset( pio_roles_sendero()[ $rol ] ) ) {
				$limpio[ sanitize_key( $tipo ) ][ $rol ] = sanitize_text_field( (string) $slug );
			}
		}
	}
	return $limpio;
}

/** Campo de Toolset para cada dato del sendero: rol => slug ('' si no hay). */
function pio_campos_sendero( string $tipo ): array {
	static $cache = array();
	if ( isset( $cache[ $tipo ] ) ) {
		return $cache[ $tipo ];
	}
	$guardado = (array) ( ( (array) get_option( PIO_OPCION_CAMPOS_SENDERO, array() ) )[ $tipo ] ?? array() );
	$campos   = pio_toolset_campos_de_tipo( $tipo );
	$usados   = array();
	$mapa     = array();
	foreach ( pio_roles_sendero() as $rol => $def ) {
		if ( isset( $guardado[ $rol ] ) && '' !== $guardado[ $rol ] ) {
			// «-» = ninguno, elegido a mano
			$mapa[ $rol ] = '-' === $guardado[ $rol ] ? '' : $guardado[ $rol ];
			continue;
		}
		$mapa[ $rol ] = '';
		foreach ( $campos as $slug => $c ) {
			if ( in_array( $slug, $usados, true ) ) {
				continue;
			}
			$clave = pio_normalizar( $slug . ' ' . ( $c['name'] ?? '' ) );
			$es_archivo = in_array( $c['type'] ?? '', array( 'file', 'url' ), true );
			if ( 'gpx' === $rol && ! $es_archivo && ! preg_match( '/gpx/', $clave ) ) {
				continue;
			}
			if ( preg_match( $def[1], $clave ) ) {
				$mapa[ $rol ] = $slug;
				$usados[]     = $slug;
				break;
			}
		}
	}
	return $cache[ $tipo ] = (array) apply_filters( 'pio_campos_sendero', $mapa, $tipo );
}

/** Valor de un dato del sendero como texto, o null. */
function pio_dato_sendero( int $id, string $rol ): ?string {
	$slug = pio_campos_sendero( (string) get_post_type( $id ) )[ $rol ] ?? '';
	if ( '' === $slug ) {
		return null;
	}
	$v = pio_toolset_valor( $id, $slug );
	if ( is_array( $v ) ) {
		$v = implode( ' / ', array_filter( $v, 'is_scalar' ) );
	}
	$v = trim( wp_strip_all_tags( (string) $v ) );
	return '' === $v ? null : $v;
}

// ---------- Números en texto ----------

/** «7,5 km» → 7500; «850 m» → 850; «12» → 12000 (sin unidad y pequeño: km). */
function pio_metros_de_texto( ?string $t ): ?int {
	if ( null === $t || ! preg_match( '/(\d+(?:[.,]\d+)?)/', $t, $m ) ) {
		return null;
	}
	$n = (float) str_replace( ',', '.', $m[1] );
	if ( preg_match( '/km|kil[oó]m/i', $t ) || ( ! preg_match( '/\d\s*m\b/i', $t ) && $n < 300 ) ) {
		$n *= 1000;
	}
	return (int) round( $n );
}

/** «2 h 35 min», «2:35 h», «3 horas», «45 min», «2,5 h» → segundos. */
function pio_segundos_de_texto( ?string $t ): ?int {
	if ( null === $t ) {
		return null;
	}
	$t = mb_strtolower( $t );
	if ( preg_match( '/(\d{1,2}):(\d{2})/', $t, $m ) ) {
		return (int) $m[1] * 3600 + (int) $m[2] * 60;
	}
	$h   = preg_match( '/(\d+(?:[.,]\d+)?)\s*(h|hora)/u', $t, $mh ) ? (float) str_replace( ',', '.', $mh[1] ) : 0;
	$min = preg_match( '/(\d+)\s*(min|\')/u', $t, $mm ) ? (int) $mm[1] : 0;
	if ( ! $h && ! $min && preg_match( '/^\s*(\d+(?:[.,]\d+)?)\s*$/', $t, $ms ) ) {
		$h = (float) str_replace( ',', '.', $ms[1] );
	}
	$s = (int) round( $h * 3600 + $min * 60 );
	return $s ?: null;
}

/** Todos los números enteros de un texto («↑ 325 m / ↓ 310 m» → [325, 310]). */
function pio_numeros_de_texto( ?string $t ): array {
	if ( null === $t ) {
		return array();
	}
	preg_match_all( '/\d+(?:[.,]\d+)?/', str_replace( '.', '', $t ), $m );
	return array_map( fn( $x ) => (int) round( (float) str_replace( ',', '.', $x ) ), $m[0] );
}

// ---------- GPX ----------

/** De dónde sale el GPX: la caja «Pío» o el campo de Toolset elegido. ID o URL. */
function pio_fuente_gpx( int $id ) {
	$ref = get_post_meta( $id, 'pio_gpx', true );
	if ( ! $ref ) {
		$slug = pio_campos_sendero( (string) get_post_type( $id ) )['gpx'] ?? '';
		$v    = $slug ? pio_toolset_valor( $id, $slug ) : null;
		$ref  = is_array( $v ) ? reset( $v ) : $v;
	}
	return $ref ?: null;
}

/**
 * Trazado del sendero desde su GPX, ya simplificado:
 * { coords: [[lng,lat]…], perfil: [[m, ele]…], distancia, subida, bajada, alt_min, alt_max, waypoints, bbox }
 * o null si no tiene GPX o no se puede leer. Se guarda hasta que cambie el archivo.
 */
function pio_trazado_sendero( int $id ): ?array {
	$ref = pio_fuente_gpx( $id );
	if ( ! $ref ) {
		return null;
	}
	$ruta  = pio_ruta_archivo( $ref );
	$firma = md5( $ref . '|' . ( $ruta && file_exists( $ruta ) ? filemtime( $ruta ) . filesize( $ruta ) : '' ) . '|' . PIO_GPX_TOLERANCIA );
	$cache = get_post_meta( $id, '_pio_gpx_cache', true );
	if ( is_array( $cache ) && ( $cache['firma'] ?? '' ) === $firma ) {
		return $cache['datos'];
	}
	// Un fallo al descargar no se reintenta en una hora
	if ( get_transient( 'pio_gpx_fallo_' . $id ) === $firma ) {
		return null;
	}
	$xml = null;
	if ( $ruta ) {
		$xml = file_get_contents( $ruta ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	} elseif ( $url = pio_url_archivo( $ref ) ) {
		$r   = wp_safe_remote_get( $url, array( 'timeout' => 15, 'limit_response_size' => 20 * MB_IN_BYTES ) );
		$xml = ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) ? wp_remote_retrieve_body( $r ) : null;
	}
	$datos = $xml ? pio_analizar_gpx( $xml ) : null;
	if ( ! $datos ) {
		set_transient( 'pio_gpx_fallo_' . $id, $firma, HOUR_IN_SECONDS );
		return null;
	}
	$datos['url'] = pio_url_archivo( $ref );
	update_post_meta( $id, '_pio_gpx_cache', array( 'firma' => $firma, 'datos' => $datos ) );
	return $datos;
}

/** Lee un GPX (trk/rte y wpt). null si no tiene al menos 2 puntos. */
function pio_analizar_gpx( string $xml ): ?array {
	$anterior = libxml_use_internal_errors( true );
	$doc      = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
	libxml_use_internal_errors( $anterior );
	if ( ! $doc ) {
		return null;
	}
	$puntos = array();
	$nodos  = $doc->xpath( '//*[local-name()="trkpt"]' );
	if ( ! $nodos ) {
		$nodos = $doc->xpath( '//*[local-name()="rtept"]' );
	}
	foreach ( (array) $nodos as $n ) {
		$lat = (float) $n['lat'];
		$lng = (float) $n['lon'];
		if ( ! $lat && ! $lng ) {
			continue;
		}
		$ele      = $n->xpath( '*[local-name()="ele"]' );
		$puntos[] = array( $lat, $lng, $ele ? (float) $ele[0] : null );
	}
	if ( count( $puntos ) < 2 ) {
		return null;
	}
	$waypoints = array();
	foreach ( (array) $doc->xpath( '//*[local-name()="wpt"]' ) as $w ) {
		$nombre      = $w->xpath( '*[local-name()="name"]' );
		$desc        = $w->xpath( '*[local-name()="desc"]' );
		$waypoints[] = array(
			'nombre'      => $nombre ? trim( (string) $nombre[0] ) : '',
			'descripcion' => $desc ? trim( wp_strip_all_tags( (string) $desc[0] ) ) : '',
			'lat'         => round( (float) $w['lat'], 6 ),
			'lng'         => round( (float) $w['lon'], 6 ),
		);
	}

	// Distancia, desnivel con histéresis de 5 m (quita el ruido del GPS) y perfil
	$dist   = 0.0;
	$acum   = array( 0.0 );
	$subida = 0.0;
	$bajada = 0.0;
	$ref    = null;
	$eles   = array();
	foreach ( $puntos as $i => $p ) {
		if ( $i > 0 ) {
			$dist  += pio_distancia( $puntos[ $i - 1 ][0], $puntos[ $i - 1 ][1], $p[0], $p[1] );
			$acum[] = $dist;
		}
		if ( null !== $p[2] ) {
			$eles[] = $p[2];
			if ( null === $ref ) {
				$ref = $p[2];
			} elseif ( $p[2] - $ref >= 5 ) {
				$subida += $p[2] - $ref;
				$ref     = $p[2];
			} elseif ( $ref - $p[2] >= 5 ) {
				$bajada += $ref - $p[2];
				$ref     = $p[2];
			}
		}
	}
	$perfil = array();
	if ( $eles ) {
		$paso = max( 1, $dist / 120 );
		$sig  = 0;
		foreach ( $puntos as $i => $p ) {
			if ( null !== $p[2] && $acum[ $i ] >= $sig ) {
				$perfil[] = array( (int) round( $acum[ $i ] ), (int) round( $p[2] ) );
				$sig     += $paso;
			}
		}
	}

	$simpl = pio_simplificar( $puntos, PIO_GPX_TOLERANCIA );
	while ( count( $simpl ) > PIO_GPX_MAX_PUNTOS ) {
		$simpl = array_values( array_filter( $simpl, fn( $k ) => 0 === $k % 2 || $k === count( $simpl ) - 1, ARRAY_FILTER_USE_KEY ) );
	}
	$lats = array_column( $puntos, 0 );
	$lngs = array_column( $puntos, 1 );
	return array(
		'coords'    => array_map( fn( $p ) => array( round( $p[1], 6 ), round( $p[0], 6 ) ), $simpl ),
		'perfil'    => $perfil,
		'distancia' => (int) round( $dist ),
		'subida'    => $eles ? (int) round( $subida ) : null,
		'bajada'    => $eles ? (int) round( $bajada ) : null,
		'alt_min'   => $eles ? (int) round( min( $eles ) ) : null,
		'alt_max'   => $eles ? (int) round( max( $eles ) ) : null,
		'circular'  => pio_distancia( $puntos[0][0], $puntos[0][1], end( $puntos )[0], end( $puntos )[1] ) < 150,
		'waypoints' => $waypoints,
		'bbox'      => array( round( min( $lngs ), 6 ), round( min( $lats ), 6 ), round( max( $lngs ), 6 ), round( max( $lats ), 6 ) ),
	);
}

/** Douglas-Peucker en metros (proyección local), sin recursión. Puntos [lat, lng, ele]. */
function pio_simplificar( array $puntos, float $tolerancia ): array {
	$n = count( $puntos );
	if ( $n < 3 ) {
		return $puntos;
	}
	$lat0 = deg2rad( $puntos[0][0] );
	$xy   = array_map( fn( $p ) => array( $p[1] * 111320 * cos( $lat0 ), $p[0] * 110540 ), $puntos );
	$keep = array_fill( 0, $n, false );
	$keep[0] = $keep[ $n - 1 ] = true;
	$pila = array( array( 0, $n - 1 ) );
	while ( $pila ) {
		list( $a, $b ) = array_pop( $pila );
		$max = 0;
		$idx = -1;
		list( $ax, $ay ) = $xy[ $a ];
		list( $bx, $by ) = $xy[ $b ];
		$dx  = $bx - $ax;
		$dy  = $by - $ay;
		$len = $dx * $dx + $dy * $dy;
		for ( $i = $a + 1; $i < $b; $i++ ) {
			list( $px, $py ) = $xy[ $i ];
			if ( $len > 0 ) {
				$t = max( 0, min( 1, ( ( $px - $ax ) * $dx + ( $py - $ay ) * $dy ) / $len ) );
				$d = hypot( $px - ( $ax + $t * $dx ), $py - ( $ay + $t * $dy ) );
			} else {
				$d = hypot( $px - $ax, $py - $ay );
			}
			if ( $d > $max ) {
				$max = $d;
				$idx = $i;
			}
		}
		if ( $max > $tolerancia && $idx > 0 ) {
			$keep[ $idx ] = true;
			$pila[]       = array( $a, $idx );
			$pila[]       = array( $idx, $b );
		}
	}
	$out = array();
	foreach ( $puntos as $i => $p ) {
		if ( $keep[ $i ] ) {
			$out[] = $p;
		}
	}
	return $out;
}

// ---------- API ----------

/** Punto de inicio: el campo elegido, la ubicación de Toolset o el primer punto del GPX. */
function pio_inicio_sendero( int $id, ?array $gpx ): ?array {
	$txt = pio_dato_sendero( $id, 'inicio' );
	$c   = $txt ? ( pio_leer_latlng_toolset( $txt ) ?? pio_leer_par_coords( $txt ) ?? pio_coords_de_direccion( $txt ) ) : null;
	$c   = $c ?? pio_coords_generico( $id );
	if ( ! $c && $gpx ) {
		$c = array( 'lat' => $gpx['coords'][0][1], 'lng' => $gpx['coords'][0][0] );
	}
	return $c;
}

/** Resumen para listas: datos de los campos y, si faltan, del GPX (si ya está leído o se pide). */
function pio_resumen_sendero( WP_Post $s, bool $leer_gpx = false ): array {
	$cache = get_post_meta( $s->ID, '_pio_gpx_cache', true );
	$gpx   = $leer_gpx ? pio_trazado_sendero( $s->ID ) : ( is_array( $cache ) ? $cache['datos'] : null );
	$des   = pio_numeros_de_texto( pio_dato_sendero( $s->ID, 'desnivel' ) );
	$sub   = pio_numeros_de_texto( pio_dato_sendero( $s->ID, 'desnivel_subida' ) )[0] ?? ( $des[0] ?? null );
	$baj   = pio_numeros_de_texto( pio_dato_sendero( $s->ID, 'desnivel_bajada' ) )[0] ?? ( $des[1] ?? null );
	$ini   = pio_inicio_sendero( $s->ID, $gpx );
	$tipo  = pio_dato_sendero( $s->ID, 'tipo_recorrido' );
	if ( ! $tipo && $gpx ) {
		$tipo = $gpx['circular'] ? __( 'Circular', 'pio' ) : __( 'Lineal', 'pio' );
	}
	return array(
		'id'              => $s->ID,
		'nombre'          => html_entity_decode( get_the_title( $s ), ENT_QUOTES, 'UTF-8' ),
		'descripcion'     => html_entity_decode( wp_strip_all_tags( get_the_excerpt( $s ) ), ENT_QUOTES, 'UTF-8' ),
		'foto'            => get_the_post_thumbnail_url( $s, 'medium' ) ?: null,
		'lat'             => $ini['lat'] ?? null,
		'lng'             => $ini['lng'] ?? null,
		'distancia'       => pio_metros_de_texto( pio_dato_sendero( $s->ID, 'distancia' ) ) ?? ( $gpx['distancia'] ?? null ),
		'duracion'        => pio_segundos_de_texto( pio_dato_sendero( $s->ID, 'duracion' ) ),
		'desnivel_subida' => $sub ?? ( $gpx['subida'] ?? null ),
		'desnivel_bajada' => $baj ?? ( $gpx['bajada'] ?? null ),
		'dificultad'      => pio_dato_sendero( $s->ID, 'dificultad' ),
		'tipo_recorrido'  => $tipo,
		'senalizacion'    => pio_dato_sendero( $s->ID, 'senalizacion' ),
		'tiene_trazado'   => null !== pio_fuente_gpx( $s->ID ),
		'num_paradas'     => count( array_filter( (array) get_post_meta( $s->ID, 'pio_paradas', true ) ) ) + count( $gpx['waypoints'] ?? array() ),
		'enlace'          => get_permalink( $s ),
	);
}

/** Detalle con trazado, perfil, paradas y waypoints. */
function pio_detalle_sendero( WP_Post $s, bool $con_contenido = true ): array {
	$gpx     = pio_trazado_sendero( $s->ID );
	$paradas = array();
	foreach ( array_filter( array_map( 'intval', (array) get_post_meta( $s->ID, 'pio_paradas', true ) ) ) as $pid ) {
		$p = get_post( $pid );
		if ( $p && 'publish' === $p->post_status && pio_es_punto( $p ) ) {
			$paradas[] = pio_resumen_punto( $p );
		}
	}
	$alt_max = pio_numeros_de_texto( pio_dato_sendero( $s->ID, 'altitud_max' ) )[0] ?? ( $gpx['alt_max'] ?? null );
	$alt_min = pio_numeros_de_texto( pio_dato_sendero( $s->ID, 'altitud_min' ) )[0] ?? ( $gpx['alt_min'] ?? null );
	$detalle = pio_resumen_sendero( $s, true ) + array(
		'altitud_max' => $alt_max,
		'altitud_min' => $alt_min,
		'trazado'     => $gpx['coords'] ?? null,
		'perfil'      => $gpx['perfil'] ?? null,
		'bbox'        => $gpx['bbox'] ?? null,
		'gpx_url'     => $gpx['url'] ?? null,
		'waypoints'   => $gpx['waypoints'] ?? array(),
		'paradas'     => $paradas,
		'audio'       => pio_audio_punto( $s->ID ),
	);
	if ( $con_contenido ) {
		$detalle['descripcion_html'] = apply_filters( 'the_content', $s->post_content );
	}
	return $detalle;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			PIO_NS,
			'/senderos',
			array(
				'methods'             => 'GET',
				'callback'            => 'pio_api_senderos',
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			PIO_NS,
			'/senderos/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => 'pio_api_sendero',
				'permission_callback' => '__return_true',
			)
		);
	}
);

function pio_api_senderos(): WP_REST_Response {
	$tipos = pio_tipos_senderos();
	if ( ! $tipos ) {
		return rest_ensure_response( array() );
	}
	$senderos = get_posts( pio_args_idioma( array( 'post_type' => $tipos, 'post_status' => 'publish', 'posts_per_page' => 300, 'no_found_rows' => true, 'orderby' => 'title', 'order' => 'ASC' ) ) );
	return rest_ensure_response( array_map( fn( $s ) => pio_resumen_sendero( $s ), $senderos ) );
}

function pio_api_sendero( WP_REST_Request $req ) {
	$s = get_post( pio_traducir_id( (int) $req['id'] ) );
	if ( ! $s || ! pio_es_sendero( $s ) || 'publish' !== $s->post_status ) {
		return new WP_Error( 'pio_no_encontrado', 'Sendero no encontrado', array( 'status' => 404 ) );
	}
	return rest_ensure_response( pio_detalle_sendero( $s ) );
}

/** Ajustes → Pío: de qué campo sale cada dato del sendero. */
add_action(
	'pio_ajustes_filas',
	function () {
		foreach ( pio_tipos_senderos() as $tipo ) {
			$campos  = pio_toolset_campos_de_tipo( $tipo );
			$mapa    = pio_campos_sendero( $tipo );
			$elegido = (array) ( ( (array) get_option( PIO_OPCION_CAMPOS_SENDERO, array() ) )[ $tipo ] ?? array() );
			?>
			<tr>
				<th scope="row"><?php echo esc_html( sprintf( /* translators: %s: tipo */ __( 'Campos de %s', 'pio' ), $tipo ) ); ?></th>
				<td>
					<?php if ( ! $campos ) : ?>
						<p class="description"><?php esc_html_e( 'Este tipo no tiene campos de Toolset: los datos saldrán del GPX que subas en la caja «Pío» de cada sendero.', 'pio' ); ?></p>
					<?php else : ?>
					<table class="widefat striped" style="max-width:520px"><tbody>
					<?php foreach ( pio_roles_sendero() as $rol => $def ) : ?>
						<?php $actual = $elegido[ $rol ] ?? ''; ?>
						<tr>
							<td><?php echo esc_html( $def[0] ); ?></td>
							<td>
								<select name="<?php echo esc_attr( PIO_OPCION_CAMPOS_SENDERO . '[' . $tipo . '][' . $rol . ']' ); ?>">
									<option value="" <?php selected( $actual, '' ); ?>><?php echo esc_html( sprintf( /* translators: %s: campo */ __( 'Automático (%s)', 'pio' ), $mapa[ $rol ] ? pio_toolset_etiqueta( $mapa[ $rol ] ) : __( 'ninguno', 'pio' ) ) ); ?></option>
									<option value="-" <?php selected( $actual, '-' ); ?>><?php esc_html_e( 'Ninguno', 'pio' ); ?></option>
									<?php foreach ( $campos as $slug => $c ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $actual, $slug ); ?>><?php echo esc_html( ( $c['name'] ?? $slug ) . ' (' . $slug . ')' ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody></table>
					<?php endif; ?>
				</td>
			</tr>
			<?php
		}
	},
	6
);
