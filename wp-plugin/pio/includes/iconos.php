<?php
/**
 * Icono de cada categoría en la app («Icono en Pío»): se elige en la pantalla de la categoría
 * (Entradas → Categorías en turismocazorla.info, o Puntos → Categorías con la taxonomía propia).
 *
 * Se guarda en el meta de término `pio_icono`. Sin elegir, sale el de su slug (pio_icono_por_defecto).
 * La API lo envía como `icono` en cada categoría. Los nombres son los de los iconos de la app
 * (app/src/components/Icono.tsx): si se añade uno aquí, hay que dibujarlo allí.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PIO_META_ICONO = 'pio_icono';

/** Iconos que se pueden elegir: nombre => texto. */
function pio_iconos(): array {
	return array(
		'castillo'  => __( 'Castillo', 'pio' ),
		'iglesia'   => __( 'Iglesia', 'pio' ),
		'museo'     => __( 'Museo', 'pio' ),
		'columna'   => __( 'Monumento (columnas)', 'pio' ),
		'gota'      => __( 'Fuente', 'pio' ),
		'montana'   => __( 'Montaña', 'pio' ),
		'arbol'     => __( 'Árbol', 'pio' ),
		'mirador'   => __( 'Mirador', 'pio' ),
		'ave'       => __( 'Ave', 'pio' ),
		'estrella'  => __( 'Estrella', 'pio' ),
		'guia'      => __( 'Guía', 'pio' ),
		'cubiertos' => __( 'Comer', 'pio' ),
		'cama'      => __( 'Alojamiento', 'pio' ),
		'bici'      => __( 'Bicicleta', 'pio' ),
		'entrada'   => __( 'Entrada', 'pio' ),
		'ubicacion' => __( 'Ubicación', 'pio' ),
	);
}

/** Icono de una categoría sin elegir, según su slug (el mismo reparto que en la app). */
function pio_icono_por_defecto( string $slug ): string {
	$reparto = array(
		'monumentos'       => 'castillo',
		'cultura'          => 'museo',
		'patrimonio'       => 'columna',
		'picos-y-cumbres'  => 'montana',
		'guias-de-turismo' => 'guia',
		'fuentes'          => 'gota',
		'senderos'         => 'montana',
		'gastronomia'      => 'cubiertos',
		'donde-comer'      => 'cubiertos',
		'casas-rurales'    => 'cama',
		'astroturismo'     => 'estrella',
		'ornitologia'      => 'ave',
	);
	return $reparto[ $slug ] ?? 'castillo';
}

/** Icono de la categoría: el elegido o, si no, el de su slug. */
function pio_icono_categoria( WP_Term $termino ): string {
	$icono = (string) get_term_meta( $termino->term_id, PIO_META_ICONO, true );
	return array_key_exists( $icono, pio_iconos() ) ? $icono : pio_icono_por_defecto( $termino->slug );
}

/** Desplegable con los iconos; '' = el de por defecto. */
function pio_selector_icono( string $actual, string $por_defecto ): void {
	wp_nonce_field( 'pio_icono', 'pio_icono_nonce' );
	echo '<select name="pio_icono" id="pio-icono">';
	/* translators: %s: nombre del icono */
	printf( '<option value="">%s</option>', esc_html( sprintf( __( 'Por defecto (%s)', 'pio' ), pio_iconos()[ $por_defecto ] ?? $por_defecto ) ) );
	foreach ( pio_iconos() as $valor => $texto ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $valor ), selected( $actual, $valor, false ), esc_html( $texto ) );
	}
	echo '</select>';
	echo '<p class="description">' . esc_html__( 'Dibujo de esta categoría en la app Pío: en la cámara (marcador «Icono»), en las fichas y en los sellos.', 'pio' ) . '</p>';
}

/** Guarda el icono al crear o editar la categoría. */
function pio_guardar_icono_categoria( int $term_id ): void {
	if ( ! isset( $_POST['pio_icono_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['pio_icono_nonce'] ) ), 'pio_icono' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	$icono = isset( $_POST['pio_icono'] ) ? sanitize_key( wp_unslash( $_POST['pio_icono'] ) ) : '';
	if ( array_key_exists( $icono, pio_iconos() ) ) {
		update_term_meta( $term_id, PIO_META_ICONO, $icono );
	} else {
		delete_term_meta( $term_id, PIO_META_ICONO );
	}
}

add_action(
	'admin_init',
	function () {
		$taxonomia = pio_taxonomia_categoria();

		add_action(
			"{$taxonomia}_add_form_fields",
			function () {
				echo '<div class="form-field"><label for="pio-icono">' . esc_html__( 'Icono en Pío', 'pio' ) . '</label>';
				pio_selector_icono( '', 'castillo' );
				echo '</div>';
			}
		);
		add_action(
			"{$taxonomia}_edit_form_fields",
			function ( WP_Term $termino ) {
				echo '<tr class="form-field"><th scope="row"><label for="pio-icono">' . esc_html__( 'Icono en Pío', 'pio' ) . '</label></th><td>';
				pio_selector_icono( (string) get_term_meta( $termino->term_id, PIO_META_ICONO, true ), pio_icono_por_defecto( $termino->slug ) );
				echo '</td></tr>';
			}
		);
		add_action( "created_{$taxonomia}", 'pio_guardar_icono_categoria' );
		add_action( "edited_{$taxonomia}", 'pio_guardar_icono_categoria' );

		// Columna «Icono en Pío» en la lista de categorías
		add_filter(
			"manage_edit-{$taxonomia}_columns",
			fn( $columnas ) => $columnas + array( 'pio_icono' => __( 'Icono en Pío', 'pio' ) )
		);
		add_filter(
			"manage_{$taxonomia}_custom_column",
			function ( $contenido, $columna, $term_id ) {
				if ( 'pio_icono' !== $columna ) {
					return $contenido;
				}
				$termino = get_term( (int) $term_id );
				if ( ! $termino instanceof WP_Term ) {
					return $contenido;
				}
				$elegido = (string) get_term_meta( $termino->term_id, PIO_META_ICONO, true );
				$icono   = pio_icono_categoria( $termino );
				$texto   = pio_iconos()[ $icono ] ?? $icono;
				return esc_html( $elegido ? $texto : sprintf( /* translators: %s: icono */ __( '%s (por defecto)', 'pio' ), $texto ) );
			},
			10,
			3
		);
	}
);
