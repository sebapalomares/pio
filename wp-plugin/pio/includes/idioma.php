<?php
/**
 * Idioma de la API: parámetro `?lang=` (D11).
 *
 * La app lo envía siempre (`lang=es`). Con WPML o Polylang instalados, la API devuelve el contenido
 * traducido a ese idioma (o el original si no hay traducción). Sin ellos, todo sale en español,
 * pero el contrato ya está listo. La respuesta lleva la cabecera `Content-Language`.
 * Los textos que genera el propio plugin (días de la semana, «cerrado»…) pasan por __() con el
 * dominio `pio`, así se pueden traducir con un archivo .po.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Idioma pedido en la petición actual a la API de Pío (dos letras), o el de la web. */
function pio_idioma(): string {
	global $pio_idioma_peticion;
	if ( is_string( $pio_idioma_peticion ) && '' !== $pio_idioma_peticion ) {
		return $pio_idioma_peticion;
	}
	return substr( (string) get_locale(), 0, 2 ) ?: 'es';
}

function pio_hay_multidioma(): bool {
	return defined( 'ICL_SITEPRESS_VERSION' ) || function_exists( 'pll_get_post' );
}

/** Al empezar una petición a /pio/v1: lee `lang` y cambia el idioma de WPML si lo hay. */
add_filter(
	'rest_pre_dispatch',
	function ( $resultado, $servidor, WP_REST_Request $req ) {
		if ( ! str_starts_with( $req->get_route(), '/' . PIO_NS . '/' ) ) {
			return $resultado;
		}
		global $pio_idioma_peticion;
		$lang = strtolower( (string) $req->get_param( 'lang' ) );
		$pio_idioma_peticion = preg_match( '/^[a-z]{2}(-[a-z]{2})?$/', $lang ) ? substr( $lang, 0, 2 ) : '';
		if ( '' !== $pio_idioma_peticion ) {
			do_action( 'wpml_switch_language', $pio_idioma_peticion );
			if ( function_exists( 'switch_to_locale' ) && function_exists( 'pll_languages_list' ) ) {
				$locales = (array) pll_languages_list( array( 'fields' => 'locale' ) );
				foreach ( $locales as $loc ) {
					if ( str_starts_with( (string) $loc, $pio_idioma_peticion ) ) {
						switch_to_locale( (string) $loc );
						break;
					}
				}
			}
		}
		return $resultado;
	},
	10,
	3
);

add_filter(
	'rest_post_dispatch',
	function ( $respuesta, $servidor, WP_REST_Request $req ) {
		if ( $respuesta instanceof WP_REST_Response && str_starts_with( $req->get_route(), '/' . PIO_NS . '/' ) ) {
			$respuesta->header( 'Content-Language', pio_idioma() );
		}
		return $respuesta;
	},
	10,
	3
);

/** ID de la traducción de un contenido al idioma pedido (o el mismo ID si no hay). */
function pio_traducir_id( int $id ): int {
	if ( ! $id || ! pio_hay_multidioma() ) {
		return $id;
	}
	$lang = pio_idioma();
	if ( function_exists( 'pll_get_post' ) ) {
		$t = pll_get_post( $id, $lang );
		return $t ? (int) $t : $id;
	}
	$t = apply_filters( 'wpml_object_id', $id, get_post_type( $id ) ?: 'post', true, $lang );
	return $t ? (int) $t : $id;
}

/** Argumentos de get_posts para que WPML/Polylang filtren por el idioma pedido. */
function pio_args_idioma( array $args ): array {
	if ( ! pio_hay_multidioma() ) {
		return $args;
	}
	$args['suppress_filters'] = false;
	if ( function_exists( 'pll_get_post' ) ) {
		$args['lang'] = pio_idioma();
	}
	return $args;
}
