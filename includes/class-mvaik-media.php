<?php
/**
 * Mediathek-Anbindung: Haken „als KI-generiert kennzeichnen" + Spalte + Speichern.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MVAIK_Media {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_field' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( $this, 'save_field' ), 10, 2 );

		// Übersichtsspalte in der Listenansicht der Mediathek.
		add_filter( 'manage_media_columns', array( $this, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render_column' ), 10, 2 );

		// Aufräumen, wenn ein Attachment gelöscht wird.
		add_action( 'delete_attachment', array( $this, 'on_delete' ) );
	}

	/**
	 * Checkbox im Anhang-Detail (Mediathek-Modal & Bearbeiten-Seite).
	 */
	public function add_field( $form_fields, $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			return $form_fields;
		}

		$checked = mvaik_is_flagged( $post->ID ) ? ' checked="checked"' : '';
		$name    = 'attachments[' . $post->ID . '][mvaik_flagged]';

		$html  = '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
		$html .= '<label style="display:flex;align-items:center;gap:8px;margin:0;line-height:1.4;">';
		$html .= '<input type="checkbox" style="margin:0;flex:0 0 auto;" name="' . esc_attr( $name ) . '" value="1"' . $checked . ' />';
		$html .= '<span>' . esc_html__( 'Label this image as "AI-generated"', 'axolotl-ai-act-image-labeling' ) . '</span>';
		$html .= '</label>';

		$settings = mvaik_get_settings();
		$mode_txt = ( 'burn' === $settings['mode'] )
			? __( 'Mode: burned into a copy of the image.', 'axolotl-ai-act-image-labeling' )
			: __( 'Mode: overlay shown on display.', 'axolotl-ai-act-image-labeling' );

		$form_fields['mvaik_flagged'] = array(
			'label' => __( 'AI labeling', 'axolotl-ai-act-image-labeling' ),
			'input' => 'html',
			'html'  => $html,
			'helps' => esc_html( $mode_txt ),
		);

		return $form_fields;
	}

	/**
	 * Speichert den Haken und stößt Einbrennen/Entfernen an.
	 */
	public function save_field( $post, $attachment ) {
		if ( ! isset( $attachment['mvaik_flagged'] ) ) {
			return $post;
		}

		$id  = (int) $post['ID'];
		$new = ! empty( $attachment['mvaik_flagged'] ) && '0' !== $attachment['mvaik_flagged'];
		$old = mvaik_is_flagged( $id );

		update_post_meta( $id, '_mvaik_flagged', $new ? 1 : 0 );

		if ( $new && ! $old ) {
			MVAIK_Renderer::maybe_burn( $id );
		} elseif ( ! $new && $old ) {
			MVAIK_Renderer::unburn( $id );
		}

		return $post;
	}

	public function add_column( $columns ) {
		$columns['mvaik'] = __( 'AI', 'axolotl-ai-act-image-labeling' );
		return $columns;
	}

	public function render_column( $column_name, $post_id ) {
		if ( 'mvaik' !== $column_name ) {
			return;
		}
		if ( mvaik_is_flagged( $post_id ) ) {
			echo '<span title="' . esc_attr__( 'Labeled as AI-generated', 'axolotl-ai-act-image-labeling' ) . '" style="color:#2271b1;font-weight:600;">&#10003; ' . esc_html__( 'AI', 'axolotl-ai-act-image-labeling' ) . '</span>';
		} else {
			echo '<span style="color:#ccc;">&mdash;</span>';
		}
	}

	public function on_delete( $post_id ) {
		MVAIK_Renderer::unburn( $post_id );
	}
}
