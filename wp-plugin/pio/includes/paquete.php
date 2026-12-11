<?php
/**
 * Paquete de una ruta o un sendero para la mochila sin conexión (D12).
 *
 * GET /paquete/ruta/{id} y GET /paquete/sendero/{id} devuelven lo que la app tiene que descargar
 * para usarlo sin cobertura, con el tamaño de cada archivo cuando está en esta web:
 *   { tipo, id, nombre, version, puntos: [ids], bbox: [minLng, minLat, maxLng, maxLat],
 *     recursos: [{ url, tipo: foto|audio, punto, bytes }], bytes, sin_tamano }
 * La app pide además las fichas (/puntos/{id}) y el trazado, y las teselas del mapa de la zona.
 * `version` cambia si cambia cualquier parada: así la app sabe si la mochila está al día.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			PIO_NS,
			'/paquete/(?P<tipo>ruta|sendero)/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => 'pio_api_paquete',
				'permission_callback' => '__return_true',
			)
		);
	}
);

/** Recursos de un punto: foto de la lista, primera foto de la ficha y audioguía. */
function pio_recursos_punto( int $id ): array {
	$p = get_post( $id );
	if ( ! $p ) {
		return array();
	}
	$r     = array();
	$foto  = get_the_post_thumbnail_url( $p, 'medium' );
	$fotos = array_filter( array_merge( array( $foto ), array_slice( pio_galeria_punto( $id ), 0, 1 ) ) );
	foreach ( array_unique( $fotos ) as $url ) {
		$r[] = array( 'url' => $url, 'tipo' => 'foto', 'punto' => $id, 'bytes' => pio_bytes_archivo( $url ) );
	}
	$audio = pio_audio_punto( $id );
	if ( $audio ) {
		$r[] = array( 'url' => $audio['url'], 'tipo' => 'audio', 'punto' => $id, 'bytes' => $audio['bytes'] );
	}
	return $r;
}

function pio_api_paquete( WP_REST_Request $req ) {
	$tipo = (string) $req['tipo'];
	$obj  = get_post( pio_traducir_id( (int) $req['id'] ) );
	$ok   = $obj && 'publish' === $obj->post_status && ( 'ruta' === $tipo ? 'pio_ruta' === $obj->post_type : pio_es_sendero( $obj ) );
	if ( ! $ok ) {
		return new WP_Error( 'pio_no_encontrado', 'No encontrado', array( 'status' => 404 ) );
	}

	$ids    = array_filter( array_map( 'intval', (array) get_post_meta( $obj->ID, 'ruta' === $tipo ? 'paradas' : 'pio_paradas', true ) ) );
	$puntos = array();
	$coords = array();
	$firma  = array( $obj->post_modified_gmt );
	foreach ( $ids as $pid ) {
		$p = get_post( $pid );
		if ( ! $p || 'publish' !== $p->post_status || ! pio_es_punto( $p ) ) {
			continue;
		}
		$puntos[] = $p->ID;
		$firma[]  = $p->ID . ':' . $p->post_modified_gmt;
		$c        = pio_coords_punto( $p->ID );
		if ( $c ) {
			$coords[] = array( $c['lng'], $c['lat'] );
		}
	}

	$recursos = array();
	foreach ( $puntos as $pid ) {
		$recursos = array_merge( $recursos, pio_recursos_punto( $pid ) );
	}
	if ( 'ruta' === $tipo ) {
		$trazado = pio_trazado_ruta( $obj->ID );
		$coords  = array_merge( $coords, (array) ( $trazado['coords'] ?? array() ) );
	} else {
		$gpx = pio_trazado_sendero( $obj->ID );
		$coords = array_merge( $coords, (array) ( $gpx['coords'] ?? array() ) );
		$firma[] = md5( wp_json_encode( $gpx['bbox'] ?? null ) . ( $gpx['distancia'] ?? '' ) );
		$foto = get_the_post_thumbnail_url( $obj, 'medium' );
		if ( $foto ) {
			$recursos[] = array( 'url' => $foto, 'tipo' => 'foto', 'punto' => $obj->ID, 'bytes' => pio_bytes_archivo( $foto ) );
		}
		$audio = pio_audio_punto( $obj->ID );
		if ( $audio ) {
			$recursos[] = array( 'url' => $audio['url'], 'tipo' => 'audio', 'punto' => $obj->ID, 'bytes' => $audio['bytes'] );
		}
	}
	// Sin repetir URLs
	$vistos   = array();
	$recursos = array_values(
		array_filter(
			$recursos,
			function ( $r ) use ( &$vistos ) {
				if ( isset( $vistos[ $r['url'] ] ) ) {
					return false;
				}
				$vistos[ $r['url'] ] = true;
				return true;
			}
		)
	);

	$bbox = null;
	if ( $coords ) {
		$lngs = array_column( $coords, 0 );
		$lats = array_column( $coords, 1 );
		// 300 m de margen alrededor
		$bbox = array( round( min( $lngs ) - 0.004, 5 ), round( min( $lats ) - 0.003, 5 ), round( max( $lngs ) + 0.004, 5 ), round( max( $lats ) + 0.003, 5 ) );
	}

	return rest_ensure_response(
		array(
			'tipo'       => $tipo,
			'id'         => $obj->ID,
			'nombre'     => html_entity_decode( get_the_title( $obj ), ENT_QUOTES, 'UTF-8' ),
			'version'    => substr( md5( implode( '|', $firma ) ), 0, 12 ),
			'puntos'     => $puntos,
			'bbox'       => $bbox,
			'recursos'   => $recursos,
			'bytes'      => array_sum( array_map( fn( $r ) => (int) $r['bytes'], $recursos ) ),
			'sin_tamano' => count( array_filter( $recursos, fn( $r ) => null === $r['bytes'] ) ),
		)
	);
}
