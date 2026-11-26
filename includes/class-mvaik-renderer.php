<?php
/**
 * Bild-Rendering: brennt das Label per GD in Kopien der Bilddateien ein.
 *
 * Free rendert ein festes Standard-Label (eingebaute GD-Schrift, rechteckig,
 * Kopie mit Suffix -ki). Weitergehende Optik (eigene Form/Schrift, eigenes
 * Label-Bild, Kachelwasserzeichen, Überschreiben des Originals) liefert
 * ausschließlich das separate Premium-Add-on über die folgenden Hooks:
 *  - 'mvaik_render_style'     : Farbe/Deckkraft/Text – siehe helpers.php
 *  - 'mvaik_custom_composite' : komplettes Compositing übernehmen
 *  - 'mvaik_gd_after' / 'mvaik_file_after' : Nachbearbeitung
 *  - 'mvaik_after_burn'       : Nachbearbeitung nach dem Einbetten (z. B. Original ersetzen)
 *  - 'mvaik_size_factor'      : Badge-Größe relativ zur Bildbreite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MVAIK_Renderer {

	/**
	 * Kennzeichnet ein Attachment (alle Bildgrößen), sofern Modus = burn.
	 *
	 * @param int $attachment_id
	 * @return bool
	 */
	public static function maybe_burn( $attachment_id ) {
		$settings = mvaik_get_settings();
		if ( 'burn' !== $settings['mode'] ) {
			return false;
		}
		return self::burn_attachment( $attachment_id );
	}

	/**
	 * Attachments, die gerade eingebrannt werden.
	 *
	 * Das Einbrennen fragt selbst wp_get_attachment_url() ab. Im Modus „burn"
	 * hängt an genau diesem Filter die Anzeige (MVAIK_Display::swap_url), die
	 * für ein noch nicht eingebranntes Bild wieder burn_attachment() aufruft.
	 * Ohne diese Sperre läuft das endlos, bis PHP der Speicher ausgeht – ein
	 * kritischer Fehler auf jeder Seite mit Bild (1.7.8 und älter).
	 *
	 * @var array<int,bool>
	 */
	private static $burning = array();

	/**
	 * Wird dieses Attachment gerade eingebrannt?
	 *
	 * @param int $attachment_id
	 * @return bool
	 */
	public static function is_burning( $attachment_id ) {
		return isset( self::$burning[ (int) $attachment_id ] );
	}

	/**
	 * Erzeugt gekennzeichnete Varianten für Vollbild + alle Zwischengrößen.
	 *
	 * @param int $attachment_id
	 * @return bool
	 */
	public static function burn_attachment( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 || self::is_burning( $attachment_id ) ) {
			return false;
		}

		self::$burning[ $attachment_id ] = true;
		try {
			return self::burn_attachment_locked( $attachment_id );
		} finally {
			unset( self::$burning[ $attachment_id ] );
		}
	}

	/**
	 * Eigentliches Einbrennen; nur über burn_attachment() aufrufen.
	 *
	 * @param int $attachment_id
	 * @return bool
	 */
	private static function burn_attachment_locked( $attachment_id ) {
		if ( ! self::gd_available() ) {
			return false;
		}

		$full_path     = get_attached_file( $attachment_id );
		if ( ! $full_path || ! file_exists( $full_path ) ) {
			return false;
		}

		$settings = mvaik_get_settings();
		$style    = mvaik_get_style( $settings );
		$position = isset( $settings['position'] ) ? $settings['position'] : 'bottom-right';
		$factor   = mvaik_get_size_factor( $settings );

		$dir      = trailingslashit( dirname( $full_path ) );
		$full_url = wp_get_attachment_url( $attachment_id );
		$url_dir  = trailingslashit( dirname( $full_url ) );

		$meta = wp_get_attachment_metadata( $attachment_id );
		$map  = array();
		$files = array();

		// Zu bearbeitende Dateien: Vollbild + alle registrierten Größen.
		$targets   = array();
		$targets[] = basename( $full_path );
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$targets[] = $size['file'];
				}
			}
		}
		$targets = array_unique( $targets );

		foreach ( $targets as $filename ) {
			$src = $dir . $filename;
			if ( ! file_exists( $src ) ) {
				continue;
			}

			// Kopie mit Suffix -ki erzeugen (Standard und einziger Free-Modus).
			$dest = self::ki_path( $src );
			if ( self::render_onto( $src, $dest, self::target_height( $src, $factor ), $style, $position ) ) {
				$map[ $filename ] = $url_dir . basename( $dest );
				$files[]          = $dest;
			}
		}

		update_post_meta( $attachment_id, '_mvaik_burned_map', $map );
		update_post_meta( $attachment_id, '_mvaik_burned_files', $files );

		/**
		 * Läuft nach dem Einbetten aller Bildgrößen (Kopien liegen vor).
		 * Erweiterungen (z. B. das Premium-Add-on) können hier nachbearbeiten,
		 * etwa die Originaldateien durch die Kopien ersetzen.
		 *
		 * @param int   $attachment_id
		 * @param array $map   basename => URL der gekennzeichneten Kopie
		 * @param array $files absolute Pfade der gekennzeichneten Kopien
		 */
		do_action( 'mvaik_after_burn', $attachment_id, $map, $files );

		return true;
	}

	/**
	 * Entfernt gekennzeichnete Kopien wieder.
	 *
	 * @param int $attachment_id
	 */
	public static function unburn( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		$files         = get_post_meta( $attachment_id, '_mvaik_burned_files', true );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( $file && file_exists( $file ) ) {
					wp_delete_file( $file );
				}
			}
		}
		delete_post_meta( $attachment_id, '_mvaik_burned_map' );
		delete_post_meta( $attachment_id, '_mvaik_burned_files' );
	}

	/**
	 * Ziel-Badge-Höhe anhand der Bildbreite.
	 */
	private static function target_height( $src, $factor ) {
		$info = @getimagesize( $src );
		$w    = ( $info && isset( $info[0] ) ) ? (int) $info[0] : 600;
		return max( 14, (int) round( $w * $factor ) );
	}

	/**
	 * Pfad für die -ki-Variante.
	 */
	private static function ki_path( $src ) {
		$pi  = pathinfo( $src );
		$ext = isset( $pi['extension'] ) ? '.' . $pi['extension'] : '';
		return trailingslashit( $pi['dirname'] ) . $pi['filename'] . '-ki' . $ext;
	}

	/**
	 * Rendert das Label auf ein Bild und speichert es.
	 *
	 * @return bool
	 */
	public static function render_onto( $src, $dest, $box_height, $style, $position ) {
		$info = @getimagesize( $src );
		if ( ! $info ) {
			return false;
		}
		$mime = $info['mime'];

		switch ( $mime ) {
			case 'image/jpeg':
				$img = @imagecreatefromjpeg( $src );
				break;
			case 'image/png':
				$img = @imagecreatefrompng( $src );
				break;
			case 'image/gif':
				$img = @imagecreatefromgif( $src );
				break;
			case 'image/webp':
				$img = function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $src ) : false;
				break;
			default:
				return false;
		}
		if ( ! $img ) {
			return false;
		}

		imagealphablending( $img, true );
		$W = imagesx( $img );
		$H = imagesy( $img );

		$ctx = array(
			'W'          => $W,
			'H'          => $H,
			'box_height' => (int) $box_height,
			'style'      => $style,
			'position'   => $position,
			'mime'       => $mime,
			'src'        => $src,
			'dest'       => $dest,
		);

		/**
		 * Erlaubt dem Premium-Plugin, das Compositing komplett zu übernehmen
		 * (z. B. eigenes Label-Bild, Icon+Text oder diagonales Kachelwasserzeichen).
		 * Das Premium mutiert dabei $img direkt und gibt true zurück.
		 *
		 * @param bool     $handled false = Standard-Compositing verwenden.
		 * @param resource $img     GD-Bildressource (wird direkt bearbeitet).
		 * @param array    $ctx     Kontext.
		 */
		$handled = apply_filters( 'mvaik_custom_composite', false, $img, $ctx );

		if ( false === $handled ) {
			$badge = self::create_badge( $style, (int) $box_height );
			if ( ! $badge ) {
				mvaik_free_image( $img );
				return false;
			}
			$bw = imagesx( $badge );
			$bh = imagesy( $badge );
			$m  = max( 2, (int) round( $box_height * 0.4 ) );
			list( $x, $y ) = self::position_xy( $W, $H, $bw, $bh, $position, $m );
			imagecopy( $img, $badge, $x, $y, 0, 0, $bw, $bh );
			mvaik_free_image( $badge );
		}

		/**
		 * Nachbearbeitung auf der GD-Ressource (z. B. unsichtbares Wasserzeichen).
		 *
		 * @param resource $img
		 * @param array    $ctx
		 */
		do_action( 'mvaik_gd_after', $img, $ctx );

		$ok = false;
		switch ( $mime ) {
			case 'image/jpeg':
				$ok = imagejpeg( $img, $dest, 90 );
				break;
			case 'image/png':
				imagesavealpha( $img, true );
				$ok = imagepng( $img, $dest );
				break;
			case 'image/gif':
				$ok = imagegif( $img, $dest );
				break;
			case 'image/webp':
				$ok = function_exists( 'imagewebp' ) ? imagewebp( $img, $dest, 90 ) : false;
				break;
		}
		mvaik_free_image( $img );

		if ( $ok ) {
			/**
			 * Nachbearbeitung der geschriebenen Datei (z. B. IPTC/XMP-Metadaten).
			 *
			 * @param string $dest Pfad der geschriebenen Datei.
			 * @param string $mime MIME-Typ.
			 * @param array  $ctx  Kontext.
			 */
			do_action( 'mvaik_file_after', $dest, $mime, $ctx );
		}

		return (bool) $ok;
	}

	/**
	 * Öffentlicher Zugriff auf das Text-Badge (für das Premium-Plugin).
	 *
	 * @return resource|\GdImage|false
	 */
	public static function text_badge( $style, $box_height ) {
		return self::create_badge( $style, (int) $box_height );
	}

	/**
	 * Berechnet die Ecken-Position für ein Badge.
	 *
	 * @return array [x, y]
	 */
	public static function position_xy( $W, $H, $bw, $bh, $position, $margin ) {
		switch ( $position ) {
			case 'top-left':
				return array( $margin, $margin );
			case 'top-right':
				return array( $W - $bw - $margin, $margin );
			case 'bottom-left':
				return array( $margin, $H - $bh - $margin );
			case 'bottom-right':
			default:
				return array( $W - $bw - $margin, $H - $bh - $margin );
		}
	}

	/**
	 * Baut das Standard-Label als transparentes GD-Bild.
	 *
	 * Free nutzt die eingebaute GD-Schrift (ASCII) und eine rechteckige Fläche –
	 * das genügt für „AI-generated". Abweichende Optik (eigene Form, TTF-Schrift,
	 * eigenes Label-Bild) übernimmt das Premium-Add-on vollständig über den Hook
	 * 'mvaik_custom_composite'.
	 *
	 * @return resource|\GdImage|false
	 */
	private static function create_badge( $style, $box_height ) {
		$text = $style['text'];
		if ( '' === $text ) {
			$text = 'AI-generated';
		}

		$pad_y   = max( 2, (int) round( $box_height * 0.18 ) );
		$pad_x   = max( 3, (int) round( $box_height * 0.40 ) );
		$text_h  = max( 6, $box_height - 2 * $pad_y );

		// Text zunächst mit eingebauter Schrift rendern …
		$font = 5;
		$cw   = imagefontwidth( $font );
		$ch   = imagefontheight( $font );
		$len  = max( 1, strlen( $text ) );
		$base_w = $cw * $len;

		$base = imagecreatetruecolor( $base_w, $ch );
		imagealphablending( $base, false );
		imagesavealpha( $base, true );
		imagefilledrectangle( $base, 0, 0, $base_w, $ch, imagecolorallocatealpha( $base, 0, 0, 0, 127 ) );
		imagealphablending( $base, true );
		$tc = self::color( $base, $style['text_color'], 0 );
		imagestring( $base, $font, 0, 0, $text, $tc );

		// … und auf die Zielhöhe hochskalieren.
		$scale = $text_h / $ch;
		$ft_w  = max( 1, (int) round( $base_w * $scale ) );

		$scaled = imagecreatetruecolor( $ft_w, $text_h );
		imagealphablending( $scaled, false );
		imagesavealpha( $scaled, true );
		imagefilledrectangle( $scaled, 0, 0, $ft_w, $text_h, imagecolorallocatealpha( $scaled, 0, 0, 0, 127 ) );
		imagecopyresampled( $scaled, $base, 0, 0, 0, 0, $ft_w, $text_h, $base_w, $ch );
		mvaik_free_image( $base );

		// Badge zusammenbauen.
		$bw = $ft_w + 2 * $pad_x;
		$bh = $box_height;

		$badge = imagecreatetruecolor( $bw, $bh );
		imagealphablending( $badge, false );
		imagesavealpha( $badge, true );
		imagefilledrectangle( $badge, 0, 0, $bw, $bh, imagecolorallocatealpha( $badge, 0, 0, 0, 127 ) );
		imagealphablending( $badge, true );

		$bg_alpha = (int) round( 127 - ( max( 0, min( 100, (int) $style['opacity'] ) ) / 100 ) * 127 );
		$bg       = self::color( $badge, $style['bg_color'], $bg_alpha );

		imagefilledrectangle( $badge, 0, 0, $bw - 1, $bh - 1, $bg );

		imagecopy( $badge, $scaled, $pad_x, $pad_y, 0, 0, $ft_w, $text_h );
		mvaik_free_image( $scaled );

		return $badge;
	}

	/**
	 * Hex-Farbe -> GD-Farbe mit Alpha (0 = opak, 127 = transparent).
	 */
	private static function color( $img, $hex, $alpha ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			$hex = 'ffffff';
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		return imagecolorallocatealpha( $img, $r, $g, $b, max( 0, min( 127, (int) $alpha ) ) );
	}

	/**
	 * Steht GD zur Verfügung?
	 */
	public static function gd_available() {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagestring' );
	}
}
