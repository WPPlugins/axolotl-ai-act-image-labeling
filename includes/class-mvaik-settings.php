<?php
/**
 * Backend-Einstellungsseite: persistente Tabs + durchgehend sichtbare Live-Vorschau.
 * Der „Premium-Funktionen"-Tab zeigt gesperrt das Schaufenster und – bei aktivem
 * Premium-Add-on – an derselben Stelle die echten Bedienelemente.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MVAIK_Settings {

	private static $instance = null;
	private $hook_suffix = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_head', array( $this, 'menu_icon_style' ) );
		add_action( 'admin_post_mvaik_reset_burned', array( $this, 'handle_reset_burned' ) );
	}

	public function add_page() {
		// Menü-Icon: weiße Axolotl-Kopf-Glyphe als PNG-Datei (per URL, NICHT als Data-URI –
		// esc_url würde data:image/png herausfiltern). Die Datei liegt in doppelter
		// Auflösung vor (60 × 34 px) und wird per CSS auf 30 × 17 px angezeigt.
		// WordPress blendet Bild-Icons im Ruhezustand auf 60 % ab – wie die grauen Dashicons.
		$icon = MVAIK_URL . 'assets/menu-icon.png';
		$this->hook_suffix = add_menu_page(
			__( 'AI Image Labeling', 'axolotl-ai-act-image-labeling' ),
			__( 'AI Image Labeling', 'axolotl-ai-act-image-labeling' ),
			'manage_options',
			'mvaik-settings',
			array( $this, 'render_page' ),
			$icon,
			58
		);
	}

	/**
	 * Größe & Ausrichtung des Menü-Icons an die übrigen WP-Menü-Icons angleichen
	 * (läuft auf allen Admin-Seiten, weil das Menü überall sichtbar ist).
	 */
	public function menu_icon_style() {
		echo '<style>#adminmenu #toplevel_page_mvaik-settings .wp-menu-image img{width:30px;height:17px;padding:8px 0 0;box-sizing:content-box;}</style>';
	}

	public function register() {
		register_setting( MVAIK_GROUP, MVAIK_OPTION, array( $this, 'sanitize' ) );
	}

	public function sanitize( $input ) {
		$out = mvaik_default_settings();

		if ( isset( $input['position'] ) && array_key_exists( $input['position'], mvaik_positions() ) ) {
			$out['position'] = $input['position'];
		}
		if ( isset( $input['size'] ) && array_key_exists( $input['size'], mvaik_sizes() ) ) {
			$out['size'] = $input['size'];
		}
		if ( isset( $input['mode'] ) && in_array( $input['mode'], array( 'overlay', 'burn' ), true ) ) {
			$out['mode'] = $input['mode'];
		}

		$this->flush_burned_cache();

		return $out;
	}

	public function enqueue( $hook ) {
		if ( $hook !== $this->hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'mvaik-admin', MVAIK_URL . 'assets/admin.css', array(), MVAIK_VERSION );
		wp_enqueue_style( 'mvaik-frontend', MVAIK_URL . 'assets/frontend.css', array( 'mvaik-admin' ), MVAIK_VERSION );
		wp_enqueue_script( 'mvaik-admin', MVAIK_URL . 'assets/admin.js', array(), MVAIK_VERSION, true );

		do_action( 'mvaik_settings_enqueue', $hook );
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s              = mvaik_get_settings();
		$positions      = mvaik_positions();
		$sizes          = mvaik_sizes();
		$reset_done     = isset( $_GET['mvaik_reset'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$premium_active = mvaik_is_premium_active();
		?>
		<div class="wrap mvaik-wrap">

			<div class="mvaik-header">
				<div class="mvaik-brand">
					<img class="mvaik-logo-img" src="<?php echo esc_url( MVAIK_URL . 'assets/axolotl.png' ); ?>" alt="" aria-hidden="true" />
					<div class="mvaik-brand-text">
						<h1><?php esc_html_e( 'AI Image Labeling', 'axolotl-ai-act-image-labeling' ); ?></h1>
						<p>
							<?php
							/* translators: %s: plugin version number */
							printf( esc_html__( 'by medienvirus · Version %s', 'axolotl-ai-act-image-labeling' ), esc_html( MVAIK_VERSION ) );
							?>
						</p>
					</div>
				</div>
			</div>

			<?php
			// WordPress verschiebt Admin-Hinweise standardmäßig direkt hinter die
			// erste Überschrift – das wäre mitten in unser Branding-Banner. Dieser
			// Marker sorgt dafür, dass alle Hinweise UNTERHALB des Banners landen.
			?>
			<hr class="wp-header-end" style="margin:0;border:0;height:0;" />

			<?php if ( $reset_done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Labeled copies are being regenerated.', 'axolotl-ai-act-image-labeling' ); ?></p></div>
			<?php endif; ?>

			<div class="mvaik-legal">
				<strong><?php esc_html_e( 'Note:', 'axolotl-ai-act-image-labeling' ); ?></strong>
				<?php
				esc_html_e(
					'Since 2 August 2026, the transparency obligations of the EU AI Act (Art. 50) require the labeling of AI-generated or AI-manipulated content. This plugin is a technical tool and does not constitute legal advice – whether and how you must label in a specific case is for you to determine, if necessary with qualified counsel.',
					'axolotl-ai-act-image-labeling'
				);
				?>
			</div>

			<?php if ( ! MVAIK_Renderer::gd_available() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The PHP image library GD is not available. Burning the label into the image will not work; the overlay mode remains available.', 'axolotl-ai-act-image-labeling' ); ?></p></div>
			<?php endif; ?>

			<nav class="mvaik-tabs" role="tablist">
				<button type="button" class="mvaik-tab is-active" data-mvaik-tab="basic" role="tab" aria-selected="true"><?php esc_html_e( 'Basic settings', 'axolotl-ai-act-image-labeling' ); ?></button>
				<button type="button" class="mvaik-tab <?php echo $premium_active ? 'mvaik-tab--on' : 'mvaik-tab--pro'; ?>" data-mvaik-tab="premium" role="tab" aria-selected="false">
					<?php if ( $premium_active ) : ?>
						<span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Premium features', 'axolotl-ai-act-image-labeling' ); ?>
					<?php else : ?>
						<span class="dashicons dashicons-lock"></span> <?php esc_html_e( 'Premium features', 'axolotl-ai-act-image-labeling' ); ?>
					<?php endif; ?>
				</button>
			</nav>

			<div class="mvaik-layout">

				<div class="mvaik-main">
					<form action="options.php" method="post">
						<?php settings_fields( MVAIK_GROUP ); ?>

						<div class="mvaik-tabpanel" data-mvaik-panel="basic">
							<div class="mvaik-card">
								<h2 class="mvaik-card-title"><?php esc_html_e( 'Labeling method', 'axolotl-ai-act-image-labeling' ); ?></h2>
								<div class="mvaik-choice">
									<label class="mvaik-option">
										<input type="radio" name="<?php echo esc_attr( MVAIK_OPTION ); ?>[mode]" value="overlay" <?php checked( $s['mode'], 'overlay' ); ?> />
										<span class="mvaik-option-body">
											<span class="mvaik-option-title"><?php esc_html_e( 'Show as overlay', 'axolotl-ai-act-image-labeling' ); ?></span>
											<span class="mvaik-option-desc"><?php esc_html_e( 'The file stays unchanged. The label is only placed over the image on display.', 'axolotl-ai-act-image-labeling' ); ?></span>
										</span>
									</label>
									<label class="mvaik-option">
										<input type="radio" name="<?php echo esc_attr( MVAIK_OPTION ); ?>[mode]" value="burn" <?php checked( $s['mode'], 'burn' ); ?> />
										<span class="mvaik-option-body">
											<span class="mvaik-option-title"><?php esc_html_e( 'Burn into the image', 'axolotl-ai-act-image-labeling' ); ?></span>
											<span class="mvaik-option-desc"><?php esc_html_e( 'The label is written permanently into a copy of the image file. The original is kept.', 'axolotl-ai-act-image-labeling' ); ?></span>
										</span>
									</label>
								</div>
								<p class="mvaik-hint"><?php esc_html_e( 'An overlay is purely visual and can be bypassed. Burning the label in is the more robust option.', 'axolotl-ai-act-image-labeling' ); ?></p>
							</div>

							<div class="mvaik-card">
								<h2 class="mvaik-card-title"><?php esc_html_e( 'Position', 'axolotl-ai-act-image-labeling' ); ?></h2>
								<div class="mvaik-corners">
									<?php foreach ( $positions as $key => $label ) : ?>
										<label class="mvaik-pill">
											<input type="radio" name="<?php echo esc_attr( MVAIK_OPTION ); ?>[position]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $s['position'], $key ); ?> />
											<span><?php echo esc_html( $label ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>

								<h2 class="mvaik-card-title" style="margin-top:22px;"><?php esc_html_e( 'Size', 'axolotl-ai-act-image-labeling' ); ?></h2>
								<div class="mvaik-corners">
									<?php foreach ( $sizes as $key => $label ) : ?>
										<label class="mvaik-pill">
											<input type="radio" name="<?php echo esc_attr( MVAIK_OPTION ); ?>[size]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $s['size'], $key ); ?> />
											<span><?php echo esc_html( $label ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</div>
						</div>

						<div class="mvaik-tabpanel" data-mvaik-panel="premium" hidden>
							<?php
							if ( $premium_active ) {
								/**
								 * Das Premium-Plugin rendert hier – an genau derselben Stelle wie
								 * das gesperrte Schaufenster – seine echten Bedienelemente.
								 */
								do_action( 'mvaik_settings_after_fields', $s );
							} else {
								$this->render_premium_showcase();
							}
							?>
						</div>

						<p class="submit mvaik-save"><?php submit_button( __( 'Save changes', 'axolotl-ai-act-image-labeling' ), 'primary', 'submit', false ); ?></p>
					</form>

					<div class="mvaik-tabpanel" data-mvaik-panel="basic">
						<div class="mvaik-card mvaik-card--muted">
							<h2 class="mvaik-card-title"><?php esc_html_e( 'Maintenance', 'axolotl-ai-act-image-labeling' ); ?></h2>
							<p class="mvaik-hint"><?php esc_html_e( 'After changes to appearance or position, embedded copies are regenerated automatically on the next load. You can force it manually here.', 'axolotl-ai-act-image-labeling' ); ?></p>
							<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
								<input type="hidden" name="action" value="mvaik_reset_burned" />
								<?php wp_nonce_field( 'mvaik_reset_burned' ); ?>
								<?php submit_button( __( 'Regenerate labeled copies', 'axolotl-ai-act-image-labeling' ), 'secondary', 'submit', false ); ?>
							</form>
						</div>
					</div>
				</div>

				<div class="mvaik-side">
					<div class="mvaik-card mvaik-preview-card">
						<h2 class="mvaik-card-title"><?php esc_html_e( 'Live preview', 'axolotl-ai-act-image-labeling' ); ?></h2>
						<div class="mvaik-preview">
							<div class="mvaik-preview-canvas">
								<span class="mvaik-badge mvaik-pos-<?php echo esc_attr( $s['position'] ); ?> mvaik-size-<?php echo esc_attr( $s['size'] ); ?>"><?php echo esc_html( mvaik_label_text() ); ?></span>
							</div>
						</div>
						<p class="mvaik-hint"><?php esc_html_e( 'Updates instantly on every change.', 'axolotl-ai-act-image-labeling' ); ?></p>
					</div>

					<?php if ( $premium_active ) : ?>
						<div class="mvaik-card mvaik-side-ok">
							<span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Premium is active – all features unlocked.', 'axolotl-ai-act-image-labeling' ); ?>
						</div>
					<?php else : ?>
						<div class="mvaik-card mvaik-side-cta">
							<span class="mvaik-badge-pro"><?php esc_html_e( 'PREMIUM', 'axolotl-ai-act-image-labeling' ); ?></span>
							<p><?php esc_html_e( 'More styling, compliant metadata and automation.', 'axolotl-ai-act-image-labeling' ); ?></p>
							<button type="button" class="button button-secondary mvaik-goto-pro" data-mvaik-tab="premium"><?php esc_html_e( 'View premium features', 'axolotl-ai-act-image-labeling' ); ?></button>
						</div>
					<?php endif; ?>
				</div>

			</div>
		</div>
		<?php
	}

	/**
	 * Premium-Vorstellung: reines Info-/Werbe-Schaufenster für das separate
	 * Premium-Add-on – ohne (gesperrte) Bedienelemente. Die eigentlichen Regler
	 * bringt ausschließlich das Add-on mit (siehe do_action( 'mvaik_settings_after_fields' )).
	 */
	private function render_premium_showcase() {
		$features = array(
			array(
				'icon'  => 'edit',
				'title' => __( 'Custom text & icon', 'axolotl-ai-act-image-labeling' ),
				'desc'  => __( 'Your own label text, an icon in front of it – or a completely custom label image.', 'axolotl-ai-act-image-labeling' ),
			),
			array(
				'icon'  => 'art',
				'title' => __( 'Colors, shape & size', 'axolotl-ai-act-image-labeling' ),
				'desc'  => __( 'Free choice of colors, rounded or pill shape, opacity and exact sizing.', 'axolotl-ai-act-image-labeling' ),
			),
			array(
				'icon'  => 'images-alt2',
				'title' => __( 'Watermark', 'axolotl-ai-act-image-labeling' ),
				'desc'  => __( 'A diagonal tiled watermark across the whole image, plus an optional invisible signal.', 'axolotl-ai-act-image-labeling' ),
			),
			array(
				'icon'  => 'shield',
				'title' => __( 'Metadata & compliance', 'axolotl-ai-act-image-labeling' ),
				'desc'  => __( 'Machine-readable IPTC/XMP "Digital Source Type" and automatic alt text.', 'axolotl-ai-act-image-labeling' ),
			),
			array(
				'icon'  => 'list-view',
				'title' => __( 'Workflow & audit', 'axolotl-ai-act-image-labeling' ),
				'desc'  => __( 'Bulk labeling right from the Media Library and a labeling log.', 'axolotl-ai-act-image-labeling' ),
			),
			array(
				'icon'  => 'update',
				'title' => __( 'Overwrite mode', 'axolotl-ai-act-image-labeling' ),
				'desc'  => __( 'Optionally burn the label into the original file instead of a copy.', 'axolotl-ai-act-image-labeling' ),
			),
		);
		?>
		<div class="mvaik-locked-intro">
			<div>
				<span class="mvaik-badge-pro"><?php esc_html_e( 'PREMIUM', 'axolotl-ai-act-image-labeling' ); ?></span>
				<h2><?php esc_html_e( 'What you get with Premium', 'axolotl-ai-act-image-labeling' ); ?></h2>
				<p><?php esc_html_e( 'Premium is a separate add-on. This free plugin stays fully usable on its own – Premium simply adds more styling, machine-readable metadata and automation.', 'axolotl-ai-act-image-labeling' ); ?></p>
			</div>
			<a class="button button-primary button-hero" href="<?php echo esc_url( $this->premium_mailto() ); ?>"><?php esc_html_e( 'Get Premium', 'axolotl-ai-act-image-labeling' ); ?></a>
		</div>

		<ul class="mvaik-pro-list">
			<?php foreach ( $features as $f ) : ?>
				<li>
					<span class="dashicons dashicons-<?php echo esc_attr( $f['icon'] ); ?>"></span>
					<span class="mvaik-pro-text">
						<strong><?php echo esc_html( $f['title'] ); ?></strong>
						<span><?php echo esc_html( $f['desc'] ); ?></span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private function premium_mailto() {
		$to      = 'info@medienvirus.de';
		$subject = __( 'Inquiry: AI Image Labeling Premium – pricing & process', 'axolotl-ai-act-image-labeling' );
		$body    = sprintf(
			/* translators: %s = website URL */
			__(
				"Hello medienvirus team,\n\nI'm using the free \"AI Image Labeling\" plugin and would like to upgrade to the Premium version.\n\nCould you let me know what the Premium version costs and how activation works?\n\nMy website: %s\n\nThank you and best regards",
				'axolotl-ai-act-image-labeling'
			),
			home_url()
		);

		$mailto = 'mailto:' . $to . '?subject=' . rawurlencode( $subject ) . '&body=' . rawurlencode( $body );

		return apply_filters( 'mvaik_premium_url', $mailto );
	}

	public function handle_reset_burned() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'axolotl-ai-act-image-labeling' ) );
		}
		check_admin_referer( 'mvaik_reset_burned' );

		$this->flush_burned_cache();

		wp_safe_redirect( add_query_arg( 'mvaik_reset', '1', admin_url( 'admin.php?page=mvaik-settings' ) ) );
		exit;
	}

	private function flush_burned_cache() {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_mvaik_burned_files', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		foreach ( $ids as $id ) {
			MVAIK_Renderer::unburn( $id );
		}
	}
}
