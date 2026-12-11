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

		$mode  = isset( $settings['display_mode'] ) ? (string) $settings['display_mode'] : 'all';
		$pages = isset( $settings['display_pages'] ) && is_array( $settings['display_pages'] ) ? array_map( 'absint', $settings['display_pages'] ) : array();

		if ( 'only' === $mode ) {
			if ( empty( $pages ) || ! in_array( (int) get_queried_object_id(), $pages, true ) ) {
				return false;
			}
		} elseif ( 'except' === $mode && in_array( (int) get_queried_object_id(), $pages, true ) ) {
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
	 * Current availability: online, away or outside business hours.
	 *
	 * @param array $settings Plugin settings.
	 * @return array With state and notice keys.
	 */
	private static function availability( $settings ) {
		$hours  = WPLC_Hours::is_open();
		$online = $hours && WPLC_Presence::is_online();

		if ( $online ) {
			return array(
				'state'  => 'online',
				'notice' => '',
			);
		}

		return array(
			'state'  => $hours ? 'away' : 'closed',
			'notice' => $hours ? (string) $settings['away_message'] : WPLC_Hours::closed_notice(),
		);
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

		$launcher = sanitize_hex_color( $settings['launcher_color'] );
		if ( ! $launcher ) {
			$launcher = $accent;
		}
		if ( $launcher ) {
			wp_add_inline_style( 'wplc-widget', '.wplc .wplc-launcher, .wplc .wplc-launcher:hover, .wplc .wplc-launcher:active, .wplc .wplc-launcher:focus, .wplc .wplc-launcher:focus-visible, .wplc--open .wplc-launcher{background:' . $launcher . ' !important;}' );
		}

		$icon_color = sanitize_hex_color( $settings['launcher_icon_color'] );
		if ( ! $icon_color ) {
			$icon_color = '#22c55e';
		}
		if ( $icon_color ) {
			wp_add_inline_style( 'wplc-widget', '.wplc{--wplc-launcher-ink:' . $icon_color . ';}' );
			wp_add_inline_style( 'wplc-widget', '.wplc .wplc-launcher, .wplc .wplc-launcher:hover, .wplc .wplc-launcher:active, .wplc .wplc-launcher:focus, .wplc .wplc-launcher:focus-visible, .wplc--open .wplc-launcher{color:' . $icon_color . ' !important;}' );
		}

		if ( isset( $settings['launcher_shape'] ) && 'rounded' === $settings['launcher_shape'] ) {
			wp_add_inline_style( 'wplc-widget', '.wplc .wplc-launcher{border-radius:18px !important;}' );
		} else {
			wp_add_inline_style( 'wplc-widget', '.wplc .wplc-launcher{border-radius:50% !important;}' );
		}

		$border_width = isset( $settings['launcher_border_width'] ) ? max( 0, min( 8, (int) $settings['launcher_border_width'] ) ) : 0;
		$border_color = isset( $settings['launcher_border_color'] ) ? sanitize_hex_color( $settings['launcher_border_color'] ) : '';
		$border_color = $border_color ? $border_color : '#ffffff';

		wp_add_inline_style( 'wplc-widget', '.wplc .wplc-launcher{border:' . $border_width . 'px solid ' . $border_color . ';}' );

		$hover_bg_base = $launcher ? $launcher : $accent;

		if ( ! empty( $settings['launcher_hover_enabled'] ) && ! empty( $settings['launcher_hover_color'] ) ) {
			$hover_color = sanitize_hex_color( $settings['launcher_hover_color'] );
			if ( $hover_color ) {
				wp_add_inline_style( 'wplc-widget', '.wplc .wplc-launcher:hover{background:' . $hover_color . ' !important;filter:none !important;}' );
			}
		} else {
			wp_add_inline_style( 'wplc-widget', '.wplc .wplc-launcher:hover{background:' . $hover_bg_base . ' !important;filter:brightness(0.88) !important;}' );
		}

		$icon_hover_color = sanitize_hex_color( $settings['launcher_icon_hover_color'] );
		if ( $icon_hover_color ) {
			wp_add_inline_style( 'wplc-widget', '.wplc .wplc-launcher:hover{color:' . $icon_hover_color . ' !important;}' );
		}

		$availability = self::availability( $settings );

		wp_localize_script(
			'wplc-widget',
			'WPLC_WIDGET',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'wplc_public' ),
				'pollEvery'    => (int) apply_filters( 'wplc_poll_interval', $settings['poll_interval'] ) * 1000,
				'state'        => $availability['state'],
				'ratingEnabled' => ! empty( $settings['rating_enabled'] ),
				'contactForm'  => ! empty( $settings['show_contact_form'] ),
				'require'      => array(
					'name'  => ! empty( $settings['require_name'] ),
					'last'  => ! empty( $settings['require_last_name'] ),
					'email' => ! empty( $settings['require_email'] ),
					'phone' => ! empty( $settings['require_phone'] ),
				),
				'i18n'         => array(
					'send'          => __( 'Send', 'wp-live-chat' ),
					'placeholder'   => __( 'Type your message…', 'wp-live-chat' ),
					'name'          => __( 'First name', 'wp-live-chat' ),
					'lastName'      => __( 'Last name', 'wp-live-chat' ),
					'email'         => __( 'Your email', 'wp-live-chat' ),
					'nameRequired'      => __( 'Enter your first name.', 'wp-live-chat' ),
					'lastRequired'      => __( 'Enter your last name.', 'wp-live-chat' ),
					'emailRequired'     => __( 'Enter your email address.', 'wp-live-chat' ),
					'emailInvalid'      => __( 'Enter a valid email address.', 'wp-live-chat' ),
					'phoneRequired'     => __( 'Enter your contact number.', 'wp-live-chat' ),
					'phoneInvalid'      => __( 'Enter a valid contact number.', 'wp-live-chat' ),
					'closed'        => __( 'This conversation is closed. Reload the page to start a new one.', 'wp-live-chat' ),
					'error'         => __( 'Message could not be sent. Please try again.', 'wp-live-chat' ),
					'online'        => __( 'Online now', 'wp-live-chat' ),
					'away'          => __( 'Away', 'wp-live-chat' ),
					'closedStatus'  => __( 'Closed', 'wp-live-chat' ),
					'typing'        => __( 'typing…', 'wp-live-chat' ),
					'rateTitle'     => __( 'How did we do?', 'wp-live-chat' ),
					'rateThanks'    => __( 'Thanks for the feedback!', 'wp-live-chat' ),
					'rateError'     => __( 'Your rating could not be saved.', 'wp-live-chat' ),
					'rateStars'     => array(
						/* translators: %d: number of stars */
						__( '1 star', 'wp-live-chat' ),
						__( '2 stars', 'wp-live-chat' ),
						__( '3 stars', 'wp-live-chat' ),
						__( '4 stars', 'wp-live-chat' ),
						__( '5 stars', 'wp-live-chat' ),
					),
				),
			)
		);
	}

	/**
	 * Launcher icon markup.
	 *
	 * @param string $name Icon key from WPLC_DB::launcher_icons().
	 * @param int    $size Pixel size of the icon.
	 * @return string
	 */
	public static function icon( $name, $size = 26 ) {
		$paths = array(
			'chat'     => '<path d="M4 5h16a2 2 0 012 2v9a2 2 0 01-2 2H9l-5 4V7a2 2 0 012-2z" fill="currentColor"/>',
			'headset'  => '<path d="M4 14v-2a8 8 0 0116 0v2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><rect x="2" y="13" width="4.5" height="7" rx="2" fill="currentColor"/><rect x="17.5" y="13" width="4.5" height="7" rx="2" fill="currentColor"/>',
			'question' => '<circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M9.4 9.4a2.7 2.7 0 114.6 1.8c-.7.7-1.9 1-2 2.3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="16.6" r="1.2" fill="currentColor"/>',
			'dots'     => '<path d="M4 5h16a2 2 0 012 2v9a2 2 0 01-2 2H9l-5 4V7a2 2 0 012-2z" fill="none" stroke="currentColor" stroke-width="1.9"/><circle cx="8.8" cy="11.6" r="1.3" fill="currentColor"/><circle cx="12.6" cy="11.6" r="1.3" fill="currentColor"/><circle cx="16.4" cy="11.6" r="1.3" fill="currentColor"/>',
			'envelope' => '<rect x="3" y="5.5" width="18" height="13" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3.8 7l8.2 5.6L20.2 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			'phone'    => '<path d="M6.5 3h2.4l1.7 4.1-2 1.4a12.4 12.4 0 006.4 6.4l1.4-2L20.5 15v2.4A2.6 2.6 0 0117.9 20 14.9 14.9 0 014 6.6 2.6 2.6 0 016.5 3z" fill="currentColor"/>',
			'sparkle'  => '<path d="M11 3l1.9 5.1L18 10l-5.1 1.9L11 17l-1.9-5.1L4 10l5.1-1.9z" fill="currentColor"/><path d="M17.6 14.4l.9 2.2 2.2.9-2.2.9-.9 2.2-.9-2.2-2.2-.9 2.2-.9z" fill="currentColor"/>',
			'heart'    => '<path d="M12 20.3l-1.4-1.3C5.6 14.7 2 11.4 2 7.9A4.4 4.4 0 016.4 3.5c1.7 0 3.3.8 4.3 2.1a5.4 5.4 0 014.3-2.1A4.4 4.4 0 0119.4 7.9c0 3.5-3.6 6.8-8.6 11.1z" fill="currentColor"/>',
		);

		$path = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['chat'];
		$size = max( 12, min( 64, (int) $size ) );

		return '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" aria-hidden="true" focusable="false">' . $path . '</svg>';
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

		$settings      = WPLC_DB::get_settings();
		$availability  = self::availability( $settings );
		$online        = 'online' === $availability['state'];
		$show_contact  = ! empty( $settings['show_contact_form'] );
		$require_name  = ! empty( $settings['require_name'] );
		$require_last  = ! empty( $settings['require_last_name'] );
		$require_email = ! empty( $settings['require_email'] );
		$require_phone = ! empty( $settings['require_phone'] );
		$notice       = trim( (string) $availability['notice'] );
		$classes      = 'wplc wplc--' . ( 'left' === $settings['position'] ? 'left' : 'right' );
		$status_text  = $online
			? __( 'Online now', 'wp-live-chat' )
			: ( 'closed' === $availability['state'] ? __( 'Closed', 'wp-live-chat' ) : __( 'Away', 'wp-live-chat' ) );
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" id="wplc-root" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wplc_public' ) ); ?>" data-poll="<?php echo (int) apply_filters( 'wplc_poll_interval', $settings['poll_interval'] ) * 1000; ?>" data-email="<?php echo ! empty( $settings['collect_email'] ) ? '1' : '0'; ?>" data-state="<?php echo esc_attr( $availability['state'] ); ?>" data-rating="<?php echo ! empty( $settings['rating_enabled'] ) ? '1' : '0'; ?>" data-contact="<?php echo $show_contact ? '1' : '0'; ?>" data-require-name="<?php echo $require_name ? '1' : '0'; ?>" data-require-last="<?php echo $require_last ? '1' : '0'; ?>" data-require-email="<?php echo $require_email ? '1' : '0'; ?>" data-require-phone="<?php echo $require_phone ? '1' : '0'; ?>">
			<div class="wplc-panel" id="wplc-panel" role="dialog" aria-modal="false" aria-labelledby="wplc-title">
				<div class="wplc-header">
					<span class="wplc-avatar" aria-hidden="true"><?php echo esc_html( mb_substr( $settings['widget_title'], 0, 1 ) ); ?></span>
					<div class="wplc-header-text">
						<strong id="wplc-title"><?php echo esc_html( $settings['widget_title'] ); ?></strong>
						<span class="wplc-presence <?php echo $online ? 'is-online' : 'is-offline'; ?>" id="wplc-presence">
							<span class="wplc-dot" aria-hidden="true"></span>
							<span class="wplc-presence-text"><?php echo esc_html( $status_text ); ?></span>
						</span>
					</div>
					<button type="button" class="wplc-close" id="wplc-close" aria-label="<?php esc_attr_e( 'Close chat', 'wp-live-chat' ); ?>">
						<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
					</button>
				</div>

				<p class="wplc-away" id="wplc-notice"<?php echo ( $online || '' === $notice ) ? ' hidden' : ''; ?>><?php echo esc_html( $notice ); ?></p>

				<?php if ( $show_contact ) : ?>
				<form class="wplc-contact" id="wplc-contact" novalidate>
					<p class="wplc-contact-title"><?php esc_html_e( 'Before we start', 'wp-live-chat' ); ?></p>
					<p class="wplc-contact-hint"><?php echo esc_html( (string) $settings['contact_intro'] ); ?></p>
					<div class="wplc-fields">
						<label class="screen-reader-text" for="wplc-contact-name"><?php esc_html_e( 'First name', 'wp-live-chat' ); ?></label>
						<input type="text" id="wplc-contact-name" class="wplc-input-text" maxlength="100" placeholder="<?php esc_attr_e( 'First name', 'wp-live-chat' ); ?>" autocomplete="given-name"<?php echo $require_name ? ' required' : ''; ?>>
						<label class="screen-reader-text" for="wplc-contact-last"><?php esc_html_e( 'Last name', 'wp-live-chat' ); ?></label>
						<input type="text" id="wplc-contact-last" class="wplc-input-text" maxlength="100" placeholder="<?php esc_attr_e( 'Last name', 'wp-live-chat' ); ?>" autocomplete="family-name"<?php echo $require_last ? ' required' : ''; ?>>
					</div>
					<label class="screen-reader-text" for="wplc-contact-email"><?php esc_html_e( 'Your email', 'wp-live-chat' ); ?></label>
					<input type="email" id="wplc-contact-email" class="wplc-input-text" maxlength="190" placeholder="<?php esc_attr_e( 'Your email', 'wp-live-chat' ); ?>" autocomplete="email"<?php echo $require_email ? ' required' : ''; ?>>
					<label class="screen-reader-text" for="wplc-contact-phone"><?php esc_html_e( 'Contact number', 'wp-live-chat' ); ?></label>
					<input type="tel" id="wplc-contact-phone" class="wplc-input-text" maxlength="40" placeholder="<?php esc_attr_e( 'Contact number', 'wp-live-chat' ); ?>" autocomplete="tel"<?php echo $require_phone ? ' required' : ''; ?>>
					<p class="wplc-error" id="wplc-contact-error" hidden></p>
					<button type="submit" class="wplc-start" id="wplc-start"><?php esc_html_e( 'Start chat', 'wp-live-chat' ); ?></button>
				</form>
				<?php endif; ?>

				<div class="wplc-messages" id="wplc-messages" role="log" aria-live="polite" hidden></div>

				<p class="wplc-typing" id="wplc-typing" hidden>
					<span class="wplc-typing-dots" aria-hidden="true"><span></span><span></span><span></span></span>
					<span class="wplc-typing-text"><?php esc_html_e( 'typing…', 'wp-live-chat' ); ?></span>
				</p>

				<div class="wplc-rating" id="wplc-rating" hidden>
					<p class="wplc-rating-title"><?php esc_html_e( 'How did we do?', 'wp-live-chat' ); ?></p>
					<div class="wplc-stars" role="group" aria-label="<?php esc_attr_e( 'Rate this conversation', 'wp-live-chat' ); ?>">
						<?php for ( $star = 1; $star <= 5; $star++ ) : ?>
							<button type="button" class="wplc-star" data-value="<?php echo (int) $star; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: number of stars */ _n( '%d star', '%d stars', $star, 'wp-live-chat' ), $star ) ); ?>">★</button>
						<?php endfor; ?>
					</div>
					<p class="wplc-rating-thanks" id="wplc-rating-thanks" hidden><?php esc_html_e( 'Thanks for the feedback!', 'wp-live-chat' ); ?></p>
				</div>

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
					<button type="button" class="wplc-start wplc-new-chat" id="wplc-new-chat" hidden><?php esc_html_e( 'Start a new chat', 'wp-live-chat' ); ?></button>
				</form>
			</div>

			<button type="button" class="wplc-launcher" id="wplc-launcher" aria-expanded="false" aria-controls="wplc-panel" data-hover-bg="<?php echo esc_attr( ( ! empty( $settings['launcher_hover_enabled'] ) && ! empty( $settings['launcher_hover_color'] ) ) ? sanitize_hex_color( $settings['launcher_hover_color'] ) : ( sanitize_hex_color( $settings['launcher_color'] ) ? sanitize_hex_color( $settings['launcher_color'] ) : sanitize_hex_color( $settings['accent_color'] ) ) ); ?>" data-hover-ink="<?php echo esc_attr( sanitize_hex_color( $settings['launcher_icon_hover_color'] ) ? sanitize_hex_color( $settings['launcher_icon_hover_color'] ) : sanitize_hex_color( $settings['launcher_icon_color'] ) ); ?>" data-hover-custom="<?php echo ( ! empty( $settings['launcher_hover_enabled'] ) && ! empty( $settings['launcher_hover_color'] ) ) ? '1' : '0'; ?>">
				<span class="wplc-icon-open" aria-hidden="true">
					<?php echo self::icon( $settings['launcher_icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static, trusted SVG. ?>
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
