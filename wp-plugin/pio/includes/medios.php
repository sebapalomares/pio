<?php
/**
 * Audioguía por punto (D12) y archivo GPX por sendero (D20), con su caja «Pío» en el editor.
 *
 * - Audio: meta `pio_audio` (ID de la biblioteca de medios o URL). Si no, el campo de Toolset
 *   `audioguia`/`audio` o la meta `audio_url` del tipo propio. MP3 optimizado (mono, 64–96 kbps).
 * - GPX: meta `pio_gpx` (ID o URL). Si no, el campo de Toolset que se elija en Ajustes → Pío.
 * - Paradas del sendero: meta `pio_paradas` (IDs de puntos, en orden).
 * Se permite subir .gpx a la biblioteca de medios.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ruta en el disco de un archivo de la web, por su ID o su URL (también si la URL pasa por un CDN
 * o tiene otro dominio, mientras lleve /wp-content/uploads/). null si no está en esta web.
 */
function pio_ruta_archivo( $ref ): ?string {
	if ( is_numeric( $ref ) && (int) $ref > 0 ) {
		$ruta = get_attached_file( (int) $ref );
		return $ruta && file_exists( $ruta ) ? $ruta : null;
	}
	$url = (string) $ref;
	$pos = strpos( $url, '/wp-content/uploads/' );
	if ( false === $pos ) {
		return null;
	}
	$dir  = wp_get_upload_dir();
	$rel  = (string) strtok( substr( $url, $pos + strlen( '/wp-content/uploads/' ) ), '?' );
	$ruta = trailingslashit( $dir['basedir'] ) . rawurldecode( $rel );
	if ( false !== strpos( $rel, '..' ) || ! file_exists( $ruta ) ) {
		return null;
	}
	return $ruta;
}

/** Bytes de un archivo de la web por su ID o su URL (null si no está en esta web). */
function pio_bytes_archivo( $ref ): ?int {
	$ruta = pio_ruta_archivo( $ref );
	return $ruta ? (int) filesize( $ruta ) : null;
}

/** URL de un archivo guardado como ID o URL. */
function pio_url_archivo( $ref ): ?string {
	if ( is_numeric( $ref ) && (int) $ref > 0 ) {
		return wp_get_attachment_url( (int) $ref ) ?: null;
	}
	$ref = trim( (string) $ref );
	return preg_match( '#^https?://#i', $ref ) ? $ref : null;
}

/** Audioguía de un punto o sendero: { url, bytes, duracion (s), tipo } o null. */
function pio_audio_punto( int $id ): ?array {
	$ref = get_post_meta( $id, 'pio_audio', true );
	if ( ! $ref ) {
		foreach ( array( 'audioguia', 'audio-guia', 'audio' ) as $campo ) {
			$v = get_post_meta( $id, 'wpcf-' . $campo, true );
			if ( $v ) {
				$ref = $v;
				break;
			}
		}
	}
	if ( ! $ref ) {
		$ref = get_post_meta( $id, 'audio_url', true );
	}
	$url = $ref ? pio_url_archivo( $ref ) : null;
	if ( ! $url ) {
		return null;
	}
	$adj      = is_numeric( $ref ) ? (int) $ref : attachment_url_to_postid( $url );
	$meta     = $adj ? wp_get_attachment_metadata( $adj ) : array();
	$duracion = isset( $meta['length'] ) ? (int) $meta['length'] : null;
	return array(
		'url'      => $url,
		'bytes'    => pio_bytes_archivo( $adj ?: $url ),
		'duracion' => $duracion ?: null,
		'tipo'     => $adj ? ( get_post_mime_type( $adj ) ?: null ) : null,
	);
}

// ---------- Subir GPX a la biblioteca de medios ----------

add_filter(
	'upload_mimes',
	function ( $tipos ) {
		$tipos['gpx'] = 'application/gpx+xml';
		return $tipos;
	}
);

add_filter(
	'wp_check_filetype_and_ext',
	function ( $datos, $archivo, $nombre ) {
		if ( 'gpx' === strtolower( pathinfo( (string) $nombre, PATHINFO_EXTENSION ) ) ) {
			return array( 'ext' => 'gpx', 'type' => 'application/gpx+xml', 'proper_filename' => false );
		}
		return $datos;
	},
	10,
	3
);

// ---------- Caja «Pío» en el editor de puntos y senderos ----------

add_action(
	'add_meta_boxes',
	function () {
		$tipos = array_unique( array_merge( pio_tipos_puntos(), pio_tipos_senderos() ) );
		foreach ( $tipos as $tipo ) {
			add_meta_box( 'pio-medios', __( 'Pío · audioguía y sendero', 'pio' ), 'pio_pintar_caja_medios', $tipo, 'side' );
		}
	}
);

function pio_pintar_caja_medios( WP_Post $p ): void {
	wp_nonce_field( 'pio_medios', 'pio_medios_nonce' );
	wp_enqueue_media();
	wp_enqueue_script( 'pio-medios', plugins_url( 'assets/medios.js', PIO_DIR . 'pio.php' ), array( 'jquery' ), PIO_VERSION, true );
	$audio = pio_audio_punto( $p->ID );
	?>
	<p>
		<label for="pio-audio"><strong><?php esc_html_e( 'Audioguía (MP3)', 'pio' ); ?></strong></label><br />
		<input id="pio-audio" class="widefat" name="pio_audio" value="<?php echo esc_attr( (string) get_post_meta( $p->ID, 'pio_audio', true ) ); ?>" placeholder="<?php esc_attr_e( 'ID o URL del audio', 'pio' ); ?>" />
		<button type="button" class="button pio-elegir" data-campo="pio-audio" data-tipo="audio"><?php esc_html_e( 'Elegir audio', 'pio' ); ?></button>
	</p>
	<?php if ( $audio ) : ?>
		<audio controls preload="none" src="<?php echo esc_url( $audio['url'] ); ?>" style="width:100%"></audio>
		<p class="description"><?php echo esc_html( pio_resumen_medio( $audio['bytes'], $audio['duracion'] ) ); ?></p>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'MP3 mono a 64–96 kbps: 1 minuto ≈ 0,5–0,7 MB. Se descarga con la mochila.', 'pio' ); ?></p>
	<?php
	if ( ! pio_es_sendero( $p ) ) {
		return;
	}
	$info = pio_trazado_sendero( $p->ID );
	?>
	<hr />
	<p>
		<label for="pio-gpx"><strong><?php esc_html_e( 'Trazado GPX', 'pio' ); ?></strong></label><br />
		<input id="pio-gpx" class="widefat" name="pio_gpx" value="<?php echo esc_attr( (string) get_post_meta( $p->ID, 'pio_gpx', true ) ); ?>" placeholder="<?php esc_attr_e( 'ID o URL del GPX', 'pio' ); ?>" />
		<button type="button" class="button pio-elegir" data-campo="pio-gpx" data-tipo=""><?php esc_html_e( 'Elegir GPX', 'pio' ); ?></button>
	</p>
	<p class="description">
		<?php
		if ( $info ) {
			echo esc_html(
				sprintf(
					/* translators: 1: km, 2: m subida, 3: m bajada, 4: puntos */
					__( 'Leído: %1$s km · ↑ %2$d m · ↓ %3$d m · %4$d puntos.', 'pio' ),
					number_format_i18n( $info['distancia'] / 1000, 1 ),
					(int) $info['subida'],
					(int) $info['bajada'],
					count( $info['coords'] )
				)
			);
		} else {
			esc_html_e( 'Sin trazado. Sube el GPX del sendero (Wikiloc, IGN, la Junta…).', 'pio' );
		}
		?>
	</p>
	<p>
		<label for="pio-paradas"><strong><?php esc_html_e( 'Paradas (IDs de puntos, en orden)', 'pio' ); ?></strong></label><br />
		<input id="pio-paradas" class="widefat" name="pio_paradas" value="<?php echo esc_attr( implode( ',', array_map( 'intval', (array) get_post_meta( $p->ID, 'pio_paradas', true ) ) ) ); ?>" placeholder="12, 45, 78" />
	</p>
	<p class="description"><?php esc_html_e( 'Opcional. Los waypoints del GPX también salen como paradas.', 'pio' ); ?></p>
	<?php
}

function pio_resumen_medio( ?int $bytes, ?int $segundos ): string {
	$partes = array();
	if ( $segundos ) {
		$partes[] = sprintf( '%d:%02d', intdiv( $segundos, 60 ), $segundos % 60 );
	}
	if ( $bytes ) {
		$partes[] = size_format( $bytes, 1 );
	}
	return implode( ' · ', $partes );
}

add_action(
	'save_post',
	function ( int $id ) {
		if ( ! isset( $_POST['pio_medios_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pio_medios_nonce'] ) ), 'pio_medios' ) ) {
			return;
		}
		if ( wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		foreach ( array( 'pio_audio', 'pio_gpx' ) as $clave ) {
			if ( ! isset( $_POST[ $clave ] ) ) {
				continue;
			}
			$v = trim( sanitize_text_field( wp_unslash( $_POST[ $clave ] ) ) );
			$v = is_numeric( $v ) ? (string) absint( $v ) : esc_url_raw( $v );
			if ( '' === $v || '0' === $v ) {
				delete_post_meta( $id, $clave );
			} else {
				update_post_meta( $id, $clave, $v );
			}
		}
		if ( isset( $_POST['pio_paradas'] ) ) {
			$ids = array_values( array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', sanitize_text_field( wp_unslash( $_POST['pio_paradas'] ) ) ) ) ) );
			if ( $ids ) {
				update_post_meta( $id, 'pio_paradas', $ids );
			} else {
				delete_post_meta( $id, 'pio_paradas' );
			}
		}
	}
);
