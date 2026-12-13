<?php
/**
 * Ajustes → Pío: qué tipos de contenido de la web salen en la API y en la app (D20),
 * de qué campos salen los datos de los senderos y una vista de los campos de Toolset que lee Pío.
 *
 * Opción `pio_tipos`: tipo => 'punto' | 'sendero' | '' (apagado).
 * Sin guardar nunca: los puntos de interés como «punto» y `senderos` como «sendero».
 * Las rutas de Pío (`pio_ruta`) salen siempre.
 *
 * Opción `pio_marcador`: cómo se marca cada lugar en la cámara RA de la app, para todos
 * ('punto', 'icono', 'mira') o 'visitante' (lo elige cada uno en los ajustes de la cámara).
 * Sale en GET /ajustes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PIO_OPCION_TIPOS    = 'pio_tipos';
const PIO_OPCION_MARCADOR = 'pio_marcador';

/** Marcadores de la cámara RA: valor => texto. */
function pio_marcadores(): array {
	return array(
		'punto'     => __( 'Punto sin recuadro, unido a su etiqueta con una línea', 'pio' ),
		'icono'     => __( 'Icono de su categoría', 'pio' ),
		'mira'      => __( 'Recuadro de esquinas', 'pio' ),
		'visitante' => __( 'Lo elige cada visitante en los ajustes de la cámara', 'pio' ),
	);
}

/** Marcador elegido (por defecto, el punto). */
function pio_marcador(): string {
	$valor = get_option( PIO_OPCION_MARCADOR, 'punto' );
	return array_key_exists( $valor, pio_marcadores() ) ? $valor : 'punto';
}

function pio_sanear_marcador( $valor ): string {
	return is_string( $valor ) && array_key_exists( $valor, pio_marcadores() ) ? $valor : 'punto';
}

/** Configuración de tipos: tipo => 'punto' | 'sendero' | ''. */
function pio_tipos_config(): array {
	$guardada = get_option( PIO_OPCION_TIPOS, null );
	if ( is_array( $guardada ) ) {
		return $guardada;
	}
	$def = array( pio_tipo_punto() => 'punto' );
	$sendero = pio_tipo_sendero_por_defecto();
	if ( post_type_exists( $sendero ) ) {
		$def[ $sendero ] = 'sendero';
	}
	return $def;
}

function pio_tipo_sendero_por_defecto(): string {
	return (string) apply_filters( 'pio_tipo_sendero', 'senderos' );
}

/** Tipos activados como punto (salen en /puntos, el mapa y la RA). */
function pio_tipos_puntos(): array {
	$tipos = array();
	foreach ( pio_tipos_config() as $tipo => $como ) {
		if ( 'punto' === $como && ( post_type_exists( $tipo ) || ! did_action( 'init' ) ) ) {
			$tipos[] = (string) $tipo;
		}
	}
	return (array) apply_filters( 'pio_tipos_puntos', $tipos );
}

/** Tipos activados como sendero (salen en /senderos, con trazado GPX). */
function pio_tipos_senderos(): array {
	$tipos = array();
	foreach ( pio_tipos_config() as $tipo => $como ) {
		if ( 'sendero' === $como && post_type_exists( $tipo ) ) {
			$tipos[] = (string) $tipo;
		}
	}
	return (array) apply_filters( 'pio_tipos_senderos', $tipos );
}

function pio_es_sendero( $post ): bool {
	$tipo = get_post_type( $post );
	return $tipo && in_array( $tipo, pio_tipos_senderos(), true );
}

/** Tipos que se pueden elegir: públicos, sin páginas, adjuntos, plantillas ni las rutas de Pío. */
function pio_tipos_elegibles(): array {
	$fuera = array( 'attachment', 'page', 'pio_ruta', 'elementor_library', 'oceanwp_library', 'wp_block', 'view', 'view-template', 'rm_content_editor', 'wpa-helper', 'tec_calendar_embed' );
	$tipos = array();
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $t ) {
		if ( ! in_array( $t->name, $fuera, true ) ) {
			$tipos[ $t->name ] = html_entity_decode( $t->labels->name, ENT_QUOTES, 'UTF-8' );
		}
	}
	return $tipos;
}

function pio_sanear_tipos( $valor ): array {
	$limpio = array();
	foreach ( (array) $valor as $tipo => $como ) {
		$tipo = sanitize_key( $tipo );
		$limpio[ $tipo ] = in_array( $como, array( 'punto', 'sendero' ), true ) ? $como : '';
	}
	return $limpio;
}

add_action(
	'admin_init',
	function () {
		register_setting( 'pio_ajustes', PIO_OPCION_TIPOS, array( 'type' => 'array', 'sanitize_callback' => 'pio_sanear_tipos' ) );
		register_setting( 'pio_ajustes', PIO_OPCION_CAMPOS_SENDERO, array( 'type' => 'array', 'sanitize_callback' => 'pio_sanear_campos_sendero' ) );
		register_setting( 'pio_ajustes', PIO_OPCION_MARCADOR, array( 'type' => 'string', 'sanitize_callback' => 'pio_sanear_marcador', 'default' => 'punto' ) );
	}
);

/** Filas de la tabla de ajustes (dentro del formulario de Ajustes → Pío). */
add_action(
	'pio_ajustes_filas',
	function () {
		$config = pio_tipos_config();
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Tipos de contenido', 'pio' ); ?></th>
			<td>
				<p class="description" style="margin-bottom:8px"><?php esc_html_e( 'Qué contenidos de la web salen en la app. «Punto»: en el mapa, la lista y la cámara. «Sendero»: con su trazado GPX, distancia y desnivel. Las rutas de Pío salen siempre.', 'pio' ); ?></p>
				<table class="widefat striped" style="max-width:520px">
					<tbody>
					<?php foreach ( pio_tipos_elegibles() as $tipo => $nombre ) : ?>
						<?php $actual = $config[ $tipo ] ?? ''; ?>
						<tr>
							<td><strong><?php echo esc_html( $nombre ); ?></strong> <code><?php echo esc_html( $tipo ); ?></code></td>
							<td>
								<select name="<?php echo esc_attr( PIO_OPCION_TIPOS . '[' . $tipo . ']' ); ?>">
									<option value="" <?php selected( $actual, '' ); ?>><?php esc_html_e( 'No sale en Pío', 'pio' ); ?></option>
									<option value="punto" <?php selected( $actual, 'punto' ); ?>><?php esc_html_e( 'Punto', 'pio' ); ?></option>
									<option value="sendero" <?php selected( $actual, 'sendero' ); ?>><?php esc_html_e( 'Sendero', 'pio' ); ?></option>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php echo esc_html( sprintf( /* translators: %s: tipo */ __( 'Los puntos del tipo principal (%s) son los que se verifican en el mapa. Los de otros tipos salen como «ubicación aproximada».', 'pio' ), pio_tipo_punto() ) ); ?></p>
			</td>
		</tr>
		<?php
	},
	5
);

/** Fila «Marcador en la cámara». */
add_action(
	'pio_ajustes_filas',
	function () {
		$actual = pio_marcador();
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Marcador en la cámara', 'pio' ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Marcador en la cámara', 'pio' ); ?></legend>
					<?php foreach ( pio_marcadores() as $valor => $texto ) : ?>
						<label style="display:block;margin-bottom:6px">
							<input type="radio" name="<?php echo esc_attr( PIO_OPCION_MARCADOR ); ?>" value="<?php echo esc_attr( $valor ); ?>" <?php checked( $actual, $valor ); ?> />
							<?php echo esc_html( $texto ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Cómo se señala cada lugar sobre la imagen de la cámara en la app. Se aplica a todos los móviles la próxima vez que abran Pío con conexión.', 'pio' ); ?></p>
			</td>
		</tr>
		<?php
	},
	6
);

/** GET /ajustes: ajustes de la app que se eligen en WordPress. */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			PIO_NS,
			'/ajustes',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => rest_ensure_response( array( 'marcador' => pio_marcador() ) ),
				'permission_callback' => '__return_true',
			)
		);
	}
);

/** Vista de diagnóstico: campos de Toolset que lee Pío y el resultado para un contenido de ejemplo. */
add_action(
	'pio_ajustes_despues',
	function () {
		$grupo = pio_grupo_horarios();
		$id    = isset( $_GET['pio_ejemplo'] ) ? absint( $_GET['pio_ejemplo'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<h2><?php esc_html_e( 'Campos de Toolset que lee Pío', 'pio' ); ?></h2>
		<p><?php esc_html_e( 'Para comprobar que los horarios y los senderos salen bien. No cambia nada en la web.', 'pio' ); ?></p>
		<h3><?php esc_html_e( 'Horarios', 'pio' ); ?></h3>
		<?php if ( ! $grupo ) : ?>
			<p><?php esc_html_e( 'No se ha encontrado el grupo de campos «Horarios PDI».', 'pio' ); ?></p>
		<?php else : ?>
			<p><?php echo esc_html( sprintf( /* translators: %s: grupo */ __( 'Grupo «%s»:', 'pio' ), $grupo['titulo'] ) ); ?>
				<?php
				echo esc_html(
					implode(
						', ',
						array_map(
							function ( $c ) {
								$rfg = pio_toolset_id_rfg( $c );
								if ( null !== $rfg ) {
									$g = pio_toolset_grupo_por_id( $rfg );
									return sprintf( '[%s: %s]', $g['titulo'] ?? $c, implode( ', ', $g['campos'] ?? array() ) );
								}
								return pio_toolset_etiqueta( $c ) . ' (' . $c . ')';
							},
							$grupo['campos']
						)
					)
				);
				?>
			</p>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Senderos', 'pio' ); ?></h3>
		<?php
		foreach ( pio_tipos_senderos() as $tipo ) {
			$campos = pio_toolset_campos_de_tipo( $tipo );
			printf( '<p><code>%s</code>: %s</p>', esc_html( $tipo ), esc_html( $campos ? implode( ', ', array_map( fn( $s, $d ) => ( $d['name'] ?? $s ) . ' (' . $s . ')', array_keys( $campos ), $campos ) ) : __( 'sin campos de Toolset', 'pio' ) ) );
		}
		?>
		<h3><?php esc_html_e( 'Probar con un contenido', 'pio' ); ?></h3>
		<form method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( PIO_PAGINA_AJUSTES ); ?>" />
			<label><?php esc_html_e( 'ID de un punto o un sendero', 'pio' ); ?> <input type="number" name="pio_ejemplo" value="<?php echo esc_attr( $id ?: '' ); ?>" /></label>
			<?php submit_button( __( 'Ver lo que da la API', 'pio' ), 'secondary', '', false ); ?>
		</form>
		<?php
		if ( $id ) {
			$p = get_post( $id );
			if ( ! $p ) {
				echo '<p>' . esc_html__( 'No existe.', 'pio' ) . '</p>';
			} else {
				$datos = pio_es_sendero( $p ) ? pio_detalle_sendero( $p, false ) : array( 'horario' => pio_horario_punto( $id ), 'audio' => pio_audio_punto( $id ) );
				if ( isset( $datos['trazado'] ) && is_array( $datos['trazado'] ) ) {
					$datos['trazado'] = sprintf( '%d puntos', count( $datos['trazado'] ) );
				}
				echo '<pre style="max-width:900px;white-space:pre-wrap;background:#fff;padding:12px;border:1px solid #ccd0d4">' . esc_html( wp_json_encode( $datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</pre>';
			}
		}
	}
);
