<?php
/**
 * Ausgabe im Frontend.
 *
 * Zwei Modi:
 *  - burn    : gibt statt der Originaldatei die eingebrannte -ki-Kopie aus.
 *  - overlay : legt das Label per HTML/CSS über das Bild (Datei bleibt unberührt).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MVAIK_Display {

	private static $instance = null;
	private static $map_cache = array();
	private $featured_stem = '';
	private $featured_buffer_active = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );

		// Burn-Modus: URLs auf die -ki-Kopien umbiegen.
		add_filter( 'wp_get_attachment_image_src', array( $this, 'swap_src' ), 10, 4 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'swap_srcset' ), 10, 5 );
		add_filter( 'wp_get_attachment_url', array( $this, 'swap_url' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'swap_content' ), 20 );

		// Overlay-Modus.
		add_filter( 'wp_get_attachment_image', array( $this, 'overlay_wrap' ), 10, 5 );
		add_filter( 'render_block', array( $this, 'overlay_block' ), 10, 2 );

		// Overlay-Modus: Beitragsbilder, die das Theme selbst rendert (an
		// wp_get_attachment_image vorbei, z. B. Jupiter/bfi_thumb), auf Einzelseiten
		// nachträglich kennzeichnen.
		add_action( 'template_redirect', array( $this, 'maybe_start_featured_buffer' ) );
	}

	public function enqueue() {
		wp_enqueue_style( 'mvaik-frontend', MVAIK_URL . 'assets/frontend.css', array(), MVAIK_VERSION );

		// Overlay-Modus: Wrapper an Layouts mit absolut positionierten Bildern anpassen
		// (z. B. Elementor-Raster), damit das Bild den Kasten weiter ausfüllt.
		$settings = mvaik_get_settings();
		if ( mvaik_shows_overlay( $settings ) ) {
			wp_enqueue_script( 'mvaik-frontend', MVAIK_URL . 'assets/frontend.js', array(), MVAIK_VERSION, true );
		}
	}

	/* --------------------------------------------------------------------- */
	/* Burn-Modus                                                            */
	/* --------------------------------------------------------------------- */

	/**
	 * Basename -> eingebrannte URL für ein Attachment (mit Lazy-Burn & Cache).
	 */
	private function map( $attachment_id ) {
		$attachment_id = (int) $attachment_id;

		$settings = mvaik_get_settings();
		if ( 'burn' !== $settings['mode'] || ! mvaik_is_flagged( $attachment_id ) ) {
			return array();
		}

		if ( isset( self::$map_cache[ $attachment_id ] ) ) {
			return self::$map_cache[ $attachment_id ];
		}

		// Während dieses Bild eingebrannt wird, nichts umbiegen: die
		// Einbrenn-Routine braucht die echten URLs (siehe MVAIK_Renderer::$burning).
		if ( MVAIK_Renderer::is_burning( $attachment_id ) ) {
			return array();
		}

		$map = get_post_meta( $attachment_id, '_mvaik_burned_map', true );

		// Noch nicht eingebrannt (z. B. Modus nachträglich umgestellt)? Nachholen –
		// sofern keine Erweiterung das erneute Einbetten unterbindet (z. B. weil das
		// Premium-Add-on die Originaldatei bereits dauerhaft überschrieben hat).
		if ( empty( $map ) || ! is_array( $map ) ) {
			if ( apply_filters( 'mvaik_skip_burn', false, $attachment_id, $settings ) ) {
				self::$map_cache[ $attachment_id ] = array();
				return array();
			}
			MVAIK_Renderer::burn_attachment( $attachment_id );
			$map = get_post_meta( $attachment_id, '_mvaik_burned_map', true );
		}

		$map = is_array( $map ) ? $map : array();
		self::$map_cache[ $attachment_id ] = $map;

		return $map;
	}

	public function swap_src( $image, $attachment_id, $size, $icon ) {
		if ( ! is_array( $image ) || empty( $image[0] ) ) {
			return $image;
		}
		$map = $this->map( $attachment_id );
		if ( empty( $map ) ) {
			return $image;
		}
		$bn = basename( $image[0] );
		if ( isset( $map[ $bn ] ) ) {
			$image[0] = $map[ $bn ];
		}
		return $image;
	}

	public function swap_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		$map = $this->map( $attachment_id );
		if ( empty( $map ) || ! is_array( $sources ) ) {
			return $sources;
		}
		foreach ( $sources as $key => $source ) {
			$bn = basename( $source['url'] );
			if ( isset( $map[ $bn ] ) ) {
				$sources[ $key ]['url'] = $map[ $bn ];
			}
		}
		return $sources;
	}

	public function swap_url( $url, $attachment_id ) {
		$map = $this->map( $attachment_id );
		if ( empty( $map ) ) {
			return $url;
		}
		$bn = basename( $url );
		return isset( $map[ $bn ] ) ? $map[ $bn ] : $url;
	}

	/**
	 * Ersetzt in Beitrags-HTML die Bild-URLs gekennzeichneter Attachments.
	 */
	public function swap_content( $html ) {
		if ( false === strpos( $html, 'wp-image-' ) ) {
			return $html;
		}

		return preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $m ) {
				$tag = $m[0];
				if ( ! preg_match( '/wp-image-(\d+)/', $tag, $mm ) ) {
					return $tag;
				}
				$map = $this->map( (int) $mm[1] );
				if ( empty( $map ) ) {
					return $tag;
				}
				foreach ( $map as $orig => $url ) {
					$tag = str_replace( $orig, esc_attr( basename( $url ) ), $tag );
				}
				return $tag;
			},
			$html
		);
	}

	/* --------------------------------------------------------------------- */
	/* Overlay-Modus                                                         */
	/* --------------------------------------------------------------------- */

	private function badge_html() {
		$settings = mvaik_get_settings();

		/**
		 * Inhalt des Overlay-Labels. Das Premium-Plugin kann hier ein Icon
		 * voranstellen oder den Text durch ein eigenes Label-Bild ersetzen.
		 *
		 * @param string $inner    Standard: escapeter Text.
		 * @param array  $settings Aktive Einstellungen.
		 */
		$inner = apply_filters( 'mvaik_overlay_badge_inner', esc_html( mvaik_label_text() ), $settings );

		// Auch gefilterte Inhalte (z. B. Icon oder eigenes Label-Bild aus dem
		// Premium-Add-on) auf einen sicheren Satz an Tags/Attributen begrenzen.
		$allowed = apply_filters(
			'mvaik_overlay_badge_allowed_html',
			array(
				'img'  => array(
					'src'    => true,
					'alt'    => true,
					'class'  => true,
					'style'  => true,
					'width'  => true,
					'height' => true,
				),
				'span' => array(
					'class' => true,
					'style' => true,
				),
				'i'    => array(
					'class'       => true,
					'aria-hidden' => true,
				),
				'svg'  => array(
					'class'       => true,
					'viewbox'     => true,
					'width'       => true,
					'height'      => true,
					'fill'        => true,
					'xmlns'       => true,
					'aria-hidden' => true,
				),
				'path' => array(
					'd'    => true,
					'fill' => true,
				),
			)
		);
		$inner = wp_kses( $inner, $allowed );

		return sprintf(
			'<span class="mvaik-badge mvaik-pos-%1$s mvaik-size-%2$s">%3$s</span>',
			esc_attr( $settings['position'] ),
			esc_attr( $settings['size'] ),
			$inner
		);
	}

	public function overlay_wrap( $html, $attachment_id, $size, $icon, $attr ) {
		$settings = mvaik_get_settings();
		if ( ! mvaik_shows_overlay( $settings ) || ! mvaik_is_flagged( $attachment_id ) ) {
			return $html;
		}
		// Auf kleinen Vorschaubildern (z. B. WooCommerce-Galerie-Thumbnails) ergibt
		// ein Label keinen Sinn – dort überspringen. Das gilt sowohl für sehr kleine
		// Bilder generell als auch für die Thumbnail-Größen im Shop auf Produktseiten
		// (das große Hauptbild trägt das Label bereits – ein zweites am Thumbnail wäre
		// nur eine redundante Dopplung).
		if ( $this->is_small_image( $size, $html ) || $this->is_shop_thumbnail( $size ) ) {
			return $html;
		}
		return '<span class="mvaik-overlay">' . $html . $this->badge_html() . '</span>';
	}

	/**
	 * Ist das Bild zu klein für ein sinnvolles Label (unter 200px Breite)?
	 *
	 * @param string|array $size Angeforderte Bildgröße.
	 * @param string       $html Optionales Bild-HTML zur Breitenermittlung.
	 * @return bool
	 */
	private function is_small_image( $size, $html = '' ) {
		$w = 0;
		if ( is_array( $size ) && isset( $size[0] ) ) {
			$w = (int) $size[0];
		} elseif ( is_string( $size ) && '' !== $size && function_exists( 'wp_get_registered_image_subsizes' ) ) {
			$sizes = wp_get_registered_image_subsizes();
			if ( isset( $sizes[ $size ]['width'] ) ) {
				$w = (int) $sizes[ $size ]['width'];
			}
		}
		if ( ! $w && $html && preg_match( '/\bwidth="(\d+)"/', $html, $m ) ) {
			$w = (int) $m[1];
		}
		return ( $w > 0 && $w < 200 );
	}

	/**
	 * Ist dies eine WooCommerce-Shop-Thumbnail-Größe?
	 *
	 * WooCommerce rendert dasselbe Bild in Thumbnail-Größen (z. B.
	 * woocommerce_thumbnail ~300 px für die Galerie-Navigation, Katalogkacheln und
	 * „Ähnliche Produkte", woocommerce_gallery_thumbnail für die Miniaturen). Diese
	 * kleinen Vorschauen brauchen kein Label – das große Hauptbild
	 * (woocommerce_single) trägt es bereits. Nur die Thumbnail-Größen auslassen,
	 * das Hauptbild behält seinen Badge.
	 *
	 * @param string|array $size Angeforderte Bildgröße.
	 * @return bool
	 */
	private function is_shop_thumbnail( $size ) {
		if ( ! is_string( $size ) || '' === $size ) {
			return false;
		}
		$sizes = apply_filters(
			'mvaik_shop_thumbnail_sizes',
			array( 'woocommerce_thumbnail', 'woocommerce_gallery_thumbnail', 'shop_thumbnail', 'shop_catalog' )
		);
		return in_array( $size, (array) $sizes, true );
	}

	/**
	 * Öffentlicher Zugriff auf das Overlay-Badge (z. B. für die Elementor-Integration).
	 *
	 * @return string
	 */
	public function overlay_badge_markup() {
		return $this->badge_html();
	}

	/**
	 * Ersetzt in beliebigem HTML die Bild-URLs eines gekennzeichneten Attachments
	 * durch die eingebettete -ki-Kopie (Burn-Modus). Für Integrationen wie Elementor.
	 *
	 * @param string $html
	 * @param int    $attachment_id
	 * @return string
	 */
	public function swap_html_for_id( $html, $attachment_id ) {
		$map = $this->map( (int) $attachment_id );
		if ( empty( $map ) ) {
			return $html;
		}
		foreach ( $map as $orig => $url ) {
			$html = str_replace( $orig, esc_attr( basename( $url ) ), $html );
		}
		return $html;
	}

	public function overlay_block( $block_content, $block ) {
		if ( empty( $block['blockName'] ) || 'core/image' !== $block['blockName'] ) {
			return $block_content;
		}
		$id = isset( $block['attrs']['id'] ) ? (int) $block['attrs']['id'] : 0;
		if ( ! $id ) {
			return $block_content;
		}
		$settings = mvaik_get_settings();
		if ( ! mvaik_shows_overlay( $settings ) || ! mvaik_is_flagged( $id ) ) {
			return $block_content;
		}
		if ( false !== strpos( $block_content, 'mvaik-badge' ) ) {
			return $block_content; // Doppelte Kennzeichnung vermeiden.
		}

		$badge = $this->badge_html();

		// Das Badge am BILD verankern, nicht an der ganzen <figure> – sonst rutscht
		// es bei vorhandener Bildunterschrift (<figcaption>) in den Text darunter.
		$wrapped = preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $m ) use ( $badge ) {
				return '<span class="mvaik-overlay mvaik-overlay--block">' . $m[0] . $badge . '</span>';
			},
			$block_content,
			1,
			$count
		);

		if ( $wrapped && $count > 0 ) {
			return $wrapped;
		}

		// Fallback: kein <img> gefunden → wie bisher an die figure hängen.
		$content = preg_replace( '/<figure\b/', '<figure data-mvaik="1"', $block_content, 1 );
		if ( false !== strpos( $content, '</figure>' ) ) {
			return str_replace( '</figure>', $badge . '</figure>', $content );
		}
		return $content . $badge;
	}

	/* --------------------------------------------------------------------- */
	/* Beitragsbild (theme-gerendert) im Overlay-Modus                       */
	/* --------------------------------------------------------------------- */

	/**
	 * Startet auf Einzelseiten einen Output-Buffer, wenn das Beitragsbild
	 * gekennzeichnet ist – für Themes, die es an wp_get_attachment_image
	 * vorbei rendern (z. B. Jupiter/bfi_thumb).
	 */
	public function maybe_start_featured_buffer() {
		if ( is_admin() || is_feed() || is_embed() ) {
			return;
		}
		$settings = mvaik_get_settings();
		if ( ! mvaik_shows_overlay( $settings ) || ! is_singular() ) {
			return;
		}
		// Auf WooCommerce-Produktseiten rendert die Produktgalerie das Beitragsbild
		// bereits über wp_get_attachment_image (dort greift overlay_wrap und labelt
		// das große Hauptbild). Der Fallback-Buffer würde sonst zusätzlich das erste
		// passende Bild – oft ein kleines Galerie-Thumbnail – kennzeichnen.
		if ( function_exists( 'is_product' ) && is_product() ) {
			return;
		}
		$thumb_id = get_post_thumbnail_id( get_queried_object_id() );
		if ( ! $thumb_id || ! mvaik_is_flagged( $thumb_id ) ) {
			return;
		}
		$file = get_attached_file( $thumb_id );
		if ( ! $file ) {
			return;
		}
		$this->featured_stem = pathinfo( basename( $file ), PATHINFO_FILENAME );
		if ( '' !== $this->featured_stem ) {
			ob_start( array( $this, 'featured_buffer' ) );
			$this->featured_buffer_active = true;
			// Den Puffer deterministisch schließen (nicht erst beim PHP-Shutdown):
			// wp_footer läuft, nachdem der Seiteninhalt inkl. Beitragsbild ausgegeben
			// wurde, aber bevor das Theme das Dokument abschließt.
			add_action( 'wp_footer', array( $this, 'end_featured_buffer' ), PHP_INT_MAX );
		}
	}

	/**
	 * Schließt den in maybe_start_featured_buffer geöffneten Output-Buffer wieder.
	 *
	 * Wird an wp_footer (höchste Priorität) aufgerufen, damit der Puffer
	 * kontrolliert im selben Request-Ablauf endet und nicht am Shutdown hängt.
	 * Der Guard stellt sicher, dass nur unser eigener, noch offener Puffer
	 * geschlossen wird.
	 */
	public function end_featured_buffer() {
		if ( $this->featured_buffer_active && ob_get_level() > 0 ) {
			$this->featured_buffer_active = false;
			ob_end_flush();
		}
	}

	/**
	 * Umschließt genau das erste, noch nicht gekennzeichnete <img>, dessen URL
	 * den Dateinamen-Stamm des Beitragsbildes enthält.
	 *
	 * @param string $html
	 * @return string
	 */
	public function featured_buffer( $html ) {
		$stem = $this->featured_stem;
		if ( '' === $stem || ! is_string( $html ) || false === strpos( $html, '<img' ) ) {
			return $html;
		}
		if ( false === stripos( $html, $stem ) ) {
			return $html;
		}

		if ( preg_match_all( '/<img\b[^>]*>/i', $html, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $match ) {
				$tag    = $match[0];
				$offset = $match[1];

				if ( false === stripos( $tag, $stem ) ) {
					continue; // nicht das Beitragsbild
				}
				// Kleine Vorschaubilder (Shop-/Galerie-Thumbnails) überspringen.
				if ( $this->is_small_image( '', $tag ) ) {
					continue;
				}
				// WooCommerce-Thumbnail-Größen überspringen (Galerie-Navi, Katalog,
				// ähnliche Produkte) – das große Hauptbild trägt das Label bereits.
				if ( preg_match( '/attachment-(?:woocommerce_thumbnail|woocommerce_gallery_thumbnail|shop_thumbnail|shop_catalog)\b/', $tag ) ) {
					continue;
				}
				// Bereits von uns umschlossen? Dann überspringen.
				$before = substr( $html, max( 0, $offset - 140 ), min( 140, $offset ) );
				if ( false !== stripos( $before, 'mvaik-overlay' ) || false !== stripos( $tag, 'mvaik-' ) ) {
					continue;
				}

				$wrapped = '<span class="mvaik-overlay mvaik-overlay--featured">' . $tag . $this->badge_html() . '</span>';
				$html    = substr( $html, 0, $offset ) . $wrapped . substr( $html, $offset + strlen( $tag ) );
				break; // nur das Beitragsbild kennzeichnen
			}
		}

		return $html;
	}
}
