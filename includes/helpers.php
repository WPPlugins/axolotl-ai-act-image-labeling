<?php
/**
 * Zentrale Hilfsfunktionen & Erweiterungspunkte (Hooks) für das Premium-Plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Standardwerte der Einstellungen.
 *
 * @return array
 */
function mvaik_default_settings() {
	return array(
		'position' => 'bottom-right', // top-left | top-right | bottom-left | bottom-right
		'size'     => 'medium',       // small | medium | large
		'mode'     => 'overlay',      // overlay | burn (Erweiterungen: siehe mvaik_mode_keys())
	);
}

/**
 * Gemergte, gefilterte Einstellungen.
 *
 * Das Premium-Plugin kann über den Filter 'mvaik_settings' Werte überschreiben
 * bzw. ergänzen (z. B. Farbe, Transparenz, Form, eigener Text).
 *
 * @return array
 */
function mvaik_get_settings() {
	$saved = get_option( MVAIK_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$settings = wp_parse_args( $saved, mvaik_default_settings() );

	// Unbekannter Modus (z. B. Erweiterung deaktiviert) → Overlay.
	if ( ! in_array( $settings['mode'], mvaik_mode_keys(), true ) ) {
		$settings['mode'] = 'overlay';
	}

	/**
	 * Filtert die aktiven Einstellungen.
	 *
	 * @param array $settings
	 */
	return apply_filters( 'mvaik_settings', $settings );
}

/**
 * Der Kennzeichnungstext.
 *
 * Free: immer „KI-generiert". Premium hängt sich in 'mvaik_label_text' ein und
 * liefert den frei konfigurierten Text zurück.
 *
 * @return string
 */
function mvaik_label_text() {
	$settings = mvaik_get_settings();

	/**
	 * Filtert den Kennzeichnungstext.
	 *
	 * @param string $text     Standardtext.
	 * @param array  $settings Aktive Einstellungen.
	 */
	$text = apply_filters( 'mvaik_label_text', __( 'AI-generated', 'axolotl-ai-act-image-labeling' ), $settings );

	return trim( wp_strip_all_tags( (string) $text ) );
}

/**
 * Style-Parameter für das Standard-Label (Burn-in & Overlay).
 *
 * Free liefert feste Werte (schwarzes, rechteckiges Label). Das Premium-Add-on
 * kann sie via 'mvaik_render_style' überschreiben bzw. um eigene Schlüssel
 * (z. B. 'shape', 'radius', 'font') ergänzen, die es dann selbst rendert.
 *
 * @param array|null $settings
 * @return array
 */
function mvaik_get_style( $settings = null ) {
	if ( null === $settings ) {
		$settings = mvaik_get_settings();
	}

	$defaults = array(
		'text'       => mvaik_label_text(),
		'bg_color'   => '#000000', // Hintergrund des Labels.
		'text_color' => '#ffffff', // Textfarbe.
		'opacity'    => 70,        // Deckkraft des Hintergrunds in %.
	);

	/**
	 * Filtert die Style-Parameter der Kennzeichnung.
	 *
	 * @param array $style
	 * @param array $settings
	 */
	$style = apply_filters( 'mvaik_render_style', $defaults, $settings );

	return wp_parse_args( $style, $defaults );
}

/**
 * Verfügbare Positionen.
 *
 * @return array
 */
function mvaik_positions() {
	return array(
		'top-left'     => __( 'Top left', 'axolotl-ai-act-image-labeling' ),
		'top-right'    => __( 'Top right', 'axolotl-ai-act-image-labeling' ),
		'bottom-left'  => __( 'Bottom left', 'axolotl-ai-act-image-labeling' ),
		'bottom-right' => __( 'Bottom right', 'axolotl-ai-act-image-labeling' ),
	);
}

/**
 * Verfügbare Größen.
 *
 * @return array
 */
function mvaik_sizes() {
	return array(
		'small'  => __( 'Small', 'axolotl-ai-act-image-labeling' ),
		'medium' => __( 'Medium', 'axolotl-ai-act-image-labeling' ),
		'large'  => __( 'Large', 'axolotl-ai-act-image-labeling' ),
	);
}

/**
 * Größenfaktor (Anteil der Badge-Höhe an der Bildbreite) für das Einbrennen.
 *
 * @param array|null $settings
 * @return float
 */
function mvaik_get_size_factor( $settings = null ) {
	if ( null === $settings ) {
		$settings = mvaik_get_settings();
	}

	$map = apply_filters(
		'mvaik_size_map',
		array(
			'small'  => 0.040,
			'medium' => 0.060,
			'large'  => 0.085,
		),
		$settings
	);

	$key    = isset( $settings['size'] ) ? $settings['size'] : 'medium';
	$factor = isset( $map[ $key ] ) ? (float) $map[ $key ] : 0.060;

	/**
	 * Erlaubt dem Premium-Plugin, den Faktor frei zu überschreiben (Feingröße).
	 *
	 * @param float $factor
	 * @param array $settings
	 */
	return (float) apply_filters( 'mvaik_size_factor', $factor, $settings );
}

/**
 * Ist ein Attachment als KI-generiert markiert?
 *
 * @param int $attachment_id
 * @return bool
 */
function mvaik_is_flagged( $attachment_id ) {
	return (bool) get_post_meta( (int) $attachment_id, '_mvaik_flagged', true );
}

/**
 * Läuft das Premium-Plugin?
 *
 * @return bool
 */
function mvaik_is_premium_active() {
	return (bool) apply_filters( 'mvaik_is_premium_active', false );
}

/**
 * Zulässige Kennzeichnungsmodi.
 *
 * Erweiterungen (z. B. das Premium-Add-on) können eigene Modi ergänzen und
 * deren Auswahl über die Aktion 'mvaik_mode_choices' auf der Einstellungsseite
 * selbst ausgeben.
 *
 * @return string[]
 */
function mvaik_mode_keys() {
	$keys = apply_filters( 'mvaik_mode_keys', array( 'overlay', 'burn' ) );
	return is_array( $keys ) ? array_values( array_unique( array_map( 'strval', $keys ) ) ) : array( 'overlay', 'burn' );
}

/**
 * Wird im aktiven Modus das Overlay im Frontend angezeigt?
 *
 * @param array|null $settings
 * @return bool
 */
function mvaik_shows_overlay( $settings = null ) {
	if ( null === $settings ) {
		$settings = mvaik_get_settings();
	}
	$mode = isset( $settings['mode'] ) ? $settings['mode'] : 'overlay';
	if ( 'overlay' === $mode ) {
		return true;
	}

	/**
	 * Erweiterungsmodi, die ebenfalls das Overlay zeigen.
	 *
	 * @param bool   $shows
	 * @param string $mode
	 */
	return (bool) apply_filters( 'mvaik_mode_shows_overlay', false, $mode );
}

/**
 * GD-Bild freigeben. Ab PHP 8.0 sind GD-Bilder Objekte, die PHP selbst aufräumt;
 * imagedestroy() ist seit PHP 8.5 als veraltet markiert und würde nur einen
 * Hinweis ins debug.log schreiben. Unter PHP 7 gibt es weiter den Speicher frei.
 *
 * @param mixed $image GD-Bild.
 */
function mvaik_free_image( $image ) {
	if ( PHP_VERSION_ID < 80000 && is_resource( $image ) ) {
		imagedestroy( $image );
	}
}
