<?php
/**
 * Admin menu, dashboard and settings screen.
 *
 * @package WP_Live_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPLC_Admin
 */
class WPLC_Admin {

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_capability' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'license_notice' ) );
		add_action( 'admin_post_wplc_license', array( __CLASS__, 'handle_license' ) );
	}

	/**
	 * Make sure administrators can reach the dashboard.
	 *
	 * @return void
	 */
	public static function ensure_capability() {
		$role = get_role( 'administrator' );

		if ( $role && ! $role->has_cap( 'wplc_manage_chats' ) ) {
			$role->add_cap( 'wplc_manage_chats' );
		}
	}

	/**
	 * Number of unread visitor messages.
	 *
	 * @return int
	 */
	private static function unread_count() {
		return WPLC_DB::unread_count();
	}

	/**
	 * Add the menu and settings page.
	 *
	 * @return void
	 */
	public static function menu() {
		$unread = self::unread_count();
		$label  = __( 'Live Chat', 'wp-live-chat' );

		if ( $unread > 0 ) {
			$label .= ' <span class="update-plugins count-' . (int) $unread . '"><span class="plugin-count">' . esc_html( number_format_i18n( $unread ) ) . '</span></span>';
		}

		add_menu_page(
			__( 'Live Chat', 'wp-live-chat' ),
			$label,
			'wplc_manage_chats',
			'wplc-chats',
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-format-chat',
			26
		);

		add_submenu_page(
			'wplc-chats',
			__( 'Conversations', 'wp-live-chat' ),
			__( 'Conversations', 'wp-live-chat' ),
			'wplc_manage_chats',
			'wplc-chats',
			array( __CLASS__, 'render_dashboard' )
		);

		add_submenu_page(
			'wplc-chats',
			__( 'Live Chat settings', 'wp-live-chat' ),
			__( 'Settings', 'wp-live-chat' ),
			'manage_options',
			'wplc-settings',
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * Load dashboard assets on the plugin screens only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 'wplc-chats' !== $page ) {
			return;
		}

		// Opening the dashboard counts as presence, even before the first heartbeat.
		WPLC_Presence::record();

		wp_enqueue_style( 'wplc-admin', WPLC_URL . 'assets/css/admin.css', array(), WPLC_VERSION );
		wp_enqueue_script( 'wplc-admin', WPLC_URL . 'assets/js/admin.js', array(), WPLC_VERSION, true );

		wp_localize_script(
			'wplc-admin',
			'WPLC_ADMIN',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wplc_admin' ),
				'pollEvery' => 5000,
				'i18n'      => array(
					'error'            => __( 'Something went wrong. Please try again.', 'wp-live-chat' ),
					'select'           => __( 'Select a conversation to start replying.', 'wp-live-chat' ),
					'empty'            => __( 'No conversations yet.', 'wp-live-chat' ),
					'close'            => __( 'Close conversation', 'wp-live-chat' ),
					'reopen'           => __( 'Reopen conversation', 'wp-live-chat' ),
					'guest'            => __( 'Guest', 'wp-live-chat' ),
					'closed'           => __( 'Closed', 'wp-live-chat' ),
					'you'              => __( 'You', 'wp-live-chat' ),
					'visitor'          => __( 'Visitor', 'wp-live-chat' ),
					'presenceOn'       => __( 'Online — visitors see the chat as live', 'wp-live-chat' ),
					'presenceAgents'   => __( '%s agents online', 'wp-live-chat' ),
					'presenceOffline'  => __( 'Offline — visitors see the away message', 'wp-live-chat' ),
					'presenceChecking' => __( 'Checking chat status…', 'wp-live-chat' ),
				),
			)
		);
	}

	/**
	 * Register the settings option and its sanitizer.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'wplc_settings_group',
			'wplc_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => WPLC_DB::default_settings(),
			)
		);
	}

	/**
	 * Sanitize the submitted settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$defaults = WPLC_DB::default_settings();
		$input    = is_array( $input ) ? $input : array();
		$output   = array();

		$output['enabled']       = empty( $input['enabled'] ) ? 0 : 1;
		$output['collect_email'] = empty( $input['collect_email'] ) ? 0 : 1;
		$output['delete_data']   = empty( $input['delete_data'] ) ? 0 : 1;

		$output['widget_title'] = isset( $input['widget_title'] ) ? sanitize_text_field( $input['widget_title'] ) : '';
		if ( '' === $output['widget_title'] ) {
			$output['widget_title'] = $defaults['widget_title'];
		}

		$output['greeting']     = isset( $input['greeting'] ) ? sanitize_textarea_field( $input['greeting'] ) : '';
		$output['away_message'] = isset( $input['away_message'] ) ? sanitize_textarea_field( $input['away_message'] ) : '';

		$color                  = isset( $input['accent_color'] ) ? sanitize_hex_color( $input['accent_color'] ) : '';
		$output['accent_color'] = $color ? $color : $defaults['accent_color'];

		$output['position'] = ( isset( $input['position'] ) && 'left' === $input['position'] ) ? 'left' : 'right';

		$output['poll_interval'] = isset( $input['poll_interval'] )
			? max( 2, min( 30, absint( $input['poll_interval'] ) ) )
			: $defaults['poll_interval'];

		return $output;
	}

	/**
	 * Agent dashboard screen.
	 *
	 * @return void
	 */
	public static function render_dashboard() {
		if ( ! current_user_can( 'wplc_manage_chats' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view chats.', 'wp-live-chat' ) );
		}

		$unread = self::unread_count();
		?>
		<div class="wrap wplc-admin">
			<h1 class="wplc-admin-title">
				<?php esc_html_e( 'Live Chat', 'wp-live-chat' ); ?>
				<?php if ( $unread > 0 ) : ?>
					<span class="wplc-pill">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of unread messages. */
								_n( '%s unread message', '%s unread messages', $unread, 'wp-live-chat' ),
								number_format_i18n( $unread )
							)
						);
						?>
					</span>
				<?php endif; ?>
			</h1>

			<div class="wplc-toolbar">
				<div class="wplc-filters">
					<button type="button" class="wplc-filter is-active" data-status="all"><?php esc_html_e( 'All', 'wp-live-chat' ); ?></button>
					<button type="button" class="wplc-filter" data-status="open"><?php esc_html_e( 'Open', 'wp-live-chat' ); ?></button>
					<button type="button" class="wplc-filter" data-status="closed"><?php esc_html_e( 'Closed', 'wp-live-chat' ); ?></button>
				</div>
				<span class="wplc-agent-status is-offline" id="wplc-agent-status">
					<span class="wplc-dot" aria-hidden="true"></span>
					<span id="wplc-agent-status-text"><?php esc_html_e( 'Checking chat status…', 'wp-live-chat' ); ?></span>
				</span>
				<label class="screen-reader-text" for="wplc-search"><?php esc_html_e( 'Search conversations', 'wp-live-chat' ); ?></label>
				<input type="search" id="wplc-search" class="wplc-search" placeholder="<?php esc_attr_e( 'Search name or email', 'wp-live-chat' ); ?>">
			</div>

			<div class="wplc-layout">
				<aside class="wplc-threads" aria-label="<?php esc_attr_e( 'Conversations', 'wp-live-chat' ); ?>">
					<div class="wplc-thread-list" id="wplc-thread-list"></div>
					<p class="wplc-empty" id="wplc-thread-empty"><?php esc_html_e( 'No conversations yet.', 'wp-live-chat' ); ?></p>
				</aside>

				<section class="wplc-chat" aria-label="<?php esc_attr_e( 'Conversation', 'wp-live-chat' ); ?>">
					<div class="wplc-chat-empty" id="wplc-chat-empty">
						<svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true" focusable="false"><path d="M4 5h16a2 2 0 012 2v9a2 2 0 01-2 2H9l-5 4V7a2 2 0 012-2z" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
						<p><?php esc_html_e( 'Select a conversation to start replying.', 'wp-live-chat' ); ?></p>
					</div>

					<div class="wplc-chat-body" id="wplc-chat-body" hidden>
						<header class="wplc-chat-head">
							<div class="wplc-chat-who">
								<strong id="wplc-chat-name"></strong>
								<span class="wplc-chat-meta" id="wplc-chat-meta"></span>
							</div>
							<button type="button" class="button" id="wplc-toggle-status" disabled></button>
						</header>

						<div class="wplc-thread-messages" id="wplc-messages" role="log" aria-live="polite"></div>

						<form class="wplc-reply" id="wplc-reply">
							<label class="screen-reader-text" for="wplc-reply-input"><?php esc_html_e( 'Reply', 'wp-live-chat' ); ?></label>
							<textarea id="wplc-reply-input" rows="2" maxlength="2000" placeholder="<?php esc_attr_e( 'Type a reply and press Enter…', 'wp-live-chat' ); ?>"></textarea>
							<div class="wplc-reply-actions">
								<button type="submit" class="button button-primary" id="wplc-send-reply"><?php esc_html_e( 'Send reply', 'wp-live-chat' ); ?></button>
							</div>
						</form>
					</div>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Settings screen.
	 *
	 * @return void
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'wp-live-chat' ) );
		}

		$settings = WPLC_DB::get_settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Live Chat settings', 'wp-live-chat' ); ?></h1>

			<?php self::license_box(); ?>

			<form action="options.php" method="post">
				<?php settings_fields( 'wplc_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Widget', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[enabled]" value="0">
								<input type="checkbox" name="wplc_settings[enabled]" value="1" <?php checked( 1, $settings['enabled'] ); ?>>
								<?php esc_html_e( 'Show the chat widget on the site', 'wp-live-chat' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-widget-title"><?php esc_html_e( 'Widget title', 'wp-live-chat' ); ?></label></th>
						<td>
							<input type="text" id="wplc-widget-title" class="regular-text" name="wplc_settings[widget_title]" value="<?php echo esc_attr( $settings['widget_title'] ); ?>" maxlength="80">
							<p class="description"><?php esc_html_e( 'Shown in the widget header.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-greeting"><?php esc_html_e( 'Greeting message', 'wp-live-chat' ); ?></label></th>
						<td>
							<textarea id="wplc-greeting" class="large-text" rows="3" name="wplc_settings[greeting]"><?php echo esc_textarea( $settings['greeting'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Automatically sent when a visitor starts a new conversation. Leave empty for no greeting.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-away"><?php esc_html_e( 'Away message', 'wp-live-chat' ); ?></label></th>
						<td>
							<textarea id="wplc-away" class="large-text" rows="3" name="wplc_settings[away_message]"><?php echo esc_textarea( $settings['away_message'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Shown in the widget while no agent has the Conversations screen open. Leave it empty to show only the status.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-accent"><?php esc_html_e( 'Accent colour', 'wp-live-chat' ); ?></label></th>
						<td>
							<input type="color" id="wplc-accent" name="wplc_settings[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>">
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-position"><?php esc_html_e( 'Launcher position', 'wp-live-chat' ); ?></label></th>
						<td>
							<select id="wplc-position" name="wplc_settings[position]">
								<option value="right" <?php selected( 'right', $settings['position'] ); ?>><?php esc_html_e( 'Bottom right', 'wp-live-chat' ); ?></option>
								<option value="left" <?php selected( 'left', $settings['position'] ); ?>><?php esc_html_e( 'Bottom left', 'wp-live-chat' ); ?></option>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Visitor details', 'wp-live-chat' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Visitors must enter their email address and contact number before a conversation starts. The name stays optional, and all details are stored with the conversation.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-poll"><?php esc_html_e( 'Refresh interval', 'wp-live-chat' ); ?></label></th>
						<td>
							<input type="number" id="wplc-poll" min="2" max="30" step="1" name="wplc_settings[poll_interval]" value="<?php echo esc_attr( $settings['poll_interval'] ); ?>">
							<?php esc_html_e( 'seconds', 'wp-live-chat' ); ?>
							<p class="description"><?php esc_html_e( 'How often open chats check for new messages. Lower values feel faster but add server load.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[delete_data]" value="0">
								<input type="checkbox" name="wplc_settings[delete_data]" value="1" <?php checked( 1, $settings['delete_data'] ); ?>>
								<?php esc_html_e( 'Delete all conversations and settings when the plugin is deleted', 'wp-live-chat' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Licence panel on the settings screen.
	 *
	 * @return void
	 */
	private static function license_box() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$serial  = WPLC_License::serial();
		$valid   = WPLC_License::is_valid();
		$expires = WPLC_License::expires();
		$days    = WPLC_License::days_left();
		$notice  = isset( $_GET['wplc_license_notice'] ) ? sanitize_key( wp_unslash( $_GET['wplc_license_notice'] ) ) : '';
		?>
		<div class="card wplc-license">
			<h2><?php esc_html_e( 'License', 'wp-live-chat' ); ?></h2>

			<?php if ( 'activated' === $notice ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Serial number activated. Thank you!', 'wp-live-chat' ); ?></p></div>
			<?php elseif ( 'invalid' === $notice ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'That serial number is not valid. Check it and try again.', 'wp-live-chat' ); ?></p></div>
			<?php elseif ( 'expired' === $notice ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'That serial number has expired. Use a current one.', 'wp-live-chat' ); ?></p></div>
			<?php elseif ( 'removed' === $notice ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Serial number removed from this site.', 'wp-live-chat' ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php if ( $valid ) : ?>
					<span class="wplc-license-state is-active"><?php esc_html_e( 'Active', 'wp-live-chat' ); ?></span>
					<?php
					printf(
						/* translators: 1: serial number, 2: expiry date, 3: days remaining */
						esc_html__( '%1$s expires on %2$s — %3$s days left.', 'wp-live-chat' ),
						'<code>' . esc_html( WPLC_License::format( $serial ) ) . '</code>',
						esc_html( wp_date( (string) get_option( 'date_format' ), $expires ) ),
						esc_html( number_format_i18n( $days ) )
					);
					?>
				<?php elseif ( '' !== $serial ) : ?>
					<span class="wplc-license-state is-expired"><?php esc_html_e( 'Expired', 'wp-live-chat' ); ?></span>
					<?php
					printf(
						/* translators: %s: expiry date */
						esc_html__( 'The serial number expired on %s. The widget stays hidden until you activate a new one.', 'wp-live-chat' ),
						esc_html( wp_date( (string) get_option( 'date_format' ), $expires ) )
					);
					?>
				<?php else : ?>
					<span class="wplc-license-state is-empty"><?php esc_html_e( 'Not activated', 'wp-live-chat' ); ?></span>
					<?php esc_html_e( 'Enter the serial number you received to switch the widget on.', 'wp-live-chat' ); ?>
				<?php endif; ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wplc_license">
				<?php wp_nonce_field( 'wplc_license' ); ?>
				<p>
					<label class="screen-reader-text" for="wplc-serial"><?php esc_html_e( 'Serial number', 'wp-live-chat' ); ?></label>
					<input type="text" id="wplc-serial" class="regular-text" name="wplc_serial" placeholder="WPLC-XXXXX-XXXXX-XXXXX-XXXXX" autocomplete="off" spellcheck="false">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Activate', 'wp-live-chat' ); ?></button>
					<?php if ( '' !== $serial ) : ?>
						<button type="submit" class="button-link wplc-license-remove" name="wplc_remove" value="1"><?php esc_html_e( 'Remove serial', 'wp-live-chat' ); ?></button>
					<?php endif; ?>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Activate or remove a serial number.
	 *
	 * @return void
	 */
	public static function handle_license() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wp-live-chat' ) );
		}

		check_admin_referer( 'wplc_license' );

		if ( isset( $_POST['wplc_remove'] ) ) {
			WPLC_License::deactivate();
			$notice = 'removed';
		} else {
			$serial = isset( $_POST['wplc_serial'] ) ? sanitize_text_field( wp_unslash( $_POST['wplc_serial'] ) ) : '';
			$result = WPLC_License::activate( $serial );

			if ( is_wp_error( $result ) ) {
				$notice = 'wplc_license_expired' === $result->get_error_code() ? 'expired' : 'invalid';
			} else {
				$notice = 'activated';
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                => 'wplc-settings',
					'wplc_license_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Warn every administrator while the plugin is unlicensed.
	 *
	 * @return void
	 */
	public static function license_notice() {
		if ( ! current_user_can( 'manage_options' ) || WPLC_License::is_valid() ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 'wplc-settings' === $page ) {
			return;
		}

		$serial = WPLC_License::serial();
		$url    = add_query_arg( 'page', 'wplc-settings', admin_url( 'admin.php' ) );

		if ( '' === $serial ) {
			$message = __( 'Live Chat is not activated yet. The widget stays hidden until you enter a serial number.', 'wp-live-chat' );
		} else {
			$message = sprintf(
				/* translators: %s: expiry date */
				__( 'Your Live Chat serial number expired on %s. The widget stays hidden until you activate a new one.', 'wp-live-chat' ),
				wp_date( (string) get_option( 'date_format' ), WPLC_License::expires() )
			);
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html( $message ),
			esc_url( $url ),
			esc_html__( 'Enter a serial number', 'wp-live-chat' )
		);
	}
}
