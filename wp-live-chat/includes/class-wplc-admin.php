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
		add_action( 'admin_post_wplc_export_leads', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_wplc_add_agent', array( __CLASS__, 'handle_add_agent' ) );
		add_action( 'admin_post_wplc_create_agent', array( __CLASS__, 'handle_create_agent' ) );
		add_action( 'admin_post_wplc_remove_agent', array( __CLASS__, 'handle_remove_agent' ) );
		add_action( 'admin_post_wplc_rename_agent', array( __CLASS__, 'handle_rename_agent' ) );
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

		$totals      = WPLC_DB::lead_totals();
		$leads_label = __( 'Leads', 'wp-live-chat' );

		if ( $totals['new'] > 0 ) {
			$leads_label .= ' <span class="update-plugins count-' . (int) $totals['new'] . '"><span class="plugin-count">' . esc_html( number_format_i18n( $totals['new'] ) ) . '</span></span>';
		}

		add_submenu_page(
			'wplc-chats',
			__( 'Leads', 'wp-live-chat' ),
			$leads_label,
			'wplc_manage_chats',
			'wplc-leads',
			array( __CLASS__, 'render_leads' )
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

		if ( 'wplc-settings' === $page ) {
			wp_enqueue_style( 'wplc-admin', WPLC_URL . 'assets/css/admin.css', array(), WPLC_VERSION );
			return;
		}

		if ( 'wplc-leads' === $page ) {
			wp_enqueue_style( 'wplc-admin', WPLC_URL . 'assets/css/admin.css', array(), WPLC_VERSION );
			wp_enqueue_script( 'wplc-leads', WPLC_URL . 'assets/js/leads.js', array(), WPLC_VERSION, true );

			wp_localize_script(
				'wplc-leads',
				'WPLC_LEADS',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'wplc_admin' ),
					'i18n'    => array(
						'error'    => __( 'Could not save the lead stage. Please try again.', 'wp-live-chat' ),
						'open'     => __( 'Open', 'wp-live-chat' ),
						'closed'   => __( 'Closed', 'wp-live-chat' ),
						'noRating' => __( 'No rating', 'wp-live-chat' ),
						'copied'   => __( 'Copied', 'wp-live-chat' ),
						'copy'     => __( 'Copy email', 'wp-live-chat' ),
					),
				)
			);

			return;
		}

		if ( 'wplc-chats' !== $page ) {
			return;
		}

		$settings = WPLC_DB::get_settings();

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
					'presenceHours'    => __( 'Online — outside business hours, visitors see the closed message', 'wp-live-chat' ),
					'visitorTyping'    => __( '%s is typing…', 'wp-live-chat' ),
					'soundOn'          => __( 'Mute new-message sound', 'wp-live-chat' ),
					'soundOff'         => __( 'Unmute new-message sound', 'wp-live-chat' ),
					'noRating'         => __( 'Not rated', 'wp-live-chat' ),
					'quickLabel'       => __( 'Quick replies', 'wp-live-chat' ),
				),
				'quickReplies' => self::quick_replies(),
				'sound'        => empty( $settings['admin_sound'] ) ? 0 : 1,
				'leadLabel'    => __( 'Lead stage', 'wp-live-chat' ),
			)
		);
	}

	/**
	 * Canned replies offered above the reply box.
	 *
	 * @return string[]
	 */
	public static function quick_replies() {
		$settings = WPLC_DB::get_settings();
		$lines    = preg_split( '/\r\n|\r|\n/', (string) $settings['quick_replies'] );
		$output   = array();

		foreach ( (array) $lines as $line ) {
			$line = trim( $line );

			if ( '' !== $line ) {
				$output[] = $line;
			}
		}

		return array_slice( $output, 0, 30 );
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
		$output['display_mode']  = isset( $input['display_mode'] ) && in_array( $input['display_mode'], array( 'all', 'only', 'except' ), true ) ? $input['display_mode'] : 'all';
		$output['display_pages'] = isset( $input['display_pages'] ) && is_array( $input['display_pages'] ) ? array_values( array_unique( array_map( 'absint', $input['display_pages'] ) ) ) : array();
		$output['collect_email'] = empty( $input['collect_email'] ) ? 0 : 1;
		$output['delete_data']   = empty( $input['delete_data'] ) ? 0 : 1;

		foreach ( array( 'show_contact_form', 'require_name', 'require_last_name', 'require_email', 'require_phone', 'offline_reply_enabled', 'away_reply_enabled' ) as $flag ) {
			$output[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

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

		$output['closed_message'] = isset( $input['closed_message'] ) ? sanitize_textarea_field( $input['closed_message'] ) : '';
		$output['offline_reply']  = isset( $input['offline_reply'] ) ? sanitize_textarea_field( $input['offline_reply'] ) : '';
		$output['away_reply']     = isset( $input['away_reply'] ) ? sanitize_textarea_field( $input['away_reply'] ) : '';

		if ( isset( $input['contact_intro'] ) ) {
			$output['contact_intro'] = sanitize_textarea_field( $input['contact_intro'] );
		} else {
			$output['contact_intro'] = $defaults['contact_intro'];
		}

		$launcher                 = isset( $input['launcher_color'] ) ? sanitize_hex_color( $input['launcher_color'] ) : '';
		$output['launcher_color'] = $launcher ? $launcher : $output['accent_color'];

		$icon_color                    = isset( $input['launcher_icon_color'] ) ? sanitize_hex_color( $input['launcher_icon_color'] ) : '';
		$output['launcher_icon_color'] = $icon_color ? $icon_color : '#ffffff';

		$output['launcher_icon'] = isset( $input['launcher_icon'] ) && in_array( $input['launcher_icon'], array( 'chat', 'headset', 'question', 'dots' ), true )
			? $input['launcher_icon']
			: 'chat';

		$output['hours_enabled'] = empty( $input['hours_enabled'] ) ? 0 : 1;
		$output['hours']         = WPLC_DB::normalize_hours( isset( $input['hours'] ) ? $input['hours'] : array() );

		$quick = isset( $input['quick_replies'] ) ? sanitize_textarea_field( $input['quick_replies'] ) : '';
		$lines = preg_split( '/\r\n|\r|\n/', $quick );
		$lines = array_filter( array_map( 'trim', (array) $lines ), 'strlen' );

		$output['quick_replies'] = implode( "\n", array_slice( $lines, 0, 30 ) );

				$output['admin_sound']   = empty( $input['admin_sound'] ) ? 0 : 1;
		$output['email_admin_on_new_chat'] = empty( $input['email_admin_on_new_chat'] ) ? 0 : 1;
		$output['rating_enabled'] = empty( $input['rating_enabled'] ) ? 0 : 1;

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
				<button type="button" class="button wplc-sound is-on" id="wplc-sound" aria-pressed="true" title="<?php esc_attr_e( 'Mute new-message sound', 'wp-live-chat' ); ?>">
					<span aria-hidden="true">🔔</span>
					<span class="screen-reader-text"><?php esc_html_e( 'Mute new-message sound', 'wp-live-chat' ); ?></span>
				</button>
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
								<span class="wplc-visitor-typing" id="wplc-visitor-typing" hidden></span>
							</div>
							<div class="wplc-chat-head-side">
								<label class="screen-reader-text" for="wplc-lead-stage"><?php esc_html_e( 'Lead stage', 'wp-live-chat' ); ?></label>
								<select id="wplc-lead-stage" class="wplc-lead-stage" disabled>
									<?php foreach ( WPLC_DB::lead_statuses() as $stage_key => $stage_label ) : ?>
										<option value="<?php echo esc_attr( $stage_key ); ?>"><?php echo esc_html( $stage_label ); ?></option>
									<?php endforeach; ?>
								</select>
								<span class="wplc-chat-rating" id="wplc-chat-rating"></span>
								<button type="button" class="button" id="wplc-toggle-status" disabled></button>
							</div>
						</header>

						<div class="wplc-thread-messages" id="wplc-messages" role="log" aria-live="polite"></div>

						<form class="wplc-reply" id="wplc-reply">
							<div class="wplc-quick" id="wplc-quick" hidden></div>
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
					<tr class="wplc-section">
						<th colspan="2"><h2><?php esc_html_e( 'General', 'wp-live-chat' ); ?></h2></th>
					</tr>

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

					<tr class="wplc-section">
						<th colspan="2"><h2><?php esc_html_e( 'Where to show', 'wp-live-chat' ); ?></h2></th>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-display-mode"><?php esc_html_e( 'Show the chat on', 'wp-live-chat' ); ?></label></th>
						<td>
							<select id="wplc-display-mode" name="wplc_settings[display_mode]">
								<option value="all" <?php selected( 'all', $settings['display_mode'] ); ?>><?php esc_html_e( 'All pages', 'wp-live-chat' ); ?></option>
								<option value="only" <?php selected( 'only', $settings['display_mode'] ); ?>><?php esc_html_e( 'Only these pages', 'wp-live-chat' ); ?></option>
								<option value="except" <?php selected( 'except', $settings['display_mode'] ); ?>><?php esc_html_e( 'All pages except these', 'wp-live-chat' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Hide the chatbox everywhere by unchecking “Show the chat widget on the site” above, or limit it to specific pages here.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Pages', 'wp-live-chat' ); ?></th>
						<td>
							<input type="search" id="wplc-page-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search pages…', 'wp-live-chat' ); ?>" autocomplete="off" style="margin-bottom:8px;">
							<fieldset class="wplc-pages">
								<?php foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $wplc_page ) : ?>
									<label class="wplc-check">
										<input type="checkbox" name="wplc_settings[display_pages][]" value="<?php echo (int) $wplc_page->ID; ?>" <?php checked( in_array( (int) $wplc_page->ID, (array) $settings['display_pages'], true ) ); ?>>
										<?php echo esc_html( $wplc_page->post_title ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Used when “Only these pages” or “All pages except these” is chosen.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr class="wplc-section">
						<th colspan="2"><h2><?php esc_html_e( 'Appearance', 'wp-live-chat' ); ?></h2></th>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-accent"><?php esc_html_e( 'Accent colour', 'wp-live-chat' ); ?></label></th>
						<td>
							<input type="color" id="wplc-accent" name="wplc_settings[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>">
							<p class="description"><?php esc_html_e( 'Header, message bubbles and buttons inside the chat window.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Chat button', 'wp-live-chat' ); ?></th>
						<td>
							<p class="wplc-field-row">
								<label for="wplc-launcher-color"><?php esc_html_e( 'Button colour', 'wp-live-chat' ); ?></label>
								<input type="color" id="wplc-launcher-color" name="wplc_settings[launcher_color]" value="<?php echo esc_attr( $settings['launcher_color'] ); ?>">
							</p>

							<p class="wplc-field-row">
								<label for="wplc-launcher-icon-color"><?php esc_html_e( 'Icon colour', 'wp-live-chat' ); ?></label>
								<input type="color" id="wplc-launcher-icon-color" name="wplc_settings[launcher_icon_color]" value="<?php echo esc_attr( $settings['launcher_icon_color'] ); ?>">
							</p>

							<fieldset class="wplc-icons">
								<legend><?php esc_html_e( 'Button icon', 'wp-live-chat' ); ?></legend>
								<?php
								$wplc_icons = array(
									'chat'     => __( 'Chat bubble', 'wp-live-chat' ),
									'headset'  => __( 'Headset', 'wp-live-chat' ),
									'question' => __( 'Question mark', 'wp-live-chat' ),
									'dots'     => __( 'Bubble with dots', 'wp-live-chat' ),
								);

								foreach ( $wplc_icons as $wplc_icon => $wplc_icon_label ) :
									?>
									<label class="wplc-icon-choice">
										<input type="radio" name="wplc_settings[launcher_icon]" value="<?php echo esc_attr( $wplc_icon ); ?>" <?php checked( $settings['launcher_icon'], $wplc_icon ); ?>>
										<?php echo esc_html( $wplc_icon_label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>

							<p class="description"><?php esc_html_e( 'The round button in the corner of every page.', 'wp-live-chat' ); ?></p>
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

					<tr class="wplc-section">
						<th colspan="2"><h2><?php esc_html_e( 'Before the chat starts', 'wp-live-chat' ); ?></h2></th>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Pre-chat form', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[show_contact_form]" value="0">
								<input type="checkbox" name="wplc_settings[show_contact_form]" value="1" <?php checked( 1, $settings['show_contact_form'] ); ?>>
								<?php esc_html_e( 'Ask visitors for their details before the chat starts', 'wp-live-chat' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Switch this off for a one-click chat: visitors start as “Guest” with no details collected.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Required fields', 'wp-live-chat' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Fields a visitor must fill in before chatting', 'wp-live-chat' ); ?></legend>
								<label class="wplc-check">
									<input type="hidden" name="wplc_settings[require_name]" value="0">
									<input type="checkbox" name="wplc_settings[require_name]" value="1" <?php checked( 1, $settings['require_name'] ); ?>>
									<?php esc_html_e( 'First name', 'wp-live-chat' ); ?>
								</label>
								<label class="wplc-check">
									<input type="hidden" name="wplc_settings[require_last_name]" value="0">
									<input type="checkbox" name="wplc_settings[require_last_name]" value="1" <?php checked( 1, $settings['require_last_name'] ); ?>>
									<?php esc_html_e( 'Last name', 'wp-live-chat' ); ?>
								</label>
								<label class="wplc-check">
									<input type="hidden" name="wplc_settings[require_email]" value="0">
									<input type="checkbox" name="wplc_settings[require_email]" value="1" <?php checked( 1, $settings['require_email'] ); ?>>
									<?php esc_html_e( 'Email address', 'wp-live-chat' ); ?>
								</label>
								<label class="wplc-check">
									<input type="hidden" name="wplc_settings[require_phone]" value="0">
									<input type="checkbox" name="wplc_settings[require_phone]" value="1" <?php checked( 1, $settings['require_phone'] ); ?>>
									<?php esc_html_e( 'Contact number', 'wp-live-chat' ); ?>
								</label>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Checked fields must be filled in before a conversation starts. Unticked fields still appear on the form, but visitors can leave them empty.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-contact-intro"><?php esc_html_e( 'Form introduction', 'wp-live-chat' ); ?></label></th>
						<td>
							<textarea id="wplc-contact-intro" class="large-text" rows="2" name="wplc_settings[contact_intro]"><?php echo esc_textarea( $settings['contact_intro'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Shown above the fields on the pre-chat form.', 'wp-live-chat' ); ?></p>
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

					<tr class="wplc-section">
						<th colspan="2"><h2><?php esc_html_e( 'Business hours and auto-replies', 'wp-live-chat' ); ?></h2></th>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Business hours', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[hours_enabled]" value="0">
								<input type="checkbox" name="wplc_settings[hours_enabled]" value="1" <?php checked( 1, $settings['hours_enabled'] ); ?>>
								<?php esc_html_e( 'Only accept chats during business hours', 'wp-live-chat' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Outside these hours the widget shows the closed message instead of “Online now”, and the offline auto-reply goes out to anyone who starts a chat.', 'wp-live-chat' ); ?></p>

							<table class="wplc-hours widefat" role="presentation">
								<tbody>
									<?php foreach ( WPLC_Hours::day_labels() as $wplc_day_key => $wplc_day_label ) : ?>
										<?php $wplc_day = $settings['hours'][ $wplc_day_key ]; ?>
										<tr>
											<th scope="row"><?php echo esc_html( $wplc_day_label ); ?></th>
											<td>
												<label class="wplc-hours-closed">
													<input type="hidden" name="wplc_settings[hours][<?php echo esc_attr( $wplc_day_key ); ?>][closed]" value="0">
													<input type="checkbox" name="wplc_settings[hours][<?php echo esc_attr( $wplc_day_key ); ?>][closed]" value="1" <?php checked( 1, $wplc_day['closed'] ); ?>>
													<?php esc_html_e( 'Closed', 'wp-live-chat' ); ?>
												</label>
											</td>
											<td>
												<label>
													<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: day name */ __( '%s opens at', 'wp-live-chat' ), $wplc_day_label ) ); ?></span>
													<input type="time" name="wplc_settings[hours][<?php echo esc_attr( $wplc_day_key ); ?>][open]" value="<?php echo esc_attr( $wplc_day['open'] ); ?>">
												</label>
												<span class="wplc-hours-dash">–</span>
												<label>
													<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: day name */ __( '%s closes at', 'wp-live-chat' ), $wplc_day_label ) ); ?></span>
													<input type="time" name="wplc_settings[hours][<?php echo esc_attr( $wplc_day_key ); ?>][close]" value="<?php echo esc_attr( $wplc_day['close'] ); ?>">
												</label>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>

							<p class="description"><?php echo esc_html( sprintf( /* translators: %s: timezone */ __( 'Times use the site timezone (%s). Set a close time earlier than the open time for a window that runs past midnight.', 'wp-live-chat' ), wp_timezone_string() ) ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-closed-message"><?php esc_html_e( 'Closed message', 'wp-live-chat' ); ?></label></th>
						<td>
							<textarea id="wplc-closed-message" class="large-text" rows="2" name="wplc_settings[closed_message]"><?php echo esc_textarea( $settings['closed_message'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Shown in the widget outside business hours. The next opening time is added automatically.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Outside business hours', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[offline_reply_enabled]" value="0">
								<input type="checkbox" name="wplc_settings[offline_reply_enabled]" value="1" <?php checked( 1, $settings['offline_reply_enabled'] ); ?>>
								<?php esc_html_e( 'Send an automatic reply outside business hours', 'wp-live-chat' ); ?>
							</label>
							<p>
								<label class="screen-reader-text" for="wplc-offline-reply"><?php esc_html_e( 'Out-of-hours auto-reply', 'wp-live-chat' ); ?></label>
								<textarea id="wplc-offline-reply" class="large-text" rows="3" name="wplc_settings[offline_reply]"><?php echo esc_textarea( $settings['offline_reply'] ); ?></textarea>
							</p>
							<p class="description"><?php esc_html_e( 'Sent automatically right after the greeting when someone starts a chat outside the opening hours above.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'When no agent is online', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[away_reply_enabled]" value="0">
								<input type="checkbox" name="wplc_settings[away_reply_enabled]" value="1" <?php checked( 1, $settings['away_reply_enabled'] ); ?>>
								<?php esc_html_e( 'Send an automatic reply while every agent is away', 'wp-live-chat' ); ?>
							</label>
							<p>
								<label class="screen-reader-text" for="wplc-away-reply"><?php esc_html_e( 'Away auto-reply', 'wp-live-chat' ); ?></label>
								<textarea id="wplc-away-reply" class="large-text" rows="3" name="wplc_settings[away_reply]"><?php echo esc_textarea( $settings['away_reply'] ); ?></textarea>
							</p>
							<p class="description"><?php esc_html_e( 'Sent during business hours when no one has the Conversations screen open. Leave empty to send nothing.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr class="wplc-section">
						<th colspan="2"><h2><?php esc_html_e( 'Agent tools', 'wp-live-chat' ); ?></h2></th>
					</tr>

					<tr>
						<th scope="row"><label for="wplc-quick-replies"><?php esc_html_e( 'Quick replies', 'wp-live-chat' ); ?></label></th>
						<td>
							<textarea id="wplc-quick-replies" class="large-text" rows="4" name="wplc_settings[quick_replies]"><?php echo esc_textarea( $settings['quick_replies'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One canned reply per line (up to 30). Agents click one above the reply box to insert it.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr class="wplc-section">
						<th colspan="2"><h2><?php esc_html_e( 'Alerts and ratings', 'wp-live-chat' ); ?></h2></th>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Agent alerts', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[admin_sound]" value="0">
								<input type="checkbox" name="wplc_settings[admin_sound]" value="1" <?php checked( 1, $settings['admin_sound'] ); ?>>
								<?php esc_html_e( 'Play a sound when a visitor sends a message', 'wp-live-chat' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'The browser tab title also shows the unread count while the dashboard is open in the background.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Email alerts', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[email_admin_on_new_chat]" value="0">
								<input type="checkbox" name="wplc_settings[email_admin_on_new_chat]" value="1" <?php checked( 1, $settings['email_admin_on_new_chat'] ); ?>>
								<?php esc_html_e( 'Email the site administrator when a new chat starts while no agent is online', 'wp-live-chat' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Sent to the address under Settings → General. Includes the visitor name, email, phone and the page they started from.', 'wp-live-chat' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Ratings', 'wp-live-chat' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="wplc_settings[rating_enabled]" value="0">
								<input type="checkbox" name="wplc_settings[rating_enabled]" value="1" <?php checked( 1, $settings['rating_enabled'] ); ?>>
								<?php esc_html_e( 'Ask visitors to rate the chat after it is closed', 'wp-live-chat' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'One to five stars, stored on the lead and averaged on the Leads screen.', 'wp-live-chat' ); ?></p>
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

			<script>
			(function () {
				var input = document.getElementById('wplc-page-search');
				var fieldset = document.querySelector('.wplc-pages');

				if (!input || !fieldset) {
					return;
				}

				input.addEventListener('input', function () {
					var query = input.value.toLowerCase().trim();
					fieldset.querySelectorAll('label.wplc-check').forEach(function (label) {
						label.style.display = (!query || label.textContent.toLowerCase().indexOf(query) !== -1) ? '' : 'none';
					});
				});
			})();
			</script>

			<?php self::render_agents_section(); ?>
		</div>
		<?php
	}

	/**
	 * WordPress users who may answer chats.
	 *
	 * Agents are listed in the wplc_agents option; every administrator is
	 * included as well because the capability is granted to that role.
	 *
	 * @return WP_User[]
	 */
	private static function agent_users() {
		$ids = get_option( 'wplc_agents', array() );
		$ids = is_array( $ids ) ? array_map( 'absint', $ids ) : array();
		$ids[] = get_current_user_id();

		$users = array();

		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$user = get_userdata( $id );

			if ( $user && user_can( $user, 'wplc_manage_chats' ) ) {
				$users[ $user->ID ] = $user;
			}
		}

		foreach ( get_users( array( 'role' => 'administrator' ) ) as $user ) {
			$users[ $user->ID ] = $user;
		}

		ksort( $users );

		return array_values( $users );
	}

	/**
	 * Agent list plus the add, rename and remove controls.
	 *
	 * @return void
	 */
	private static function render_agents_section() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice = isset( $_GET['wplc_agent_notice'] ) ? sanitize_key( wp_unslash( $_GET['wplc_agent_notice'] ) ) : '';
		$agents = self::agent_users();
		$notes  = array(
			'added'   => array( 'success', __( 'Agent added. They can now open Live Chat → Conversations.', 'wp-live-chat' ) ),
			'created' => array( 'success', __( 'Account created and added as an agent.', 'wp-live-chat' ) ),
			'removed' => array( 'success', __( 'Agent removed.', 'wp-live-chat' ) ),
			'renamed' => array( 'success', __( 'Name updated.', 'wp-live-chat' ) ),
			'missing' => array( 'error', __( 'No WordPress user matches that email address or username.', 'wp-live-chat' ) ),
			'exists'  => array( 'error', __( 'That username or email address is already in use.', 'wp-live-chat' ) ),
			'invalid' => array( 'error', __( 'Enter a valid username and email address.', 'wp-live-chat' ) ),
			'weak'    => array( 'error', __( 'Choose a password with at least 8 characters.', 'wp-live-chat' ) ),
			'self'    => array( 'error', __( 'You cannot remove your own agent access.', 'wp-live-chat' ) ),
			'admin'   => array( 'error', __( 'Administrators keep chat access through their role, so it cannot be removed here.', 'wp-live-chat' ) ),
		);
		?>
		<div class="card wplc-agents" id="wplc-agents">
			<h2><?php esc_html_e( 'Agents and users', 'wp-live-chat' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Agents can open the Conversations screen and reply to visitors. Add an existing WordPress user, create a new account, change the name shown in the dashboard and on replies, or remove access.', 'wp-live-chat' ); ?></p>

			<?php if ( isset( $notes[ $notice ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notes[ $notice ][0] ); ?> inline"><p><?php echo esc_html( $notes[ $notice ][1] ); ?></p></div>
			<?php endif; ?>

			<table class="widefat striped wplc-agent-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Username', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Email', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'wp-live-chat' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $agents as $agent ) : ?>
						<tr>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wplc-agent-rename">
									<input type="hidden" name="action" value="wplc_rename_agent">
									<input type="hidden" name="user_id" value="<?php echo (int) $agent->ID; ?>">
									<?php wp_nonce_field( 'wplc_agents' ); ?>
									<label class="screen-reader-text" for="wplc-agent-name-<?php echo (int) $agent->ID; ?>"><?php esc_html_e( 'Display name', 'wp-live-chat' ); ?></label>
									<input type="text" id="wplc-agent-name-<?php echo (int) $agent->ID; ?>" name="display_name" value="<?php echo esc_attr( $agent->display_name ); ?>" maxlength="100">
									<button type="submit" class="button button-small"><?php esc_html_e( 'Save name', 'wp-live-chat' ); ?></button>
								</form>
							</td>
							<td><code><?php echo esc_html( $agent->user_login ); ?></code></td>
							<td><?php echo esc_html( $agent->user_email ); ?></td>
							<td>
								<?php if ( (int) $agent->ID === get_current_user_id() ) : ?>
									<span class="description"><?php esc_html_e( 'You', 'wp-live-chat' ); ?></span>
								<?php elseif ( user_can( $agent, 'manage_options' ) ) : ?>
									<span class="description" title="<?php esc_attr_e( 'Administrators keep chat access through the administrator role.', 'wp-live-chat' ); ?>"><?php esc_html_e( 'Administrator access', 'wp-live-chat' ); ?></span>
								<?php else : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Remove chat access for this user?', 'wp-live-chat' ) ); ?>');">
										<input type="hidden" name="action" value="wplc_remove_agent">
										<input type="hidden" name="user_id" value="<?php echo (int) $agent->ID; ?>">
										<?php wp_nonce_field( 'wplc_agents' ); ?>
										<button type="submit" class="button button-small wplc-danger"><?php esc_html_e( 'Remove', 'wp-live-chat' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Add an existing user', 'wp-live-chat' ); ?></h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wplc-agent-add">
				<input type="hidden" name="action" value="wplc_add_agent">
				<?php wp_nonce_field( 'wplc_agents' ); ?>
				<label class="screen-reader-text" for="wplc-agent-user"><?php esc_html_e( 'Email address or username', 'wp-live-chat' ); ?></label>
				<input type="text" id="wplc-agent-user" class="regular-text" name="wplc_agent_user" placeholder="<?php esc_attr_e( 'Email address or username', 'wp-live-chat' ); ?>" autocomplete="off">
				<button type="submit" class="button"><?php esc_html_e( 'Add as agent', 'wp-live-chat' ); ?></button>
			</form>

			<h3><?php esc_html_e( 'Create a new agent account', 'wp-live-chat' ); ?></h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wplc-agent-add">
				<input type="hidden" name="action" value="wplc_create_agent">
				<?php wp_nonce_field( 'wplc_agents' ); ?>
				<p>
					<label class="screen-reader-text" for="wplc-agent-login"><?php esc_html_e( 'Username', 'wp-live-chat' ); ?></label>
					<input type="text" id="wplc-agent-login" class="regular-text" name="wplc_agent_login" placeholder="<?php esc_attr_e( 'Username', 'wp-live-chat' ); ?>" autocomplete="off">
				</p>
				<p>
					<label class="screen-reader-text" for="wplc-agent-email"><?php esc_html_e( 'Email address', 'wp-live-chat' ); ?></label>
					<input type="email" id="wplc-agent-email" class="regular-text" name="wplc_agent_email" placeholder="<?php esc_attr_e( 'Email address', 'wp-live-chat' ); ?>" autocomplete="off">
				</p>
				<p>
					<label class="screen-reader-text" for="wplc-agent-password"><?php esc_html_e( 'Password', 'wp-live-chat' ); ?></label>
					<input type="password" id="wplc-agent-password" class="regular-text" name="wplc_agent_password" placeholder="<?php esc_attr_e( 'Password (at least 8 characters)', 'wp-live-chat' ); ?>" autocomplete="new-password">
				</p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Create account', 'wp-live-chat' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Shared capability and nonce check for the agent actions.
	 *
	 * @return void
	 */
	private static function guard_agent_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage agents.', 'wp-live-chat' ) );
		}

		check_admin_referer( 'wplc_agents' );
	}

	/**
	 * Send the browser back to the agents panel with a notice.
	 *
	 * @param string $notice Notice key.
	 * @return void
	 */
	private static function agent_redirect( $notice ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'              => 'wplc-settings',
					'wplc_agent_notice' => $notice,
				),
				admin_url( 'admin.php' )
			) . '#wplc-agents'
		);
		exit;
	}

	/**
	 * Give a user chat access and remember them as an agent.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return void
	 */
	private static function grant_agent( $user_id ) {
		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return;
		}

		$user->add_cap( 'wplc_manage_chats' );

		$ids   = get_option( 'wplc_agents', array() );
		$ids   = is_array( $ids ) ? array_map( 'absint', $ids ) : array();
		$ids[] = (int) $user_id;

		update_option( 'wplc_agents', array_values( array_unique( array_filter( $ids ) ) ) );
	}

	/**
	 * Grant chat access to an existing WordPress user.
	 *
	 * @return void
	 */
	public static function handle_add_agent() {
		self::guard_agent_request();

		$login = isset( $_POST['wplc_agent_user'] ) ? sanitize_text_field( wp_unslash( $_POST['wplc_agent_user'] ) ) : '';
		$user  = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );

		if ( ! $user ) {
			self::agent_redirect( 'missing' );
		}

		self::grant_agent( (int) $user->ID );
		self::agent_redirect( 'added' );
	}

	/**
	 * Create a WordPress account for a new agent.
	 *
	 * @return void
	 */
	public static function handle_create_agent() {
		self::guard_agent_request();

		$login    = isset( $_POST['wplc_agent_login'] ) ? sanitize_user( wp_unslash( $_POST['wplc_agent_login'] ) ) : '';
		$email    = isset( $_POST['wplc_agent_email'] ) ? sanitize_email( wp_unslash( $_POST['wplc_agent_email'] ) ) : '';
		$password = isset( $_POST['wplc_agent_password'] ) ? (string) wp_unslash( $_POST['wplc_agent_password'] ) : '';

		if ( '' === $login || ! validate_username( $login ) || ! is_email( $email ) ) {
			self::agent_redirect( 'invalid' );
		}

		if ( username_exists( $login ) || email_exists( $email ) ) {
			self::agent_redirect( 'exists' );
		}

		if ( strlen( $password ) < 8 ) {
			self::agent_redirect( 'weak' );
		}

		$user_id = wp_create_user( $login, $password, $email );

		if ( is_wp_error( $user_id ) ) {
			self::agent_redirect( 'invalid' );
		}

		$user = new WP_User( (int) $user_id );
		$user->set_role( 'subscriber' );

		self::grant_agent( (int) $user_id );
		self::agent_redirect( 'created' );
	}

	/**
	 * Remove a user's chat access.
	 *
	 * @return void
	 */
	public static function handle_remove_agent() {
		self::guard_agent_request();

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;

		if ( ! $user_id || $user_id === get_current_user_id() ) {
			self::agent_redirect( 'self' );
		}

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			self::agent_redirect( 'missing' );
		}

		if ( user_can( $user, 'manage_options' ) ) {
			self::agent_redirect( 'admin' );
		}

		$ids = get_option( 'wplc_agents', array() );
		$ids = is_array( $ids ) ? array_map( 'absint', $ids ) : array();

		update_option( 'wplc_agents', array_values( array_diff( $ids, array( $user_id ) ) ) );

		if ( ! user_can( $user, 'manage_options' ) ) {
			$user->remove_cap( 'wplc_manage_chats' );
		}

		self::agent_redirect( 'removed' );
	}

	/**
	 * Rename an agent (the WordPress display name).
	 *
	 * @return void
	 */
	public static function handle_rename_agent() {
		self::guard_agent_request();

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$name    = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';

		if ( ! $user_id || '' === $name || ! get_userdata( $user_id ) ) {
			self::agent_redirect( 'invalid' );
		}

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $name,
			)
		);

		self::agent_redirect( 'renamed' );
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

	/**
	 * Leads screen: every captured contact with its stage and a CSV export.
	 *
	 * @return void
	 */
	public static function render_leads() {
		if ( ! current_user_can( 'wplc_manage_chats' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view leads.', 'wp-live-chat' ) );
		}

		$search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$lead_status = isset( $_GET['lead_status'] ) ? sanitize_key( wp_unslash( $_GET['lead_status'] ) ) : '';
		$status      = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$month       = isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';
		$paged       = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page    = isset( $_GET['per_page'] ) ? absint( $_GET['per_page'] ) : 25;

		if ( ! in_array( $per_page, array( 10, 25, 50, 100 ), true ) ) {
			$per_page = 25;
		}

		$statuses     = WPLC_DB::lead_statuses();
		$totals       = WPLC_DB::lead_totals();
		$stage_counts = WPLC_DB::lead_stage_counts(
			array(
				'search' => $search,
				'status' => $status,
				'month'  => $month,
			)
		);
		$args         = array(
			'search'      => $search,
			'lead_status' => $lead_status,
			'status'      => $status,
			'month'       => $month,
			'per_page'    => $per_page,
			'page'        => $paged,
		);

		$rows  = WPLC_DB::get_leads( $args );
		$total = WPLC_DB::count_leads( $args );
		$pages = max( 1, (int) ceil( $total / $per_page ) );

		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'wplc_export_leads',
					's'           => $search,
					'lead_status' => $lead_status,
					'status'      => $status,
					'month'       => $month,
				),
				admin_url( 'admin-post.php' )
			),
			'wplc_export_leads'
		);

		$base_url = add_query_arg(
			array(
				'page'        => 'wplc-leads',
				's'           => $search,
				'lead_status' => $lead_status,
				'status'      => $status,
				'month'       => $month,
				'per_page'    => $per_page,
			),
			admin_url( 'admin.php' )
		);

		$has_filters = '' !== $search || '' !== $lead_status || '' !== $status || '' !== $month;
		?>
		<div class="wrap wplc-leads">
			<div class="wplc-leads-head">
				<div>
					<h1 class="wplc-admin-title"><?php esc_html_e( 'Leads', 'wp-live-chat' ); ?></h1>
					<p class="wplc-leads-sub"><?php esc_html_e( 'Every conversation is captured here with the details the visitor shared, its stage and a link to the chat.', 'wp-live-chat' ); ?></p>
				</div>
				<a class="button button-primary wplc-export" href="<?php echo esc_url( $export_url ); ?>">
					<span class="dashicons dashicons-download" aria-hidden="true"></span>
					<?php esc_html_e( 'Export CSV', 'wp-live-chat' ); ?>
				</a>
			</div>

			<div class="wplc-lead-stats">
				<div class="wplc-stat">
					<span class="wplc-stat-icon wplc-stat-icon--blue"><span class="dashicons dashicons-groups" aria-hidden="true"></span></span>
					<div><span><?php esc_html_e( 'Total leads', 'wp-live-chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['total'] ) ); ?></strong></div>
				</div>
				<div class="wplc-stat">
					<span class="wplc-stat-icon wplc-stat-icon--green"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span></span>
					<div><span><?php esc_html_e( 'Last 7 days', 'wp-live-chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['week'] ) ); ?></strong></div>
				</div>
				<div class="wplc-stat">
					<span class="wplc-stat-icon wplc-stat-icon--amber"><span class="dashicons dashicons-flag" aria-hidden="true"></span></span>
					<div><span><?php esc_html_e( 'Not worked yet', 'wp-live-chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['new'] ) ); ?></strong></div>
				</div>
				<div class="wplc-stat">
					<span class="wplc-stat-icon wplc-stat-icon--violet"><span class="dashicons dashicons-awards" aria-hidden="true"></span></span>
					<div><span><?php esc_html_e( 'Won', 'wp-live-chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['won'] ) ); ?></strong></div>
				</div>
				<div class="wplc-stat">
					<span class="wplc-stat-icon wplc-stat-icon--pink"><span class="dashicons dashicons-star-filled" aria-hidden="true"></span></span>
					<div>
						<span><?php esc_html_e( 'Average rating', 'wp-live-chat' ); ?></span>
						<strong>
							<?php
							if ( $totals['rated'] > 0 ) {
								echo esc_html( number_format_i18n( $totals['rating'], 1 ) . ' / 5' );
							} else {
								esc_html_e( 'No ratings yet', 'wp-live-chat' );
							}
							?>
						</strong>
					</div>
				</div>
			</div>

			<nav class="wplc-lead-tabs" aria-label="<?php esc_attr_e( 'Filter leads by stage', 'wp-live-chat' ); ?>">
				<?php
				$tabs = array( '' => __( 'All leads', 'wp-live-chat' ) ) + $statuses;
				$all_count = array_sum( $stage_counts );

				foreach ( $tabs as $tab_key => $tab_label ) :
					$tab_count = '' === $tab_key ? $all_count : ( isset( $stage_counts[ $tab_key ] ) ? $stage_counts[ $tab_key ] : 0 );
					$tab_url   = add_query_arg(
						array(
							'page'        => 'wplc-leads',
							'lead_status' => $tab_key,
														's'           => $search,
							'status'      => $status,
							'month'       => $month,
							'per_page'    => $per_page,
						),
						admin_url( 'admin.php' )
					);
				?>
					<a class="wplc-lead-tab<?php echo $lead_status === $tab_key ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab_url ); ?>">
						<?php echo esc_html( $tab_label ); ?>
						<span class="wplc-lead-tab-count"><?php echo esc_html( number_format_i18n( $tab_count ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<form class="wplc-toolbar wplc-lead-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="wplc-leads">
				<input type="hidden" name="lead_status" value="<?php echo esc_attr( $lead_status ); ?>">

				<div class="wplc-search-wrap">
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<label class="screen-reader-text" for="wplc-lead-search"><?php esc_html_e( 'Search leads', 'wp-live-chat' ); ?></label>
					<input type="search" id="wplc-lead-search" class="wplc-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, phone or token', 'wp-live-chat' ); ?>">
				</div>

				<label class="screen-reader-text" for="wplc-lead-month"><?php esc_html_e( 'Month', 'wp-live-chat' ); ?></label>
				<input type="month" id="wplc-lead-month" name="month" value="<?php echo esc_attr( $month ); ?>">

				<label class="screen-reader-text" for="wplc-chat-filter"><?php esc_html_e( 'Chat status', 'wp-live-chat' ); ?></label>
				<select id="wplc-chat-filter" name="status">
					<option value=""><?php esc_html_e( 'Any chat status', 'wp-live-chat' ); ?></option>
					<option value="open" <?php selected( $status, 'open' ); ?>><?php esc_html_e( 'Chat open', 'wp-live-chat' ); ?></option>
					<option value="closed" <?php selected( $status, 'closed' ); ?>><?php esc_html_e( 'Chat closed', 'wp-live-chat' ); ?></option>
				</select>

				<label class="screen-reader-text" for="wplc-lead-per-page"><?php esc_html_e( 'Leads per page', 'wp-live-chat' ); ?></label>
				<select id="wplc-lead-per-page" name="per_page">
					<?php foreach ( array( 10, 25, 50, 100 ) as $size ) : ?>
						<option value="<?php echo (int) $size; ?>" <?php selected( $per_page, $size ); ?>><?php echo esc_html( sprintf( /* translators: %d: number of rows */ __( '%d per page', 'wp-live-chat' ), $size ) ); ?></option>
					<?php endforeach; ?>
				</select>

				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'wp-live-chat' ); ?></button>

				<?php if ( $has_filters ) : ?>
					<a class="button button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-leads' ) ); ?>"><?php esc_html_e( 'Reset', 'wp-live-chat' ); ?></a>
				<?php endif; ?>

				<span class="wplc-lead-count">
					<?php
					printf(
						/* translators: %s: number of leads */
						esc_html( _n( '%s lead', '%s leads', $total, 'wp-live-chat' ) ),
						esc_html( number_format_i18n( $total ) )
					);
					?>
				</span>
			</form>

			<div class="wplc-lead-table-wrap">
				<table class="wplc-leads-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Lead', 'wp-live-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Contact', 'wp-live-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Source page', 'wp-live-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Created', 'wp-live-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Stage', 'wp-live-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rating', 'wp-live-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Messages', 'wp-live-chat' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-live-chat' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr>
								<td colspan="8">
									<div class="wplc-empty-state">
										<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
										<h2><?php esc_html_e( 'No leads match this view', 'wp-live-chat' ); ?></h2>
										<p><?php esc_html_e( 'New chats appear here as soon as a visitor starts one. Change the filters or clear the search to see more.', 'wp-live-chat' ); ?></p>
										<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-leads' ) ); ?>"><?php esc_html_e( 'Show all leads', 'wp-live-chat' ); ?></a>
									</div>
								</td>
							</tr>
						<?php else : ?>
							<?php foreach ( $rows as $row ) : ?>
								<?php
								$wplc_name    = WPLC_DB::display_name( $row );
								$wplc_page    = (string) $row->page_url;
								$wplc_parsed  = wp_parse_url( $wplc_page );
								$wplc_source  = is_array( $wplc_parsed ) && isset( $wplc_parsed['host'] )
									? $wplc_parsed['host'] . ( isset( $wplc_parsed['path'] ) ? $wplc_parsed['path'] : '' )
									: $wplc_page;
								$wplc_created = get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
								$wplc_ago     = human_time_diff( strtotime( $row->created_at . ' UTC' ), current_time( 'timestamp', true ) );
								$wplc_initials = '';
								foreach ( preg_split( '/\s+/', trim( $wplc_name ) ) as $wplc_part ) {
									if ( '' !== $wplc_part && mb_strlen( $wplc_initials ) < 2 ) {
										$wplc_initials .= mb_substr( $wplc_part, 0, 1 );
									}
								}
								$wplc_initials = $wplc_initials ? mb_strtoupper( $wplc_initials ) : '?';
								$wplc_chat_url = add_query_arg(
									array(
										'page'   => 'wplc-chats',
										'thread' => (int) $row->id,
									),
									admin_url( 'admin.php' )
								);
								$wplc_stage_label = isset( $statuses[ $row->lead_status ] ) ? $statuses[ $row->lead_status ] : $row->lead_status;
								?>
								<tr class="wplc-lead-row">
									<td>
										<div class="wplc-lead-person">
											<span class="wplc-avatar-initials" aria-hidden="true"><?php echo esc_html( $wplc_initials ); ?></span>
											<div class="wplc-lead-identity">
												<strong><?php echo esc_html( $wplc_name ); ?></strong>
												<span class="wplc-lead-email"><?php echo esc_html( $row->visitor_email ? $row->visitor_email : __( 'No email', 'wp-live-chat' ) ); ?></span>
											</div>
										</div>
									</td>
									<td>
										<?php if ( $row->visitor_phone ) : ?>
											<a class="wplc-lead-phone" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $row->visitor_phone ) ); ?>"><?php echo esc_html( $row->visitor_phone ); ?></a>
										<?php else : ?>
											<span class="wplc-muted">—</span>
										<?php endif; ?>
									</td>
									<td class="wplc-lead-source" title="<?php echo esc_attr( $wplc_page ); ?>">
										<?php if ( $wplc_page ) : ?>
											<a href="<?php echo esc_url( $wplc_page ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $wplc_source ); ?></a>
										<?php else : ?>
											<span class="wplc-muted">—</span>
										<?php endif; ?>
									</td>
									<td>
										<span class="wplc-when" title="<?php echo esc_attr( $wplc_created ); ?>">
											<?php
											printf(
												/* translators: %s: human time difference, e.g. "2 hours" */
												esc_html__( '%s ago', 'wp-live-chat' ),
												esc_html( $wplc_ago )
											);
											?>
										</span>
									</td>
									<td>
										<label class="screen-reader-text" for="wplc-lead-<?php echo (int) $row->id; ?>"><?php esc_html_e( 'Lead stage', 'wp-live-chat' ); ?></label>
										<select id="wplc-lead-<?php echo (int) $row->id; ?>" class="wplc-lead-select wplc-stage wplc-stage--<?php echo esc_attr( $row->lead_status ); ?>" data-id="<?php echo (int) $row->id; ?>" data-stage="<?php echo esc_attr( $row->lead_status ); ?>">
											<?php foreach ( $statuses as $stage_key => $stage_label ) : ?>
												<option value="<?php echo esc_attr( $stage_key ); ?>" <?php selected( $row->lead_status, $stage_key ); ?>><?php echo esc_html( $stage_label ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
									<td>
										<?php if ( (int) $row->rating > 0 ) : ?>
											<span class="wplc-stars-static" title="<?php echo esc_attr( $row->rating . '/5' ); ?>"><?php echo esc_html( str_repeat( '★', (int) $row->rating ) . str_repeat( '☆', 5 - (int) $row->rating ) ); ?></span>
										<?php else : ?>
											<span class="wplc-muted">—</span>
										<?php endif; ?>
									</td>
									<td><span class="wplc-msg-count"><?php echo esc_html( number_format_i18n( (int) $row->message_count ) ); ?></span></td>
									<td>
										<div class="wplc-lead-actions">
											<a class="button button-small" href="<?php echo esc_url( $wplc_chat_url ); ?>"><?php esc_html_e( 'View chat', 'wp-live-chat' ); ?></a>
											<button type="button" class="button button-small wplc-lead-details" data-name="<?php echo esc_attr( $wplc_name ); ?>" data-email="<?php echo esc_attr( $row->visitor_email ); ?>" data-phone="<?php echo esc_attr( $row->visitor_phone ); ?>" data-page="<?php echo esc_attr( $wplc_page ); ?>" data-created="<?php echo esc_attr( $wplc_created ); ?>" data-stage="<?php echo esc_attr( $wplc_stage_label ); ?>" data-rating="<?php echo esc_attr( (int) $row->rating ); ?>" data-messages="<?php echo esc_attr( (int) $row->message_count ); ?>" data-status="<?php echo esc_attr( $row->status ); ?>" data-chat="<?php echo esc_url( $wplc_chat_url ); ?>"><?php esc_html_e( 'Details', 'wp-live-chat' ); ?></button>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%', $base_url ),
									'format'    => '',
									'current'   => $paged,
									'total'     => $pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>

			<div class="wplc-lead-overlay" id="wplc-lead-overlay" hidden></div>
			<aside class="wplc-lead-drawer" id="wplc-lead-drawer" aria-hidden="true" aria-labelledby="wplc-lead-drawer-title">
				<div class="wplc-lead-drawer-head">
					<div>
						<span class="wplc-lead-drawer-kicker"><?php esc_html_e( 'Lead details', 'wp-live-chat' ); ?></span>
						<h2 id="wplc-lead-drawer-title"></h2>
					</div>
					<button type="button" class="wplc-lead-drawer-close" id="wplc-lead-drawer-close" aria-label="<?php esc_attr_e( 'Close details', 'wp-live-chat' ); ?>">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
					</button>
				</div>
				<div class="wplc-lead-drawer-body">
					<dl class="wplc-lead-detail-list">
						<dt><?php esc_html_e( 'Email', 'wp-live-chat' ); ?></dt>
						<dd data-field="email"></dd>
						<dt><?php esc_html_e( 'Phone', 'wp-live-chat' ); ?></dt>
						<dd data-field="phone"></dd>
						<dt><?php esc_html_e( 'Stage', 'wp-live-chat' ); ?></dt>
						<dd data-field="stage"></dd>
						<dt><?php esc_html_e( 'Chat status', 'wp-live-chat' ); ?></dt>
						<dd data-field="status"></dd>
						<dt><?php esc_html_e( 'Messages', 'wp-live-chat' ); ?></dt>
						<dd data-field="messages"></dd>
						<dt><?php esc_html_e( 'Rating', 'wp-live-chat' ); ?></dt>
						<dd data-field="rating"></dd>
						<dt><?php esc_html_e( 'Created', 'wp-live-chat' ); ?></dt>
						<dd data-field="created"></dd>
						<dt><?php esc_html_e( 'Source page', 'wp-live-chat' ); ?></dt>
						<dd data-field="page"></dd>
					</dl>
					<div class="wplc-lead-drawer-actions">
						<a class="button button-primary" data-field="chat" href="#"><?php esc_html_e( 'Open chat', 'wp-live-chat' ); ?></a>
						<button type="button" class="button" id="wplc-lead-copy-email"><?php esc_html_e( 'Copy email', 'wp-live-chat' ); ?></button>
					</div>
				</div>
			</aside>
		</div>
		<?php
	}

	/**
	 * Stream the filtered lead list as a CSV download.
	 *
	 * @return void
	 */
	public static function handle_export() {
		if ( ! current_user_can( 'wplc_manage_chats' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export leads.', 'wp-live-chat' ) );
		}

		check_admin_referer( 'wplc_export_leads' );

		$search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$lead_status = isset( $_GET['lead_status'] ) ? sanitize_key( wp_unslash( $_GET['lead_status'] ) ) : '';
		$status      = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$month       = isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';

		$rows = array();
		$page = 1;

		do {
			$batch = WPLC_DB::get_leads(
				array(
					'search'      => $search,
					'lead_status' => $lead_status,
					'status'      => $status,
					'month'       => $month,
					'per_page'    => 200,
					'page'        => $page,
				)
			);

			$rows = array_merge( $rows, $batch );
			$page++;
		} while ( count( $batch ) === 200 && $page <= 50 );

		$statuses = WPLC_DB::lead_statuses();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=leads-' . gmdate( 'Y-m-d' ) . '.csv' );

		$output = fopen( 'php://output', 'w' );

		// Byte order mark so Excel reads the file as UTF-8.
		fwrite( $output, "\xEF\xBB\xBF" );

		fputcsv( $output, array( 'ID', 'First name', 'Last name', 'Email', 'Phone', 'Lead stage', 'Chat status', 'Rating', 'Source page', 'Created (site time)', 'Messages' ), ',', '"', '\\' );

		foreach ( $rows as $row ) {
			fputcsv(
				$output,
				array(
					(int) $row->id,
					(string) $row->visitor_name,
					(string) $row->visitor_last_name,
					(string) $row->visitor_email,
					(string) $row->visitor_phone,
					isset( $statuses[ $row->lead_status ] ) ? $statuses[ $row->lead_status ] : (string) $row->lead_status,
					(string) $row->status,
					(int) $row->rating,
					(string) $row->page_url,
					get_date_from_gmt( $row->created_at, 'Y-m-d H:i' ),
					(int) $row->message_count,
				),
				',',
				'"',
				'\\'
			);
		}

		fclose( $output );
		exit;
	}
}
