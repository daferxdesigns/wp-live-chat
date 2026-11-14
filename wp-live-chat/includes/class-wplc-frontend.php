<?php
/**
 * Front-end widget: assets and markup.
 *
 * @package WP_Live_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPLC_Frontend
 */
class WPLC_Frontend {

	/**
	 * Hook the widget into the site.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		// Priority 5: print the markup before wp_print_footer_scripts (20) so the
		// widget script always finds it. widget.js also waits for the DOM.
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 5 );
	}

	/**
	 * Whether the widget should appear on this request.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = WPLC_DB::get_settings();

		if ( empty( $settings['enabled'] ) || is_admin() || is_feed() || is_robots() ) {
			return false;
		}

		// An expired or missing serial hides the widget entirely.
		if ( ! WPLC_License::is_valid() ) {
			return false;
		}

		/**
		 * Filter whether the chat widget is printed for the current request.
		 *
		 * @param bool $enabled Display flag.
		 */
		return (bool) apply_filters( 'wplc_should_display', true );
	}

	/**
	 * Enqueue widget styles, script and settings.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! self::is_enabled() ) {
			return;
		}

		$settings = WPLC_DB::get_settings();

		wp_enqueue_style( 'wplc-widget', WPLC_URL . 'assets/css/widget.css', array(), WPLC_VERSION );
		wp_enqueue_script( 'wplc-widget', WPLC_URL . 'assets/js/widget.js', array(), WPLC_VERSION, true );

		$accent = sanitize_hex_color( $settings['accent_color'] );
		if ( $accent ) {
			wp_add_inline_style( 'wplc-widget', '.wplc{--wplc-accent:' . $accent . ';}' );
		}

		wp_localize_script(
			'wplc-widget',
			'WPLC_WIDGET',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'wplc_public' ),
				'pollEvery'    => (int) apply_filters( 'wplc_poll_interval', $settings['poll_interval'] ) * 1000,
				'i18n'         => array(
					'send'          => __( 'Send', 'wp-live-chat' ),
					'placeholder'   => __( 'Type your message…', 'wp-live-chat' ),
					'name'          => __( 'Your name', 'wp-live-chat' ),
					'email'         => __( 'Your email', 'wp-live-chat' ),
					'emailRequired' => __( 'Enter your email address.', 'wp-live-chat' ),
					'phoneRequired' => __( 'Enter your contact number.', 'wp-live-chat' ),
					'closed'        => __( 'This conversation is closed. Reload the page to start a new one.', 'wp-live-chat' ),
					'error'         => __( 'Message could not be sent. Please try again.', 'wp-live-chat' ),
					'online'        => __( 'Online now', 'wp-live-chat' ),
					'away'          => __( 'Away', 'wp-live-chat' ),
				),
			)
		);
	}

	/**
	 * Print the widget markup in the footer.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! self::is_enabled() ) {
			return;
		}

		$settings = WPLC_DB::get_settings();
		$online   = WPLC_Presence::is_online();
		$away     = trim( (string) $settings['away_message'] );
		$classes  = 'wplc wplc--' . ( 'left' === $settings['position'] ? 'left' : 'right' );
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" id="wplc-root" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wplc_public' ) ); ?>" data-poll="<?php echo (int) apply_filters( 'wplc_poll_interval', $settings['poll_interval'] ) * 1000; ?>" data-email="<?php echo ! empty( $settings['collect_email'] ) ? '1' : '0'; ?>">
			<div class="wplc-panel" id="wplc-panel" role="dialog" aria-modal="false" aria-labelledby="wplc-title">
				<div class="wplc-header">
					<span class="wplc-avatar" aria-hidden="true"><?php echo esc_html( mb_substr( $settings['widget_title'], 0, 1 ) ); ?></span>
					<div class="wplc-header-text">
						<strong id="wplc-title"><?php echo esc_html( $settings['widget_title'] ); ?></strong>
						<span class="wplc-presence <?php echo $online ? 'is-online' : 'is-offline'; ?>" id="wplc-presence">
							<span class="wplc-dot" aria-hidden="true"></span>
							<span class="wplc-presence-text"><?php echo esc_html( $online ? __( 'Online now', 'wp-live-chat' ) : __( 'Away', 'wp-live-chat' ) ); ?></span>
						</span>
					</div>
					<button type="button" class="wplc-close" id="wplc-close" aria-label="<?php esc_attr_e( 'Close chat', 'wp-live-chat' ); ?>">
						<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
					</button>
				</div>

				<?php if ( '' !== $away ) : ?>
					<p class="wplc-away" id="wplc-away"<?php echo $online ? ' hidden' : ''; ?>><?php echo esc_html( $away ); ?></p>
				<?php endif; ?>

				<form class="wplc-contact" id="wplc-contact" novalidate>
					<p class="wplc-contact-title"><?php esc_html_e( 'Before we start', 'wp-live-chat' ); ?></p>
					<p class="wplc-contact-hint"><?php esc_html_e( 'Please share your email address and contact number so we can reply.', 'wp-live-chat' ); ?></p>
					<label class="screen-reader-text" for="wplc-contact-name"><?php esc_html_e( 'Your name', 'wp-live-chat' ); ?></label>
					<input type="text" id="wplc-contact-name" class="wplc-input-text" maxlength="100" placeholder="<?php esc_attr_e( 'Your name (optional)', 'wp-live-chat' ); ?>" autocomplete="name">
					<label class="screen-reader-text" for="wplc-contact-email"><?php esc_html_e( 'Your email', 'wp-live-chat' ); ?></label>
					<input type="email" id="wplc-contact-email" class="wplc-input-text" maxlength="190" placeholder="<?php esc_attr_e( 'Your email', 'wp-live-chat' ); ?>" autocomplete="email" required>
					<label class="screen-reader-text" for="wplc-contact-phone"><?php esc_html_e( 'Contact number', 'wp-live-chat' ); ?></label>
					<input type="tel" id="wplc-contact-phone" class="wplc-input-text" maxlength="40" placeholder="<?php esc_attr_e( 'Contact number', 'wp-live-chat' ); ?>" autocomplete="tel" required>
					<p class="wplc-error" id="wplc-contact-error" hidden></p>
					<button type="submit" class="wplc-start" id="wplc-start"><?php esc_html_e( 'Start chat', 'wp-live-chat' ); ?></button>
				</form>

				<div class="wplc-messages" id="wplc-messages" role="log" aria-live="polite" hidden></div>

				<form class="wplc-form" id="wplc-form" novalidate hidden>
					<div class="wplc-composer">
						<label class="screen-reader-text" for="wplc-input"><?php esc_html_e( 'Message', 'wp-live-chat' ); ?></label>
						<textarea id="wplc-input" class="wplc-input" rows="1" maxlength="2000" placeholder="<?php esc_attr_e( 'Type your message…', 'wp-live-chat' ); ?>"></textarea>
						<button type="submit" class="wplc-send" id="wplc-send" aria-label="<?php esc_attr_e( 'Send message', 'wp-live-chat' ); ?>">
							<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M4 12l16-8-6 8 6 8z" fill="currentColor"/></svg>
						</button>
					</div>

					<p class="wplc-error" id="wplc-error" hidden></p>
					<p class="wplc-closed" id="wplc-closed" hidden><?php esc_html_e( 'This conversation is closed.', 'wp-live-chat' ); ?></p>
				</form>
			</div>

			<button type="button" class="wplc-launcher" id="wplc-launcher" aria-expanded="false" aria-controls="wplc-panel">
				<span class="wplc-icon-open" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="26" height="26" focusable="false"><path d="M4 5h16a2 2 0 012 2v9a2 2 0 01-2 2H9l-5 4V7a2 2 0 012-2z" fill="currentColor"/></svg>
				</span>
				<span class="wplc-icon-close" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="24" height="24" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
				</span>
				<span class="wplc-badge" id="wplc-badge" hidden>0</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Open live chat', 'wp-live-chat' ); ?></span>
			</button>
		</div>
		<?php
	}
}
