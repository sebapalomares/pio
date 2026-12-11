<?php
/**
 * Lectura de los campos de Toolset Types sin depender de sus funciones internas.
 *
 * Toolset guarda:
 * - Las definiciones de campos en la opción `wpcf-fields` (slug => nombre, tipo, opciones, repetible…).
 * - Los grupos de campos como entradas del tipo `wp-types-group`; sus campos en la meta
 *   `_wp_types_group_fields` («,slug-1,slug-2,») y los tipos a los que se aplican en
 *   `_wp_types_group_post_types` («,senderos,» o «all»).
 * - Los grupos repetibles (RFG) aparecen en la lista de campos como `_repeatable_group_{ID}`:
 *   cada elemento es una entrada hija enlazada por una relación de Toolset.
 * - El valor de cada campo, en la meta `wpcf-{slug}` (una fila por valor si es repetible).
 *
 * Así Pío lee los datos que ya tiene turismocazorla.info (D19, D20, D21) sin duplicarlos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Definiciones de todos los campos de Toolset: slug => array. */
function pio_toolset_campos(): array {
	static $campos = null;
	if ( null === $campos ) {
		$campos = (array) get_option( 'wpcf-fields', array() );
	}
	return $campos;
}

/** Texto en minúsculas, sin tildes y con guiones: para comparar nombres de campos y grupos. */
function pio_normalizar( string $texto ): string {
	return sanitize_title( remove_accents( $texto ) );
}

/** Grupos de campos de Toolset: lista de { id, titulo, slug, campos[], tipos[] }. */
function pio_toolset_grupos(): array {
	static $grupos = null;
	if ( null !== $grupos ) {
		return $grupos;
	}
	$grupos = array();
	if ( ! post_type_exists( 'wp-types-group' ) && ! get_option( 'wpcf-fields' ) ) {
		return $grupos;
	}
	$posts = get_posts(
		array(
			'post_type'        => 'wp-types-group',
			'post_status'      => array( 'publish', 'draft', 'private', 'hidden' ),
			'posts_per_page'   => 200,
			'suppress_filters' => true,
		)
	);
	foreach ( $posts as $g ) {
		$grupos[] = pio_toolset_grupo_de_post( $g );
	}
	return $grupos;
}

function pio_toolset_grupo_de_post( WP_Post $g ): array {
	$lista = fn( $meta ) => array_values( array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $g->ID, $meta, true ) ) ) ) );
	return array(
		'id'     => $g->ID,
		'titulo' => $g->post_title,
		'slug'   => $g->post_name,
		'campos' => $lista( '_wp_types_group_fields' ),
		'tipos'  => $lista( '_wp_types_group_post_types' ),
	);
}

/** Grupo por su nombre visible («Horarios PDI»), sin importar mayúsculas ni tildes. */
function pio_toolset_grupo_por_nombre( string $nombre ): ?array {
	$buscado = pio_normalizar( $nombre );
	foreach ( pio_toolset_grupos() as $g ) {
		if ( pio_normalizar( $g['titulo'] ) === $buscado || $g['slug'] === $buscado ) {
			return $g;
		}
	}
	return null;
}

/** Grupo por su ID (para los grupos repetibles). */
function pio_toolset_grupo_por_id( int $id ): ?array {
	foreach ( pio_toolset_grupos() as $g ) {
		if ( $g['id'] === $id ) {
			return $g;
		}
	}
	$p = get_post( $id );
	return $p ? pio_toolset_grupo_de_post( $p ) : null;
}

/**
 * Campos de Toolset que se aplican a un tipo de contenido: slug => definición.
 * Incluye solo campos normales (no grupos repetibles).
 */
function pio_toolset_campos_de_tipo( string $tipo ): array {
	$defs   = pio_toolset_campos();
	$campos = array();
	foreach ( pio_toolset_grupos() as $g ) {
		if ( ! in_array( $tipo, $g['tipos'], true ) && ! in_array( 'all', $g['tipos'], true ) ) {
			continue;
		}
		foreach ( $g['campos'] as $slug ) {
			if ( isset( $defs[ $slug ] ) ) {
				$campos[ $slug ] = $defs[ $slug ] + array( 'grupo' => $g['titulo'] );
			}
		}
	}
	return $campos;
}

/** Nombre visible de un campo. */
function pio_toolset_etiqueta( string $slug ): string {
	$def = pio_toolset_campos()[ $slug ] ?? null;
	return $def && ! empty( $def['name'] ) ? (string) $def['name'] : $slug;
}

/**
 * Valor de un campo de Toolset ya «legible»: fechas en Y-m-d, opciones con su título,
 * casillas como «Sí», archivos como URL. Lista si el campo es repetible o casillas múltiples.
 *
 * @return string|array|null
 */
function pio_toolset_valor( int $id, string $slug ) {
	$def        = pio_toolset_campos()[ $slug ] ?? array( 'type' => 'textfield' );
	$tipo       = (string) ( $def['type'] ?? 'textfield' );
	$meta       = (string) ( $def['meta_key'] ?? 'wpcf-' . $slug );
	$repetible  = ! empty( $def['data']['repetitive'] );
	$valores    = get_post_meta( $id, $meta, false );
	$legibles   = array();
	foreach ( (array) $valores as $v ) {
		$l = pio_toolset_legible( $v, $tipo, $def );
		if ( null !== $l && '' !== $l && array() !== $l ) {
			$legibles[] = $l;
		}
	}
	if ( ! $legibles ) {
		return null;
	}
	return ( $repetible || count( $legibles ) > 1 ) ? $legibles : $legibles[0];
}

/** Convierte un valor guardado de Toolset en texto legible según el tipo de campo. */
function pio_toolset_legible( $v, string $tipo, array $def ) {
	switch ( $tipo ) {
		case 'date':
			if ( is_array( $v ) ) {
				$v = $v['timestamp'] ?? '';
			}
			return is_numeric( $v ) && (int) $v ? gmdate( 'Y-m-d', (int) $v ) : ( is_string( $v ) ? trim( $v ) : null );
		case 'checkbox':
			return $v ? __( 'Sí', 'pio' ) : null;
		case 'checkboxes':
			$opciones = (array) ( $def['data']['options'] ?? array() );
			$out      = array();
			foreach ( (array) $v as $clave => $marcado ) {
				if ( empty( $marcado ) ) {
					continue;
				}
				$out[] = (string) ( $opciones[ $clave ]['title'] ?? ( is_array( $marcado ) ? reset( $marcado ) : $marcado ) );
			}
			return $out ?: null;
		case 'select':
		case 'radio':
			foreach ( (array) ( $def['data']['options'] ?? array() ) as $op ) {
				if ( is_array( $op ) && isset( $op['value'] ) && (string) $op['value'] === (string) $v ) {
					return (string) ( $op['title'] ?? $v );
				}
			}
			return is_scalar( $v ) ? trim( (string) $v ) : null;
		default:
			if ( is_array( $v ) ) {
				return array_values( array_filter( array_map( fn( $x ) => is_scalar( $x ) ? trim( (string) $x ) : null, $v ) ) ) ?: null;
			}
			return is_scalar( $v ) ? trim( (string) $v ) : null;
	}
}

/**
 * Elementos de un grupo repetible de Toolset (RFG) para un contenido: lista de IDs de entradas hijas,
 * en el orden que tienen en el escritorio.
 */
function pio_toolset_elementos_rfg( int $id, array $grupo ): array {
	if ( ! function_exists( 'toolset_get_related_posts' ) || empty( $grupo['slug'] ) ) {
		return array();
	}
	try {
		$ids = toolset_get_related_posts(
			$id,
			$grupo['slug'],
			array(
				'query_by_role'  => 'parent',
				'role_to_return' => 'child',
				'return'         => 'post_id',
				'limit'          => 50,
				'orderby'        => null,
			)
		);
	} catch ( Throwable $e ) {
		return array();
	}
	$ids = array_map( 'intval', (array) $ids );
	// Toolset guarda el orden en la meta toolset-post-sortorder
	usort( $ids, fn( $a, $b ) => (int) get_post_meta( $a, 'toolset-post-sortorder', true ) <=> (int) get_post_meta( $b, 'toolset-post-sortorder', true ) );
	return $ids;
}

/** ID del grupo repetible si el «campo» de la lista es `_repeatable_group_{ID}`. */
function pio_toolset_id_rfg( string $campo ): ?int {
	return preg_match( '/^_repeatable_group_(\d+)$/', $campo, $m ) ? (int) $m[1] : null;
}
