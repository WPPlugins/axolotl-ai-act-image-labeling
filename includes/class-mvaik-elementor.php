<?php
/**
 * Elementor-Integration (kostenlos): sorgt dafür, dass in der Mediathek
 * gekennzeichnete Bilder auch in Elementor-Bild-Widgets im Frontend die
 * Kennzeichnung erhalten.
 *
 * Elementor rendert Bild-Widgets nicht immer über wp_get_attachment_image(),
 * weshalb die Standard-Filter dort nicht zuverlässig greifen. Deshalb hängen
 * wir uns direkt in die gerenderte Widget-Ausgabe ein.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MVAIK_Elementor {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Läuft nur, wenn Elementor aktiv ist (Filter existiert sonst nicht).
		add_filter( 'elementor/widget/render_content', array( $this, 'render_content' ), 10, 2 );
	}

	/**
	 * @param string $content Gerenderte Widget-Ausgabe.
	 * @param object $widget  Elementor-Widget-Instanz.
	 * @return string
	 */
	public function render_content( $content, $widget ) {
		if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) {
			return $content;
		}
		$name = $widget->get_name();
		if ( ! in_array( $name, array( 'image', 'theme-post-featured-image' ), true ) ) {
			return $content;
		}

		$settings = method_exists( $widget, 'get_settings_for_display' ) ? $widget->get_settings_for_display() : array();
		$id       = ( ! empty( $settings['image']['id'] ) ) ? (int) $settings['image']['id'] : 0;

		$flagged = $id ? mvaik_is_flagged( $id ) : false;

		/**
		 * Das Premium-Plugin kann pro Widget kennzeichnen (Checkbox im Widget).
		 *
		 * @param bool   $flagged
		 * @param object $widget
		 * @param int    $id
		 * @param array  $settings
		 */
		$flagged = apply_filters( 'mvaik_elementor_is_flagged', $flagged, $widget, $id, $settings );

		if ( ! $flagged ) {
			return $content;
		}

		$mode = mvaik_get_settings();
		$mode = isset( $mode['mode'] ) ? $mode['mode'] : 'overlay';

		if ( 'burn' === $mode && $id ) {
			return MVAIK_Display::instance()->swap_html_for_id( $content, $id );
		}

		// Overlay: nicht doppelt kennzeichnen, falls bereits ein Badge vorhanden ist.
		if ( false !== strpos( $content, 'mvaik-badge' ) ) {
			return $content;
		}

		return '<span class="mvaik-overlay mvaik-overlay--elementor">' . $content . MVAIK_Display::instance()->overlay_badge_markup() . '</span>';
	}
}
