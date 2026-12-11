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
		add_action( 'admin_post_wplc_change_agent_password', array( __CLASS__, 'handle_change_agent_password' ) );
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
			__( 'Full leads', 'wp-live-chat' ),
			__( 'Full leads', 'wp-live-chat' ),
			'wplc_manage_chats',
			'wplc-full-leads',
			array( __CLASS__, 'render_full_leads' )
		);

		add_submenu_page(
			'wplc-chats',
			__( 'License', 'wp-live-chat' ),
			__( 'License', 'wp-live-chat' ),
			'manage_options',
			'wplc-license',
			array( __CLASS__, 'render_license_page' )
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

		if ( 'wplc-settings' === $page || 'wplc-full-leads' === $page || 'wplc-license' === $page ) {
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
						'error' => __( 'Could not save the lead stage. Please try again.', 'wp-live-chat' ),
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

		$close_color                    = isset( $input['close_button_color'] ) ? sanitize_hex_color( $input['close_button_color'] ) : '';
		$output['close_button_color']   = $close_color ? $close_color : '#ffffff';

		$output['launcher_icon'] = isset( $input['launcher_icon'] ) && array_key_exists( (string) $input['launcher_icon'], WPLC_DB::launcher_icons() )
			? (string) $input['launcher_icon']
			: 'chat';

		$output['launcher_shape'] = ( isset( $input['launcher_shape'] ) && 'rounded' === $input['launcher_shape'] ) ? 'rounded' : 'circle';

		$animations = array( 'none', 'ring', 'bounce', 'jiggle', 'shake' );
		$output['launcher_animation'] = ( isset( $input['launcher_animation'] ) && in_array( $input['launcher_animation'], $animations, true ) )
			? $input['launcher_animation']
			: 'ring';

		$output['launcher_border_width'] = isset( $input['launcher_border_width'] ) ? max( 0, min( 8, absint( $input['launcher_border_width'] ) ) ) : 0;

		$border_color = isset( $input['launcher_border_color'] ) ? sanitize_hex_color( $input['launcher_border_color'] ) : '';
		$output['launcher_border_color'] = $border_color ? $border_color : '#ffffff';

		$output['launcher_hover_enabled'] = ! empty( $input['launcher_hover_enabled'] ) ? 1 : 0;
		$hover_color = isset( $input['launcher_hover_color'] ) ? sanitize_hex_color( $input['launcher_hover_color'] ) : '';
		$output['launcher_hover_color'] = $hover_color ? $hover_color : '';

		$icon_hover_color = isset( $input['launcher_icon_hover_color'] ) ? sanitize_hex_color( $input['launcher_icon_hover_color'] ) : '';
		$output['launcher_icon_hover_color'] = $icon_hover_color ? $icon_hover_color : '';

		$output['auto_open_delay'] = isset( $input['auto_open_delay'] ) ? max( 0, min( 300, absint( $input['auto_open_delay'] ) ) ) : 0;

		$output['hours_enabled'] = empty( $input['hours_enabled'] ) ? 0 : 1;
		$output['hours']         = WPLC_DB::normalize_hours( isset( $input['hours'] ) ? $input['hours'] : array() );

		$quick = isset( $input['quick_replies'] ) ? sanitize_textarea_field( $input['quick_replies'] ) : '';
		$lines = preg_split( '/\r\n|\r|\n/', $quick );
		$lines = array_filter( array_map( 'trim', (array) $lines ), 'strlen' );

		$output['quick_replies'] = implode( "\n", array_slice( $lines, 0, 30 ) );

		$output['admin_sound'] = empty( $input['admin_sound'] ) ? 0 : 1;
		$output['email_admin_on_new_chat']    = empty( $input['email_admin_on_new_chat'] ) ? 0 : 1;
		$output['email_admin_on_new_message'] = empty( $input['email_admin_on_new_message'] ) ? 0 : 1;

		$notify = isset( $input['notify_email'] ) ? sanitize_email( (string) $input['notify_email'] ) : '';
		$output['notify_email'] = is_email( $notify ) ? $notify : '';

		$output['inbox_enabled']    = empty( $input['inbox_enabled'] ) ? 0 : 1;
		$output['inbox_show_leads'] = empty( $input['inbox_show_leads'] ) ? 0 : 1;
		$output['inbox_access']     = ( isset( $input['inbox_access'] ) && 'admins' === $input['inbox_access'] ) ? 'admins' : 'agents';

		$inbox_slug             = isset( $input['inbox_slug'] ) ? sanitize_title( $input['inbox_slug'] ) : '';
		$output['inbox_slug']   = '' !== $inbox_slug ? $inbox_slug : 'wplc-inbox';
		$output['inbox_title']  = isset( $input['inbox_title'] ) ? sanitize_text_field( $input['inbox_title'] ) : '';
		$output['inbox_intro']  = isset( $input['inbox_intro'] ) ? sanitize_textarea_field( $input['inbox_intro'] ) : '';

		if ( '' === $output['inbox_title'] ) {
			$output['inbox_title'] = __( 'Team inbox', 'wp-live-chat' );
		}

		$output['rating_enabled'] = empty( $input['rating_enabled'] ) ? 0 : 1;

		// Limited access: only the basic look and text may change.
		if ( ! WPLC_License::can_edit_all() ) {
			$stored = WPLC_DB::get_settings();
			$basic  = array(
				'enabled',
				'widget_title',
				'greeting',
				'accent_color',
				'launcher_color',
				'launcher_icon_color',
				'close_button_color',
				'launcher_icon',
				'launcher_shape',
				'launcher_animation',
				'position',
			);

			foreach ( $basic as $key ) {
				$stored[ $key ] = $output[ $key ];
			}

			return $stored;
		}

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

			<?php self::history_bar(); ?>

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
		$icons    = WPLC_DB::launcher_icons();
		$locked   = ! WPLC_License::can_edit_all();
		$contact  = WPLC_License::contact();

		$toggle = function ( $key, $label, $checked ) {
			printf(
				'<label class="wplc-toggle"><input type="hidden" name="wplc_settings[%1$s]" value="0"><input type="checkbox" name="wplc_settings[%1$s]" value="1" %2$s><span class="wplc-toggle-ui" aria-hidden="true"></span><span class="wplc-toggle-text">%3$s</span></label>',
				esc_attr( $key ),
				checked( 1, $checked, false ),
				esc_html( $label )
			);
		};
		?>
		<div class="wrap wplc-settings">
			<div class="wplc-settings-head">
				<div>
					<h1 class="wplc-admin-title"><?php esc_html_e( 'Live Chat settings', 'wp-live-chat' ); ?></h1>
					<p class="wplc-settings-sub"><?php esc_html_e( 'Shape the chat window, decide who can start a chat, and choose who gets the alerts.', 'wp-live-chat' ); ?></p>
				</div>
				<div class="wplc-settings-actions">
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-chats' ) ); ?>"><?php esc_html_e( 'Open conversations', 'wp-live-chat' ); ?></a>
					<button type="submit" form="wplc-settings-form" class="button button-primary"><?php esc_html_e( 'Save changes', 'wp-live-chat' ); ?></button>
				</div>
			</div>

			<?php if ( $locked ) : ?>
			<div class="wplc-lock-banner">
				<span class="dashicons dashicons-lock" aria-hidden="true"></span>
				<div>
					<strong><?php esc_html_e( 'Limited access', 'wp-live-chat' ); ?></strong>
					<p>
						<?php
						printf(
							/* translators: 1: contact name, 2: contact email */
							esc_html__( 'Without an active license you can change the basic look and text only. Advanced settings, extra agents and full history stay locked. Contact %1$s at %2$s to buy or renew a license.', 'wp-live-chat' ),
							esc_html( $contact['name'] ),
							'<a href="mailto:' . esc_attr( $contact['email'] ) . '">' . esc_html( $contact['email'] ) . '</a>'
						);
						?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-license' ) ); ?>"><?php esc_html_e( 'See plans', 'wp-live-chat' ); ?></a>
					</p>
				</div>
			</div>

			<?php endif; ?>

			<div class="wplc-settings-grid">
				<aside class="wplc-settings-side">
					<nav class="wplc-settings-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'wp-live-chat' ); ?>">
						<a href="#wplc-general" data-wplc-tab="wplc-general"><?php esc_html_e( 'General', 'wp-live-chat' ); ?></a>
						<a href="#wplc-appearance" data-wplc-tab="wplc-appearance"><?php esc_html_e( 'Appearance', 'wp-live-chat' ); ?></a>
						<a href="#wplc-visibility" data-wplc-tab="wplc-visibility"><?php esc_html_e( 'Where to show', 'wp-live-chat' ); ?></a>
						<a href="#wplc-before-chat" data-wplc-tab="wplc-before-chat"><?php esc_html_e( 'Before the chat', 'wp-live-chat' ); ?></a>
						<a href="#wplc-hours" data-wplc-tab="wplc-hours"><?php esc_html_e( 'Hours and auto-replies', 'wp-live-chat' ); ?></a>
						<a href="#wplc-alerts" data-wplc-tab="wplc-alerts"><?php esc_html_e( 'Alerts', 'wp-live-chat' ); ?></a>
						<a href="#wplc-inbox" data-wplc-tab="wplc-inbox"><?php esc_html_e( 'Team inbox', 'wp-live-chat' ); ?></a>
						<a href="#wplc-agent-tools" data-wplc-tab="wplc-agent-tools"><?php esc_html_e( 'Agent tools', 'wp-live-chat' ); ?></a>
						<a href="#wplc-agents" data-wplc-tab="wplc-agents"><?php esc_html_e( 'Agents', 'wp-live-chat' ); ?></a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-license' ) ); ?>"><?php esc_html_e( 'License', 'wp-live-chat' ); ?></a>
					</nav>
					<div id="wplc-license"><?php self::license_box(); ?></div>
				</aside>

				<form id="wplc-settings-form" class="wplc-settings-main" action="options.php" method="post">
					<?php settings_fields( 'wplc_settings_group' ); ?>

					<section class="wplc-card" id="wplc-general" data-wplc-panel="wplc-general">
						<header class="wplc-card-head">
							<h2><?php esc_html_e( 'General', 'wp-live-chat' ); ?></h2>
							<p><?php esc_html_e( 'Switch the chat on and write the words visitors see first.', 'wp-live-chat' ); ?></p>
						</header>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Chat widget', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'When it is off, no visitor sees the chat.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'enabled', __( 'Show the chat on this site', 'wp-live-chat' ), $settings['enabled'] ); ?>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-widget-title"><?php esc_html_e( 'Chat name', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Shown at the top of the chat window.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="text" id="wplc-widget-title" class="regular-text" name="wplc_settings[widget_title]" value="<?php echo esc_attr( $settings['widget_title'] ); ?>" maxlength="80" data-prev-title>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-greeting"><?php esc_html_e( 'Greeting', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Sent automatically when a visitor starts a chat. Leave it empty for none.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<textarea id="wplc-greeting" class="large-text" rows="2" name="wplc_settings[greeting]" data-prev-greeting><?php echo esc_textarea( $settings['greeting'] ); ?></textarea>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-away"><?php esc_html_e( 'Away notice', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Shown at the top of the chat while no agent is online.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<textarea id="wplc-away" class="large-text" rows="2" name="wplc_settings[away_message]"><?php echo esc_textarea( $settings['away_message'] ); ?></textarea>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-auto-open-delay"><?php esc_html_e( 'Auto-open delay', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Seconds to wait before the chat opens on its own. Set to 0 to turn it off.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="number" id="wplc-auto-open-delay" class="small-text" min="0" max="300" step="1" name="wplc_settings[auto_open_delay]" value="<?php echo esc_attr( $settings['auto_open_delay'] ); ?>">
								<span class="wplc-inline-note"><?php esc_html_e( 'seconds', 'wp-live-chat' ); ?></span>
							</div>
						</div>
					</section>

					<section class="wplc-card" id="wplc-appearance" data-wplc-panel="wplc-appearance">
						<header class="wplc-card-head">
							<h2><?php esc_html_e( 'Appearance', 'wp-live-chat' ); ?></h2>
							<p><?php esc_html_e( 'Pick the colours, the icon and the shape of the chat button.', 'wp-live-chat' ); ?></p>
						</header>

						<div class="wplc-preview" id="wplc-preview">
							<div class="wplc-preview-stage">
								<div class="wplc-preview-window">
									<div class="wplc-preview-head">
										<span class="wplc-preview-avatar" data-prev-avatar>H</span>
										<div class="wplc-preview-head-text">
											<strong data-prev-title-out><?php echo esc_html( $settings['widget_title'] ); ?></strong>
											<span class="wplc-preview-status"><span class="wplc-dot" aria-hidden="true"></span><?php esc_html_e( 'Online now', 'wp-live-chat' ); ?></span>
										</div>
									</div>
									<div class="wplc-preview-body">
										<span class="wplc-preview-bubble" data-prev-greeting-out><?php echo esc_html( $settings['greeting'] ); ?></span>
									</div>
								</div>
								<span class="wplc-preview-launcher" data-prev-launcher>
									<span class="wplc-preview-icon" data-prev-icon>
										<?php echo WPLC_Frontend::icon( $settings['launcher_icon'], 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static, trusted SVG. ?>
									</span>
								</span>
							</div>
							<p class="wplc-preview-note"><?php esc_html_e( 'Preview. The live button sits in the corner of the page.', 'wp-live-chat' ); ?></p>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-accent"><?php esc_html_e( 'Accent colour', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Header, visitor bubbles and buttons inside the chat.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="color" id="wplc-accent" name="wplc_settings[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" data-prev-accent>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-launcher-color"><?php esc_html_e( 'Button colour', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'The chat button in the corner of the site.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="color" id="wplc-launcher-color" name="wplc_settings[launcher_color]" value="<?php echo esc_attr( $settings['launcher_color'] ); ?>" data-prev-launcher-color>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-launcher-icon-color"><?php esc_html_e( 'Icon colour', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Colour of the icon on the chat button.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="color" id="wplc-launcher-icon-color" name="wplc_settings[launcher_icon_color]" value="<?php echo esc_attr( $settings['launcher_icon_color'] ); ?>" data-prev-ink>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-close-button-color"><?php esc_html_e( 'Close button colour', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Colour of the close button in the chat header.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="color" id="wplc-close-button-color" name="wplc_settings[close_button_color]" value="<?php echo esc_attr( $settings['close_button_color'] ); ?>">
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Button border', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'A ring around the chat button. Set the width to 0 to remove it.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<div class="wplc-border-row">
									<label class="screen-reader-text" for="wplc-launcher-border-width"><?php esc_html_e( 'Border width in pixels', 'wp-live-chat' ); ?></label>
									<input type="number" id="wplc-launcher-border-width" class="small-text" min="0" max="8" step="1" name="wplc_settings[launcher_border_width]" value="<?php echo esc_attr( $settings['launcher_border_width'] ); ?>" data-prev-border-width>
									<span class="wplc-inline-note"><?php esc_html_e( 'px', 'wp-live-chat' ); ?></span>
									<label class="screen-reader-text" for="wplc-launcher-border-color"><?php esc_html_e( 'Border colour', 'wp-live-chat' ); ?></label>
									<input type="color" id="wplc-launcher-border-color" name="wplc_settings[launcher_border_color]" value="<?php echo esc_attr( $settings['launcher_border_color'] ); ?>" data-prev-border-color>
								</div>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Hover colour', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Change the button colour when the mouse is over it. Leave it off to darken the button colour on hover.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<label class="wplc-switch">
									<input type="checkbox" name="wplc_settings[launcher_hover_enabled]" value="1" <?php checked( ! empty( $settings['launcher_hover_enabled'] ) ); ?> data-prev-hover-enabled>
									<span class="wplc-switch-track" aria-hidden="true"></span>
									<span class="wplc-switch-label"><?php esc_html_e( 'Use a custom hover colour', 'wp-live-chat' ); ?></span>
								</label>
								<input type="color" id="wplc-launcher-hover-color" name="wplc_settings[launcher_hover_color]" value="<?php echo esc_attr( $settings['launcher_hover_color'] ? $settings['launcher_hover_color'] : $settings['launcher_color'] ); ?>" data-prev-hover-color>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Icon hover colour', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Colour of the icon when the mouse is over the button. Leave it the same as the icon colour for no change.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="color" id="wplc-launcher-icon-hover-color" name="wplc_settings[launcher_icon_hover_color]" value="<?php echo esc_attr( $settings['launcher_icon_hover_color'] ? $settings['launcher_icon_hover_color'] : $settings['launcher_icon_color'] ); ?>" data-prev-icon-hover-color>
							</div>
						</div>

						<div class="wplc-field is-stacked">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Icon', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Choose the picture on the chat button.', 'wp-live-chat' ); ?></p>
							</div>
							<fieldset class="wplc-icon-grid">
								<legend class="screen-reader-text"><?php esc_html_e( 'Chat button icon', 'wp-live-chat' ); ?></legend>
								<?php foreach ( $icons as $icon_key => $icon_label ) : ?>
									<label class="wplc-icon-option">
										<input type="radio" name="wplc_settings[launcher_icon]" value="<?php echo esc_attr( $icon_key ); ?>" <?php checked( $settings['launcher_icon'], $icon_key ); ?> data-prev-icon-input>
										<span class="wplc-icon-tile">
											<?php echo WPLC_Frontend::icon( $icon_key, 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static, trusted SVG. ?>
										</span>
										<span class="wplc-icon-name"><?php echo esc_html( $icon_label ); ?></span>
									</label>
								<?php endforeach; ?>
							</fieldset>
						</div>

						<div class="wplc-field is-stacked">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Shape', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Round, or a rounded square.', 'wp-live-chat' ); ?></p>
							</div>
							<fieldset class="wplc-shape-grid">
								<legend class="screen-reader-text"><?php esc_html_e( 'Chat button shape', 'wp-live-chat' ); ?></legend>
								<label class="wplc-shape-option">
									<input type="radio" name="wplc_settings[launcher_shape]" value="circle" <?php checked( $settings['launcher_shape'], 'circle' ); ?> data-prev-shape>
									<span class="wplc-shape-tile is-circle" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Circle', 'wp-live-chat' ); ?></span>
								</label>
								<label class="wplc-shape-option">
									<input type="radio" name="wplc_settings[launcher_shape]" value="rounded" <?php checked( $settings['launcher_shape'], 'rounded' ); ?> data-prev-shape>
									<span class="wplc-shape-tile is-rounded" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Rounded square', 'wp-live-chat' ); ?></span>
								</label>
							</fieldset>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-launcher-animation"><?php esc_html_e( 'Animation', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Make the chat button move to catch attention. The animation stops when the chat is open.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<select id="wplc-launcher-animation" name="wplc_settings[launcher_animation]" data-prev-animation>
									<option value="ring" <?php selected( 'ring', $settings['launcher_animation'] ); ?>><?php esc_html_e( 'Ring', 'wp-live-chat' ); ?></option>
									<option value="bounce" <?php selected( 'bounce', $settings['launcher_animation'] ); ?>><?php esc_html_e( 'Up and down', 'wp-live-chat' ); ?></option>
									<option value="jiggle" <?php selected( 'jiggle', $settings['launcher_animation'] ); ?>><?php esc_html_e( 'Jiggle', 'wp-live-chat' ); ?></option>
									<option value="shake" <?php selected( 'shake', $settings['launcher_animation'] ); ?>><?php esc_html_e( 'Shake', 'wp-live-chat' ); ?></option>
									<option value="none" <?php selected( 'none', $settings['launcher_animation'] ); ?>><?php esc_html_e( 'None', 'wp-live-chat' ); ?></option>
								</select>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-position"><?php esc_html_e( 'Position', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Which corner holds the chat button.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<select id="wplc-position" name="wplc_settings[position]">
									<option value="right" <?php selected( 'right', $settings['position'] ); ?>><?php esc_html_e( 'Bottom right', 'wp-live-chat' ); ?></option>
									<option value="left" <?php selected( 'left', $settings['position'] ); ?>><?php esc_html_e( 'Bottom left', 'wp-live-chat' ); ?></option>
								</select>
							</div>
						</div>
					</section>

					<section class="wplc-card<?php echo $locked ? ' is-locked' : ''; ?>" id="wplc-visibility" data-wplc-panel="wplc-visibility"<?php echo $locked ? ' inert' : ''; ?>>
						<header class="wplc-card-head">
							<h2><?php esc_html_e( 'Where to show', 'wp-live-chat' ); ?></h2>
							<p><?php esc_html_e( 'Keep the chat on every page, or only where it helps.', 'wp-live-chat' ); ?></p>
						</header>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-display-mode"><?php esc_html_e( 'Show the chat on', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Pick a rule, then tick the pages below.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<select id="wplc-display-mode" name="wplc_settings[display_mode]">
									<option value="all" <?php selected( 'all', $settings['display_mode'] ); ?>><?php esc_html_e( 'All pages', 'wp-live-chat' ); ?></option>
									<option value="only" <?php selected( 'only', $settings['display_mode'] ); ?>><?php esc_html_e( 'Only these pages', 'wp-live-chat' ); ?></option>
									<option value="except" <?php selected( 'except', $settings['display_mode'] ); ?>><?php esc_html_e( 'All pages except these', 'wp-live-chat' ); ?></option>
								</select>
							</div>
						</div>

						<div class="wplc-field is-stacked">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Pages', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Used by the “only these” and “except these” rules.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="search" id="wplc-page-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search pages…', 'wp-live-chat' ); ?>" autocomplete="off">
								<fieldset class="wplc-pages">
									<legend class="screen-reader-text"><?php esc_html_e( 'Pages', 'wp-live-chat' ); ?></legend>
									<?php foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $wplc_page ) : ?>
										<label class="wplc-check">
											<input type="checkbox" name="wplc_settings[display_pages][]" value="<?php echo (int) $wplc_page->ID; ?>" <?php checked( in_array( (int) $wplc_page->ID, (array) $settings['display_pages'], true ) ); ?>>
											<?php echo esc_html( $wplc_page->post_title ); ?>
										</label>
									<?php endforeach; ?>
								</fieldset>
							</div>
						</div>
					</section>

					<section class="wplc-card<?php echo $locked ? ' is-locked' : ''; ?>" id="wplc-before-chat" data-wplc-panel="wplc-before-chat"<?php echo $locked ? ' inert' : ''; ?>>
						<header class="wplc-card-head">
							<h2><?php esc_html_e( 'Before the chat', 'wp-live-chat' ); ?></h2>
							<p><?php esc_html_e( 'Choose what a visitor tells you before the conversation starts.', 'wp-live-chat' ); ?></p>
						</header>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Contact form', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Off means a one-click chat: the visitor starts as a guest.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'show_contact_form', __( 'Ask for details before the chat starts', 'wp-live-chat' ), $settings['show_contact_form'] ); ?>
							</div>
						</div>

						<div class="wplc-field is-stacked">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Required fields', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Ticked fields must be filled in. The others stay optional.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<div class="wplc-toggle-row">
									<?php
									$toggle( 'require_name', __( 'First name', 'wp-live-chat' ), $settings['require_name'] );
									$toggle( 'require_last_name', __( 'Last name', 'wp-live-chat' ), $settings['require_last_name'] );
									$toggle( 'require_email', __( 'Email address', 'wp-live-chat' ), $settings['require_email'] );
									$toggle( 'require_phone', __( 'Contact number', 'wp-live-chat' ), $settings['require_phone'] );
									?>
								</div>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-contact-intro"><?php esc_html_e( 'Form introduction', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'A short line above the fields.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<textarea id="wplc-contact-intro" class="large-text" rows="2" name="wplc_settings[contact_intro]"><?php echo esc_textarea( $settings['contact_intro'] ); ?></textarea>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-poll"><?php esc_html_e( 'Refresh interval', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'How often an open chat looks for new messages. Lower is faster and uses more server time.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="number" id="wplc-poll" class="small-text" min="2" max="30" step="1" name="wplc_settings[poll_interval]" value="<?php echo esc_attr( $settings['poll_interval'] ); ?>">
								<span class="wplc-inline-note"><?php esc_html_e( 'seconds', 'wp-live-chat' ); ?></span>
							</div>
						</div>
					</section>

					<section class="wplc-card<?php echo $locked ? ' is-locked' : ''; ?>" id="wplc-hours" data-wplc-panel="wplc-hours"<?php echo $locked ? ' inert' : ''; ?>>
						<header class="wplc-card-head">
							<h2><?php esc_html_e( 'Hours and auto-replies', 'wp-live-chat' ); ?></h2>
							<p><?php esc_html_e( 'Set your opening hours and the replies that go out when nobody can answer.', 'wp-live-chat' ); ?></p>
						</header>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Business hours', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Outside these hours the chat shows the closed message.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'hours_enabled', __( 'Only take chats during business hours', 'wp-live-chat' ), $settings['hours_enabled'] ); ?>
							</div>
						</div>

						<div class="wplc-field is-stacked">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Weekly schedule', 'wp-live-chat' ); ?></span>
								<p class="wplc-help">
									<?php
									printf(
										/* translators: %s: timezone name */
										esc_html__( 'Times use the site timezone (%s). A close time earlier than the open time runs past midnight.', 'wp-live-chat' ),
										esc_html( wp_timezone_string() )
									);
									?>
								</p>
							</div>
							<div class="wplc-field-control">
								<table class="wplc-hours">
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
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-closed-message"><?php esc_html_e( 'Closed message', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Shown outside business hours. The next opening time is added for you.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<textarea id="wplc-closed-message" class="large-text" rows="2" name="wplc_settings[closed_message]"><?php echo esc_textarea( $settings['closed_message'] ); ?></textarea>
							</div>
						</div>

						<div class="wplc-field is-stacked">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Outside business hours', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Sent right after the greeting when someone writes while you are closed.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'offline_reply_enabled', __( 'Send an out-of-hours reply', 'wp-live-chat' ), $settings['offline_reply_enabled'] ); ?>
								<label class="screen-reader-text" for="wplc-offline-reply"><?php esc_html_e( 'Out-of-hours auto-reply', 'wp-live-chat' ); ?></label>
								<textarea id="wplc-offline-reply" class="large-text" rows="3" name="wplc_settings[offline_reply]"><?php echo esc_textarea( $settings['offline_reply'] ); ?></textarea>
							</div>
						</div>

						<div class="wplc-field is-stacked">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'When no agent is online', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Sent during business hours when nobody has the Conversations screen open.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'away_reply_enabled', __( 'Send an away reply', 'wp-live-chat' ), $settings['away_reply_enabled'] ); ?>
								<label class="screen-reader-text" for="wplc-away-reply"><?php esc_html_e( 'Away auto-reply', 'wp-live-chat' ); ?></label>
								<textarea id="wplc-away-reply" class="large-text" rows="3" name="wplc_settings[away_reply]"><?php echo esc_textarea( $settings['away_reply'] ); ?></textarea>
							</div>
						</div>
					</section>

					<section class="wplc-card<?php echo $locked ? ' is-locked' : ''; ?>" id="wplc-alerts" data-wplc-panel="wplc-alerts"<?php echo $locked ? ' inert' : ''; ?>>
						<header class="wplc-card-head">
							<h2><?php esc_html_e( 'Alerts', 'wp-live-chat' ); ?></h2>
							<p><?php esc_html_e( 'Learn about new chats and messages even when the dashboard is closed.', 'wp-live-chat' ); ?></p>
						</header>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-notify-email"><?php esc_html_e( 'Alert email address', 'wp-live-chat' ); ?></label>
								<p class="wplc-help">
									<?php
									printf(
										/* translators: %s: administrator email address */
										esc_html__( 'Where chat alerts go. Leave it empty to use the site administrator address (%s).', 'wp-live-chat' ),
										esc_html( (string) get_option( 'admin_email' ) )
									);
									?>
								</p>
							</div>
							<div class="wplc-field-control">
								<input type="email" id="wplc-notify-email" class="regular-text" name="wplc_settings[notify_email]" value="<?php echo esc_attr( $settings['notify_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'New chat', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Email the visitor name, email, phone and the page they started from.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'email_admin_on_new_chat', __( 'Email me when a chat starts while no agent is online', 'wp-live-chat' ), $settings['email_admin_on_new_chat'] ); ?>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'New message', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'One email per conversation every five minutes, so a busy chat does not fill your inbox.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'email_admin_on_new_message', __( 'Email me when a visitor sends a message while no agent is online', 'wp-live-chat' ), $settings['email_admin_on_new_message'] ); ?>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Sound', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Play a sound in the dashboard and show the unread count in the tab title.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'admin_sound', __( 'Play a sound for a new visitor message', 'wp-live-chat' ), $settings['admin_sound'] ); ?>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Ratings', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Ask for one to five stars after a chat is closed.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'rating_enabled', __( 'Ask visitors to rate the chat', 'wp-live-chat' ), $settings['rating_enabled'] ); ?>
							</div>
						</div>
					</section>

					<section class="wplc-card<?php echo $locked ? ' is-locked' : ''; ?>" id="wplc-inbox" data-wplc-panel="wplc-inbox"<?php echo $locked ? ' inert' : ''; ?>>
						<header class="wplc-card-head">
							<h2><?php esc_html_e( 'Team inbox', 'wp-live-chat' ); ?></h2>
							<p><?php esc_html_e( 'A plain page outside wp-admin where the chat team can read and answer chats. Sign-in is required.', 'wp-live-chat' ); ?></p>
						</header>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Inbox page', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'When it is off, the page answers with a short notice instead of the inbox.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'inbox_enabled', __( 'Show the team inbox page', 'wp-live-chat' ), $settings['inbox_enabled'] ); ?>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-inbox-slug"><?php esc_html_e( 'Page address', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'The last part of the link. Keep it private but easy to type for the team.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<div class="wplc-inbox-url">
									<span><?php echo esc_html( trailingslashit( home_url() ) ); ?></span>
									<input type="text" id="wplc-inbox-slug" name="wplc_settings[inbox_slug]" value="<?php echo esc_attr( $settings['inbox_slug'] ); ?>" class="regular-text" maxlength="60">
									<span>/</span>
								</div>
								<p class="wplc-inbox-live">
									<?php esc_html_e( 'Current link:', 'wp-live-chat' ); ?>
									<a href="<?php echo esc_url( WPLC_Inbox::url() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( WPLC_Inbox::url() ); ?></a>
									<a class="button button-small" href="<?php echo esc_url( WPLC_Inbox::url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open inbox', 'wp-live-chat' ); ?></a>
								</p>
								<p class="wplc-help"><?php esc_html_e( 'The new address works after you save. Old links stop working.', 'wp-live-chat' ); ?></p>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-inbox-title"><?php esc_html_e( 'Page name', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Shown in the tab title and the header.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<input type="text" id="wplc-inbox-title" class="regular-text" name="wplc_settings[inbox_title]" value="<?php echo esc_attr( $settings['inbox_title'] ); ?>" maxlength="60">
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-inbox-intro"><?php esc_html_e( 'Empty screen text', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Shown before an agent picks a conversation.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<textarea id="wplc-inbox-intro" class="large-text" rows="2" name="wplc_settings[inbox_intro]"><?php echo esc_textarea( $settings['inbox_intro'] ); ?></textarea>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-inbox-access"><?php esc_html_e( 'Who can open it', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'Everyone else sees a short notice, even when signed in.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<select id="wplc-inbox-access" name="wplc_settings[inbox_access]">
									<option value="agents" <?php selected( 'agents', $settings['inbox_access'] ); ?>><?php esc_html_e( 'Chat agents and administrators', 'wp-live-chat' ); ?></option>
									<option value="admins" <?php selected( 'admins', $settings['inbox_access'] ); ?>><?php esc_html_e( 'Administrators only', 'wp-live-chat' ); ?></option>
								</select>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Lead stage', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Show the lead stage menu above the reply box.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'inbox_show_leads', __( 'Let agents change the lead stage', 'wp-live-chat' ), $settings['inbox_show_leads'] ); ?>
							</div>
						</div>
					</section>

					<section class="wplc-card<?php echo $locked ? ' is-locked' : ''; ?>" id="wplc-agent-tools" data-wplc-panel="wplc-agent-tools"<?php echo $locked ? ' inert' : ''; ?>>
						<header class="wplc-card-head">
							<h2><?php esc_html_e( 'Agent tools', 'wp-live-chat' ); ?></h2>
							<p><?php esc_html_e( 'Replies your agents can insert with one click.', 'wp-live-chat' ); ?></p>
						</header>

						<div class="wplc-field is-stacked">
							<div class="wplc-field-label">
								<label class="wplc-field-title" for="wplc-quick-replies"><?php esc_html_e( 'Quick replies', 'wp-live-chat' ); ?></label>
								<p class="wplc-help"><?php esc_html_e( 'One reply per line, up to 30.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<textarea id="wplc-quick-replies" class="large-text" rows="4" name="wplc_settings[quick_replies]"><?php echo esc_textarea( $settings['quick_replies'] ); ?></textarea>
							</div>
						</div>

						<div class="wplc-field">
							<div class="wplc-field-label">
								<span class="wplc-field-title"><?php esc_html_e( 'Remove data on delete', 'wp-live-chat' ); ?></span>
								<p class="wplc-help"><?php esc_html_e( 'Delete all conversations and settings when the plugin is deleted.', 'wp-live-chat' ); ?></p>
							</div>
							<div class="wplc-field-control">
								<?php $toggle( 'delete_data', __( 'Delete everything on uninstall', 'wp-live-chat' ), $settings['delete_data'] ); ?>
							</div>
						</div>
					</section>

					<div class="wplc-settings-save">
						<?php submit_button( __( 'Save changes', 'wp-live-chat' ), 'primary', 'submit', false ); ?>
					</div>
				</form>
			</div>

			<?php self::render_agents_section(); ?>

			<script>
			(function () {
				var settings = document.querySelector('.wplc-settings');
				var tabs = document.querySelectorAll('[data-wplc-tab]');

				if (settings && tabs.length) {
					settings.classList.add('is-tabbed');

					var showTab = function (id) {
						Array.prototype.forEach.call(document.querySelectorAll('[data-wplc-panel]'), function (panel) {
							panel.classList.toggle('is-active', panel.getAttribute('data-wplc-panel') === id);
						});
						Array.prototype.forEach.call(tabs, function (tab) {
							tab.classList.toggle('is-active', tab.getAttribute('data-wplc-tab') === id);
						});
						var saveRow = document.querySelector('.wplc-settings-save');
						if (saveRow) {
							saveRow.style.display = 'wplc-agents' === id ? 'none' : '';
						}
					};

					Array.prototype.forEach.call(tabs, function (tab) {
						tab.addEventListener('click', function (event) {
							event.preventDefault();
							var id = tab.getAttribute('data-wplc-tab');
							showTab(id);
							if (window.history && window.history.replaceState) {
								window.history.replaceState(null, '', '#' + id);
							}
						});
					});

					var hash = (window.location.hash || '').replace('#', '').replace(/[^a-z0-9-]/gi, '');
					showTab(hash && document.querySelector('[data-wplc-panel="' + hash + '"]') ? hash : tabs[0].getAttribute('data-wplc-tab'));
				}

				var preview = document.getElementById('wplc-preview');

				if (preview) {
					var accent = document.getElementById('wplc-accent');
					var launcherColor = document.getElementById('wplc-launcher-color');
					var ink = document.getElementById('wplc-launcher-icon-color');
					var animation = document.getElementById('wplc-launcher-animation');
					var borderWidth = document.getElementById('wplc-launcher-border-width');
					var borderColor = document.getElementById('wplc-launcher-border-color');
					var hoverEnabled = document.querySelector('[data-prev-hover-enabled]');
					var hoverColor = document.getElementById('wplc-launcher-hover-color');
					var launcher = preview.querySelector('[data-prev-launcher]');
					var iconSlot = preview.querySelector('[data-prev-icon]');
					var titleInput = document.querySelector('[data-prev-title]');
					var greetingInput = document.querySelector('[data-prev-greeting]');
					var avatar = preview.querySelector('[data-prev-avatar]');
					var titleOut = preview.querySelector('[data-prev-title-out]');
					var greetingOut = preview.querySelector('[data-prev-greeting-out]');

					function paint() {
						if (accent) {
							preview.style.setProperty('--p-accent', accent.value);
							if (avatar && titleInput) {
								avatar.textContent = (titleInput.value || '?').trim().charAt(0).toUpperCase() || '?';
							}
						}
						if (launcherColor) {
							preview.style.setProperty('--p-launcher', launcherColor.value);
						}
						if (ink) {
							preview.style.setProperty('--p-ink', ink.value);
						}
						if (launcher) {
							var shape = document.querySelector('[data-prev-shape]:checked');
							launcher.style.borderRadius = shape && 'rounded' === shape.value ? '18px' : '50%';

							var width = borderWidth ? Math.max(0, Math.min(8, parseInt(borderWidth.value, 10) || 0)) : 0;
							launcher.style.border = width + 'px solid ' + (borderColor ? borderColor.value : '#ffffff');

							launcher.classList.remove('wplc-preview-anim-ring', 'wplc-preview-anim-bounce', 'wplc-preview-anim-jiggle', 'wplc-preview-anim-shake');
							if (animation && 'none' !== animation.value) {
								launcher.classList.add('wplc-preview-anim-' + animation.value);
							}

							if (hoverEnabled && hoverEnabled.checked && hoverColor) {
								launcher.dataset.hoverColor = hoverColor.value;
							} else {
								delete launcher.dataset.hoverColor;
							}
						}
					}

					[accent, launcherColor, ink, borderWidth, borderColor, hoverColor, animation].forEach(function (input) {
						if (input) {
							input.addEventListener('input', paint);
							input.addEventListener('change', paint);
						}
					});
					if (hoverEnabled) {
						hoverEnabled.addEventListener('change', paint);
					}

					// hover preview
					if (launcher) {
						launcher.addEventListener('mouseenter', function () {
							if (launcher.dataset.hoverColor) {
								launcher.dataset.prevBg = launcher.style.background || '';
								launcher.style.background = launcher.dataset.hoverColor;
							} else {
								launcher.style.filter = 'brightness(0.88)';
							}
						});
						launcher.addEventListener('mouseleave', function () {
							if (launcher.dataset.hoverColor) {
								launcher.style.background = launcher.dataset.prevBg || '';
							} else {
								launcher.style.filter = '';
							}
						});
					}

					[accent, launcherColor, ink, borderWidth, borderColor].forEach(function (input) {
						if (input) {
							input.addEventListener('input', paint);
							input.addEventListener('change', paint);
						}
					});

					Array.prototype.forEach.call(document.querySelectorAll('[data-prev-icon-input]'), function (radio) {
						radio.addEventListener('change', function () {
							var svg = radio.parentNode.querySelector('.wplc-icon-tile svg');
							if (svg && iconSlot) {
								var clone = svg.cloneNode(true);
								clone.setAttribute('width', '24');
								clone.setAttribute('height', '24');
								iconSlot.innerHTML = '';
								iconSlot.appendChild(clone);
							}
						});
					});

					Array.prototype.forEach.call(document.querySelectorAll('[data-prev-shape]'), function (radio) {
						radio.addEventListener('change', paint);
					});

					if (titleInput && titleOut) {
						titleInput.addEventListener('input', function () {
							titleOut.textContent = titleInput.value;
							paint();
						});
					}

					if (greetingInput && greetingOut) {
						greetingInput.addEventListener('input', function () {
							greetingOut.textContent = greetingInput.value;
						});
					}

					paint();
				}

				var search = document.getElementById('wplc-page-search');
				var pages = document.querySelector('.wplc-pages');

				if (search && pages) {
					search.addEventListener('input', function () {
						var query = search.value.toLowerCase().trim();
						Array.prototype.forEach.call(pages.querySelectorAll('label.wplc-check'), function (label) {
							label.style.display = (!query || label.textContent.toLowerCase().indexOf(query) !== -1) ? '' : 'none';
						});
					});
				}
			})();
			</script>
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
			'password' => array( 'success', __( 'Password updated.', 'wp-live-chat' ) ),
			'weakpass' => array( 'error', __( 'Choose a password with at least 8 characters.', 'wp-live-chat' ) ),
			'nomatch'  => array( 'error', __( 'The two passwords do not match.', 'wp-live-chat' ) ),
			'missing' => array( 'error', __( 'No WordPress user matches that email address or username.', 'wp-live-chat' ) ),
			'exists'  => array( 'error', __( 'That username or email address is already in use.', 'wp-live-chat' ) ),
			'invalid' => array( 'error', __( 'Enter a valid username and email address.', 'wp-live-chat' ) ),
			'weak'    => array( 'error', __( 'Choose a password with at least 8 characters.', 'wp-live-chat' ) ),
			'self'    => array( 'error', __( 'You cannot remove your own agent access.', 'wp-live-chat' ) ),
			'admin'   => array( 'error', __( 'Administrators keep chat access through their role, so it cannot be removed here.', 'wp-live-chat' ) ),
			'locked'  => array( 'error', __( 'Agent changes need an active license. Contact the developer to renew.', 'wp-live-chat' ) ),
			'limit'   => array( 'error', __( 'This plan is full. Upgrade the license to add more agents.', 'wp-live-chat' ) ),
		);
		?>
		<div class="card wplc-agents wplc-card" id="wplc-agents" data-wplc-panel="wplc-agents">
			<h2><?php esc_html_e( 'Agents and users', 'wp-live-chat' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Agents can open the Conversations screen and reply to visitors. Add an existing WordPress user, create a new account, change the name shown in the dashboard and on replies, or remove access.', 'wp-live-chat' ); ?></p>

			<?php $wplc_agent_limit = WPLC_License::agent_limit(); ?>
			<?php if ( ! WPLC_License::can_edit_all() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Agent changes need an active license. Renew the license to add or remove agents.', 'wp-live-chat' ); ?></p></div>
			<?php elseif ( 0 < $wplc_agent_limit ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: 1: agents used, 2: agent limit */
						esc_html__( 'Plan limit: %1$s of %2$s agent places used.', 'wp-live-chat' ),
						esc_html( number_format_i18n( count( $agents ) ) ),
						esc_html( number_format_i18n( $wplc_agent_limit ) )
					);
					?>
				</p>
			<?php endif; ?>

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

			<h3><?php esc_html_e( 'Change a password', 'wp-live-chat' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Set a new password for an agent. The new password must have at least 8 characters.', 'wp-live-chat' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wplc-agent-add">
				<input type="hidden" name="action" value="wplc_change_agent_password">
				<?php wp_nonce_field( 'wplc_agents' ); ?>
				<p>
					<label class="screen-reader-text" for="wplc-pw-user"><?php esc_html_e( 'Agent', 'wp-live-chat' ); ?></label>
					<select id="wplc-pw-user" name="user_id" class="regular-text">
						<?php foreach ( $agents as $agent ) : ?>
							<option value="<?php echo (int) $agent->ID; ?>"><?php echo esc_html( $agent->display_name . ' (' . $agent->user_login . ')' ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label class="screen-reader-text" for="wplc-pw-new"><?php esc_html_e( 'New password', 'wp-live-chat' ); ?></label>
					<input type="password" id="wplc-pw-new" class="regular-text" name="wplc_agent_password_new" placeholder="<?php esc_attr_e( 'New password (at least 8 characters)', 'wp-live-chat' ); ?>" autocomplete="new-password">
				</p>
				<p>
					<label class="screen-reader-text" for="wplc-pw-confirm"><?php esc_html_e( 'Confirm password', 'wp-live-chat' ); ?></label>
					<input type="password" id="wplc-pw-confirm" class="regular-text" name="wplc_agent_password_confirm" placeholder="<?php esc_attr_e( 'Confirm new password', 'wp-live-chat' ); ?>" autocomplete="new-password">
				</p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Change password', 'wp-live-chat' ); ?></button>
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

		if ( ! WPLC_License::can_edit_all() ) {
			self::agent_redirect( 'locked' );
		}
	}

	/**
	 * Whether the plan has room for one more agent.
	 *
	 * @return bool
	 */
	private static function agent_room() {
		$limit = WPLC_License::agent_limit();

		if ( 0 === $limit ) {
			return true;
		}

		return count( self::agent_users() ) < $limit;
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

		if ( ! user_can( $user, 'wplc_manage_chats' ) && ! self::agent_room() ) {
			self::agent_redirect( 'limit' );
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

		if ( ! self::agent_room() ) {
			self::agent_redirect( 'limit' );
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
	 * Change an agent's password.
	 *
	 * @return void
	 */
	public static function handle_change_agent_password() {
		self::guard_agent_request();

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$new     = isset( $_POST['wplc_agent_password_new'] ) ? (string) wp_unslash( $_POST['wplc_agent_password_new'] ) : '';
		$confirm = isset( $_POST['wplc_agent_password_confirm'] ) ? (string) wp_unslash( $_POST['wplc_agent_password_confirm'] ) : '';

		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			self::agent_redirect( 'invalid' );
		}

		if ( strlen( $new ) < 8 ) {
			self::agent_redirect( 'weakpass' );
		}

		if ( $new !== $confirm ) {
			self::agent_redirect( 'nomatch' );
		}

		wp_set_password( $new, $user_id );

		self::agent_redirect( 'password' );
	}

	private static function license_box() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$valid   = WPLC_License::is_valid();
		$serial  = WPLC_License::serial();
		$plan    = WPLC_License::plan();
		$days    = WPLC_License::days_left();
		$expires = WPLC_License::expires();
		?>
		<div class="card wplc-license">
			<h2><?php esc_html_e( 'License', 'wp-live-chat' ); ?></h2>

			<p class="wplc-license-line">
				<?php if ( $valid ) : ?>
					<span class="wplc-license-state is-active"><?php echo esc_html( $plan['label'] ); ?></span>
					<span class="wplc-license-days">
						<?php
						printf(
							/* translators: %s: number of days */
							esc_html( _n( '%s day left', '%s days left', $days, 'wp-live-chat' ) ),
							esc_html( number_format_i18n( $days ) )
						);
						?>
					</span>
				<?php elseif ( '' !== $serial ) : ?>
					<span class="wplc-license-state is-expired"><?php esc_html_e( 'Expired', 'wp-live-chat' ); ?></span>
				<?php else : ?>
					<span class="wplc-license-state is-empty"><?php esc_html_e( 'Not activated', 'wp-live-chat' ); ?></span>
				<?php endif; ?>
			</p>

			<?php if ( $expires > 0 ) : ?>
				<p class="wplc-license-contact">
					<?php
					printf(
						/* translators: %s: date */
						esc_html__( 'Until %s', 'wp-live-chat' ),
						esc_html( wp_date( (string) get_option( 'date_format' ), $expires ) )
					);
					?>
				</p>
			<?php endif; ?>

			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-license' ) ); ?>"><?php esc_html_e( 'Manage license', 'wp-live-chat' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * License tab: current plan, usage, plans and the activation form.
	 *
	 * @return void
	 */
	public static function render_license_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change the license.', 'wp-live-chat' ) );
		}

		$valid     = WPLC_License::is_valid();
		$serial    = WPLC_License::serial();
		$expires   = WPLC_License::expires();
		$days      = WPLC_License::days_left();
		$plan      = WPLC_License::plan();
		$plans     = WPLC_License::plans();
		$contact   = WPLC_License::contact();
		$agents    = count( self::agent_users() );
		$limit     = (int) $plan['agents'];
		$history   = (int) $plan['history'];
		$hidden    = WPLC_DB::hidden_count();
		$notice    = isset( $_GET['wplc_license_notice'] ) ? sanitize_key( wp_unslash( $_GET['wplc_license_notice'] ) ) : '';
		$state     = $valid ? 'active' : ( '' !== $serial ? 'expired' : 'empty' );
		?>
		<div class="wrap wplc-license-page">
			<div class="wplc-settings-head">
				<div>
					<h1 class="wplc-admin-title"><?php esc_html_e( 'License', 'wp-live-chat' ); ?></h1>
					<p class="wplc-settings-sub"><?php esc_html_e( 'Your plan, what it includes, and how to renew it.', 'wp-live-chat' ); ?></p>
				</div>
				<div class="wplc-settings-actions">
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-settings' ) ); ?>"><?php esc_html_e( 'Settings', 'wp-live-chat' ); ?></a>
					<a class="button button-primary" href="<?php echo esc_url( WPLC_License::purchase_url( $plan['key'] ? $plan['key'] : 'growth' ) ); ?>"><?php esc_html_e( 'Renew or upgrade', 'wp-live-chat' ); ?></a>
				</div>
			</div>

			<?php if ( 'activated' === $notice ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Serial number activated. Thank you!', 'wp-live-chat' ); ?></p></div>
			<?php elseif ( 'invalid' === $notice ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'That serial number is not valid. Check it and try again.', 'wp-live-chat' ); ?></p></div>
			<?php elseif ( 'expired' === $notice ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'That serial number has expired. Use a current one.', 'wp-live-chat' ); ?></p></div>
			<?php elseif ( 'removed' === $notice ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Serial number removed from this site.', 'wp-live-chat' ); ?></p></div>
			<?php endif; ?>

			<div class="wplc-license-grid">
				<section class="wplc-card wplc-license-current is-<?php echo esc_attr( $state ); ?>">
					<div class="wplc-license-current-head">
						<div>
							<span class="wplc-license-kicker"><?php esc_html_e( 'Current plan', 'wp-live-chat' ); ?></span>
							<h2><?php echo esc_html( $valid ? $plan['label'] : ( 'expired' === $state ? __( 'Expired', 'wp-live-chat' ) : __( 'No plan yet', 'wp-live-chat' ) ) ); ?></h2>
						</div>
						<?php if ( $valid ) : ?>
							<p class="wplc-license-price">
								<span class="wplc-license-currency"><?php echo esc_html( $plan['currency'] ); ?></span>
								<span class="wplc-license-amount"><?php echo esc_html( $plan['price'] ); ?></span>
								<span class="wplc-license-period"><?php echo esc_html( $plan['period'] ); ?></span>
							</p>
						<?php endif; ?>
					</div>

					<dl class="wplc-license-rows">
						<div>
							<dt><?php esc_html_e( 'Status', 'wp-live-chat' ); ?></dt>
							<dd>
								<?php if ( $valid ) : ?>
									<span class="wplc-badge is-good"><?php esc_html_e( 'Active', 'wp-live-chat' ); ?></span>
								<?php elseif ( 'expired' === $state ) : ?>
									<span class="wplc-badge is-warn"><?php esc_html_e( 'Limited access', 'wp-live-chat' ); ?></span>
								<?php else : ?>
									<span class="wplc-badge is-muted"><?php esc_html_e( 'Not activated', 'wp-live-chat' ); ?></span>
								<?php endif; ?>
							</dd>
						</div>
						<div>
							<dt><?php esc_html_e( 'Serial number', 'wp-live-chat' ); ?></dt>
							<dd><?php echo '' !== $serial ? '<code>' . esc_html( WPLC_License::format( $serial ) ) . '</code>' : '—'; ?></dd>
						</div>
						<div>
							<dt><?php esc_html_e( 'Expires', 'wp-live-chat' ); ?></dt>
							<dd>
								<?php
								if ( $expires > 0 ) {
									echo esc_html( wp_date( (string) get_option( 'date_format' ), $expires ) );
									if ( $valid ) {
										printf(
											/* translators: %s: number of days */
											esc_html( ' · ' . _n( '%s day left', '%s days left', $days, 'wp-live-chat' ) ),
											esc_html( number_format_i18n( $days ) )
										);
									}
								} else {
									echo '—';
								}
								?>
							</dd>
						</div>
						<div>
							<dt><?php esc_html_e( 'History shown', 'wp-live-chat' ); ?></dt>
							<dd>
								<?php
								$shown = WPLC_License::history_days();
								echo esc_html( 0 === $shown ? __( 'Everything', 'wp-live-chat' ) : sprintf( _n( '%d day', '%d days', $shown, 'wp-live-chat' ), $shown ) );

								if ( $hidden > 0 ) {
									printf(
										/* translators: %s: number of records */
										esc_html( ' · ' . _n( '%s record hidden', '%s records hidden', $hidden, 'wp-live-chat' ) ),
										esc_html( number_format_i18n( $hidden ) )
									);
								}
								?>
							</dd>
						</div>
						<div>
							<dt><?php esc_html_e( 'Agents', 'wp-live-chat' ); ?></dt>
							<dd>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: agents used, 2: agent limit */
										__( '%1$s of %2$s places used', 'wp-live-chat' ),
										number_format_i18n( $agents ),
										$valid && $limit > 0 ? number_format_i18n( $limit ) : ( $valid ? __( 'unlimited', 'wp-live-chat' ) : '0' )
									)
								);
								?>
							</dd>
						</div>
						<div>
							<dt><?php esc_html_e( 'Full leads archive', 'wp-live-chat' ); ?></dt>
							<dd><?php echo WPLC_License::full_leads_allowed() ? esc_html__( 'Open', 'wp-live-chat' ) : esc_html__( 'Locked', 'wp-live-chat' ); ?></dd>
						</div>
					</dl>

					<?php if ( $valid && 0 < $days ) : ?>
						<div class="wplc-license-bar" aria-hidden="true">
							<span style="width:<?php echo esc_attr( max( 4, min( 100, (int) round( $days / 365 * 100 ) ) ) ); ?>%"></span>
						</div>
					<?php endif; ?>

					<p class="wplc-license-note">
						<?php
						if ( $valid ) {
							esc_html_e( 'Everything on this plan is open: settings, agents and the lead archive.', 'wp-live-chat' );
						} else {
							esc_html_e( 'Without an active serial only basic settings change, agents stay locked, and older history is hidden but kept in your database.', 'wp-live-chat' );
						}
						?>
					</p>
				</section>

				<section class="wplc-card wplc-license-activate">
					<header class="wplc-card-head">
						<h2><?php esc_html_e( 'Activate a serial', 'wp-live-chat' ); ?></h2>
						<p><?php esc_html_e( 'Paste the serial number you received. It works offline on this site.', 'wp-live-chat' ); ?></p>
					</header>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wplc-license-form">
						<input type="hidden" name="action" value="wplc_license">
						<?php wp_nonce_field( 'wplc_license' ); ?>
						<label class="screen-reader-text" for="wplc-serial"><?php esc_html_e( 'Serial number', 'wp-live-chat' ); ?></label>
						<input type="text" id="wplc-serial" name="wplc_serial" placeholder="WPLC-XXXXX-XXXXX-XXXXX-XXXXX" autocomplete="off" spellcheck="false">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Activate', 'wp-live-chat' ); ?></button>
						<?php if ( '' !== $serial ) : ?>
							<button type="submit" class="button-link wplc-license-remove" name="wplc_remove" value="1"><?php esc_html_e( 'Remove serial', 'wp-live-chat' ); ?></button>
						<?php endif; ?>
					</form>

					<div class="wplc-license-help">
						<p>
							<?php
							printf(
								/* translators: 1: contact name, 2: contact email */
								esc_html__( 'Need a serial? Contact %1$s at %2$s.', 'wp-live-chat' ),
								esc_html( $contact['name'] ),
								'<a href="mailto:' . esc_attr( $contact['email'] ) . '">' . esc_html( $contact['email'] ) . '</a>'
							);
							?>
						</p>
						<p>
							<?php
							printf(
								/* translators: 1: contact name, 2: contact email */
								esc_html__( 'Send your site address and the plan you want to %2$s. %1$s replies with the serial and payment details.', 'wp-live-chat' ),
								esc_html( $contact['name'] ),
								'<a href="mailto:' . esc_attr( $contact['email'] ) . '">' . esc_html( $contact['email'] ) . '</a>'
							);
							?>
						</p>
					</div>
				</section>
			</div>

			<div class="wplc-plans-head">
				<h2 class="wplc-plans-title"><?php esc_html_e( 'Plans', 'wp-live-chat' ); ?></h2>
				<p><?php esc_html_e( 'Prices are per site, per month, in AUD. Change plan any time by activating a new serial.', 'wp-live-chat' ); ?></p>
			</div>

			<?php self::plan_cards(); ?>

			<section class="wplc-card wplc-license-faq">
				<header class="wplc-card-head">
					<h2><?php esc_html_e( 'What happens without an active license', 'wp-live-chat' ); ?></h2>
					<p><?php esc_html_e( 'Nothing is deleted. Your chats and leads stay in the database.', 'wp-live-chat' ); ?></p>
				</header>
				<ul class="wplc-license-list">
					<li><strong><?php esc_html_e( 'Basic settings only', 'wp-live-chat' ); ?></strong> — <?php esc_html_e( 'name, greeting, colours, icon, shape and position still save.', 'wp-live-chat' ); ?></li>
					<li><strong><?php esc_html_e( 'History window', 'wp-live-chat' ); ?></strong> — <?php esc_html_e( 'the last 30 days for 30 days after expiry, then the last 15 days.', 'wp-live-chat' ); ?></li>
					<li><strong><?php esc_html_e( 'Older records', 'wp-live-chat' ); ?></strong> — <?php esc_html_e( 'kept, but hidden from the lists and ready when you renew.', 'wp-live-chat' ); ?></li>
					<li><strong><?php esc_html_e( 'Agents and the full archive', 'wp-live-chat' ); ?></strong> — <?php esc_html_e( 'locked until a current serial is active.', 'wp-live-chat' ); ?></li>
				</ul>
			</section>
		</div>
		<?php
	}

	/**
	 * Licence window bar: how much history the site can still see.
	 *
	 * @return void
	 */
	private static function history_bar() {
		$days   = WPLC_License::history_days();
		$hidden = WPLC_DB::hidden_count();

		if ( 0 === $days && 0 === $hidden ) {
			return;
		}

		$contact = WPLC_License::contact();
		?>
		<div class="wplc-history-bar<?php echo WPLC_License::is_valid() ? '' : ' is-limited'; ?>">
			<span class="dashicons dashicons-lock" aria-hidden="true"></span>
			<p>
				<?php
				if ( WPLC_License::is_valid() ) {
					printf(
						/* translators: 1: number of days, 2: number of hidden rows */
						esc_html__( 'This plan shows the last %1$s. %2$s older records are stored but hidden.', 'wp-live-chat' ),
						esc_html( sprintf( _n( '%d day', '%d days', $days, 'wp-live-chat' ), $days ) ),
						esc_html( number_format_i18n( $hidden ) )
					);
				} else {
					printf(
						/* translators: 1: number of days, 2: number of hidden rows */
						esc_html__( 'The license is limited, so only the last %1$s is shown. %2$s older records are stored but hidden.', 'wp-live-chat' ),
						esc_html( sprintf( _n( '%d day', '%d days', $days, 'wp-live-chat' ), $days ) ),
						esc_html( number_format_i18n( $hidden ) )
					);
				}
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-full-leads' ) ); ?>"><?php esc_html_e( 'Unlock the full archive', 'wp-live-chat' ); ?></a>.
				<?php
				printf(
					/* translators: 1: contact name, 2: contact email */
					esc_html__( 'Or contact %1$s at %2$s.', 'wp-live-chat' ),
					esc_html( $contact['name'] ),
					'<a href="mailto:' . esc_attr( $contact['email'] ) . '">' . esc_html( $contact['email'] ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Plan cards used on the Full leads screen.
	 *
	 * @return void
	 */
	private static function plan_cards() {
		$plans   = WPLC_License::plans();
		$current = WPLC_License::plan_key();
		$contact = WPLC_License::contact();
		?>
		<div class="wplc-plans">
			<?php foreach ( $plans as $key => $plan ) : ?>
				<div class="wplc-plan<?php echo ! empty( $plan['popular'] ) ? ' is-popular' : ''; ?><?php echo $current === $key ? ' is-current' : ''; ?>">
					<?php if ( ! empty( $plan['popular'] ) ) : ?>
						<span class="wplc-plan-badge"><?php esc_html_e( 'Most popular', 'wp-live-chat' ); ?></span>
					<?php endif; ?>
					<h3><?php echo esc_html( $plan['label'] ); ?></h3>
					<p class="wplc-plan-price">
						<span class="wplc-plan-currency"><?php echo esc_html( $plan['currency'] ); ?></span>
						<span class="wplc-plan-amount"><?php echo esc_html( $plan['price'] ); ?></span>
						<span class="wplc-plan-period"><?php echo esc_html( $plan['period'] ); ?></span>
					</p>
					<ul class="wplc-plan-list">
						<?php foreach ( $plan['features'] as $feature ) : ?>
							<li><?php echo esc_html( $feature ); ?></li>
						<?php endforeach; ?>
					</ul>
					<?php if ( $current === $key ) : ?>
						<span class="button wplc-plan-button is-disabled"><?php esc_html_e( 'Your plan', 'wp-live-chat' ); ?></span>
					<?php else : ?>
						<a class="button button-primary wplc-plan-button" href="<?php echo esc_url( WPLC_License::purchase_url( $key ) ); ?>">
							<?php
							printf(
								/* translators: %s: plan name */
								esc_html__( 'Buy %s', 'wp-live-chat' ),
								esc_html( $plan['label'] )
							);
							?>
						</a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="wplc-plans-note">
			<?php
			printf(
				/* translators: 1: contact name, 2: contact email */
				esc_html__( 'Every purchase is handled by %1$s. Email %2$s and you get a serial number to activate above.', 'wp-live-chat' ),
				esc_html( $contact['name'] ),
				'<a href="mailto:' . esc_attr( $contact['email'] ) . '">' . esc_html( $contact['email'] ) . '</a>'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Full leads screen: the complete archive, or the plan paywall.
	 *
	 * @return void
	 */
	public static function render_full_leads() {
		if ( ! current_user_can( 'wplc_manage_chats' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view leads.', 'wp-live-chat' ) );
		}

		$allowed = WPLC_License::full_leads_allowed();
		$contact = WPLC_License::contact();
		?>
		<div class="wrap wplc-full-leads">
			<div class="wplc-settings-head">
				<div>
					<h1 class="wplc-admin-title"><?php esc_html_e( 'Full leads', 'wp-live-chat' ); ?></h1>
					<p class="wplc-settings-sub"><?php esc_html_e( 'Every lead this site has ever recorded, with no history limit.', 'wp-live-chat' ); ?></p>
				</div>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-leads' ) ); ?>"><?php esc_html_e( 'Back to leads', 'wp-live-chat' ); ?></a>
			</div>

			<?php if ( ! $allowed ) : ?>
				<div class="wplc-paywall">
					<div class="wplc-paywall-copy">
						<span class="wplc-paywall-tag">
							<span class="dashicons dashicons-lock" aria-hidden="true"></span>
							<?php esc_html_e( 'Locked', 'wp-live-chat' ); ?>
						</span>
						<h2><?php esc_html_e( 'The full archive is part of Growth and Pro', 'wp-live-chat' ); ?></h2>
						<p>
							<?php
							printf(
								/* translators: %s: number of hidden rows */
								esc_html__( '%s older records are stored in your database but hidden by the current license. Upgrade to open the whole archive, or start a new plan when you are ready.', 'wp-live-chat' ),
								esc_html( number_format_i18n( WPLC_DB::hidden_count() ) )
							);
							?>
						</p>
						<p class="wplc-paywall-contact">
							<?php
							printf(
								/* translators: 1: contact name, 2: contact email */
								esc_html__( 'Contact %1$s at %2$s to buy a license.', 'wp-live-chat' ),
								esc_html( $contact['name'] ),
								'<a href="mailto:' . esc_attr( $contact['email'] ) . '">' . esc_html( $contact['email'] ) . '</a>'
							);
							?>
						</p>
					</div>

					<div class="wplc-paywall-preview" aria-hidden="true">
						<div class="wplc-teaser-row"><span class="wplc-teaser-avatar"></span><span>Jane Cooper</span><span>0400 000 000</span><span>Qualified</span><span>12 Nov 2025</span></div>
						<div class="wplc-teaser-row"><span class="wplc-teaser-avatar"></span><span>Ali Khan</span><span>0400 000 000</span><span>Won</span><span>03 Oct 2025</span></div>
						<div class="wplc-teaser-row"><span class="wplc-teaser-avatar"></span><span>Mia Turner</span><span>0400 000 000</span><span>Contacted</span><span>21 Sep 2025</span></div>
						<div class="wplc-teaser-row"><span class="wplc-teaser-avatar"></span><span>Sam Lee</span><span>0400 000 000</span><span>New</span><span>14 Aug 2025</span></div>
					</div>
				</div>

				<h2 class="wplc-plans-title"><?php esc_html_e( 'Pick a plan', 'wp-live-chat' ); ?></h2>
				<?php self::plan_cards(); ?>
				<?php
				return;
			endif;

			$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
			$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
			$args   = array(
				'search'   => $search,
				'history'  => false,
				'per_page' => 100,
				'page'     => $paged,
			);

			$rows  = WPLC_DB::get_leads( $args );
			$total = WPLC_DB::count_leads( $args );
			$pages = max( 1, (int) ceil( $total / 100 ) );
			$stage = WPLC_DB::lead_statuses();
			?>
			<form class="wplc-toolbar" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="wplc-full-leads">
				<div class="wplc-search-wrap">
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<label class="screen-reader-text" for="wplc-full-search"><?php esc_html_e( 'Search leads', 'wp-live-chat' ); ?></label>
					<input type="search" id="wplc-full-search" class="wplc-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, phone or token', 'wp-live-chat' ); ?>">
				</div>
				<button type="submit" class="button"><?php esc_html_e( 'Search', 'wp-live-chat' ); ?></button>
				<span class="wplc-lead-count">
					<?php
					printf(
						/* translators: %s: number of leads */
						esc_html( _n( '%s lead in total', '%s leads in total', $total, 'wp-live-chat' ) ),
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
							<th scope="col"><?php esc_html_e( 'Created', 'wp-live-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Stage', 'wp-live-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Messages', 'wp-live-chat' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-live-chat' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'No leads yet.', 'wp-live-chat' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( WPLC_DB::display_name( $row ) ); ?></strong><br>
										<span class="wplc-muted"><?php echo esc_html( $row->visitor_email ? $row->visitor_email : __( 'No email', 'wp-live-chat' ) ); ?></span>
									</td>
									<td><?php echo esc_html( $row->visitor_phone ? $row->visitor_phone : '—' ); ?></td>
									<td><?php echo esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) ) ); ?></td>
									<td><span class="wplc-stage-pill is-<?php echo esc_attr( $row->lead_status ); ?>"><?php echo esc_html( isset( $stage[ $row->lead_status ] ) ? $stage[ $row->lead_status ] : $row->lead_status ); ?></span></td>
									<td><?php echo esc_html( number_format_i18n( (int) $row->message_count ) ); ?></td>
									<td>
										<a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => 'wplc-chats', 'thread' => (int) $row->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'View chat', 'wp-live-chat' ); ?></a>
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
									'base'      => add_query_arg( array( 'page' => 'wplc-full-leads', 's' => $search, 'paged' => '%#%' ), admin_url( 'admin.php' ) ),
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
		$paged       = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page    = 25;

		$statuses = WPLC_DB::lead_statuses();
		$totals   = WPLC_DB::lead_totals();
		$args     = array(
			'search'      => $search,
			'lead_status' => $lead_status,
			'status'      => $status,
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
				),
				admin_url( 'admin-post.php' )
			),
			'wplc_export_leads'
		);
		?>
		<div class="wrap wplc-leads">
			<?php self::history_bar(); ?>
			<h1 class="wplc-admin-title">
				<?php esc_html_e( 'Leads', 'wp-live-chat' ); ?>
				<a class="button button-primary wplc-export" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Export CSV', 'wp-live-chat' ); ?></a>
			</h1>

			<div class="wplc-lead-stats">
				<div class="wplc-stat"><span><?php esc_html_e( 'Total leads', 'wp-live-chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['total'] ) ); ?></strong></div>
				<div class="wplc-stat"><span><?php esc_html_e( 'Last 7 days', 'wp-live-chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['week'] ) ); ?></strong></div>
				<div class="wplc-stat"><span><?php esc_html_e( 'Not worked yet', 'wp-live-chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['new'] ) ); ?></strong></div>
				<div class="wplc-stat"><span><?php esc_html_e( 'Won', 'wp-live-chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['won'] ) ); ?></strong></div>
				<div class="wplc-stat">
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

			<form class="wplc-toolbar wplc-lead-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="wplc-leads">

				<label class="screen-reader-text" for="wplc-lead-search"><?php esc_html_e( 'Search leads', 'wp-live-chat' ); ?></label>
				<input type="search" id="wplc-lead-search" class="wplc-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone or token', 'wp-live-chat' ); ?>">

				<label class="screen-reader-text" for="wplc-lead-filter"><?php esc_html_e( 'Lead stage', 'wp-live-chat' ); ?></label>
				<select id="wplc-lead-filter" name="lead_status">
					<option value=""><?php esc_html_e( 'All stages', 'wp-live-chat' ); ?></option>
					<?php foreach ( $statuses as $stage_key => $stage_label ) : ?>
						<option value="<?php echo esc_attr( $stage_key ); ?>" <?php selected( $lead_status, $stage_key ); ?>><?php echo esc_html( $stage_label ); ?></option>
					<?php endforeach; ?>
				</select>

				<label class="screen-reader-text" for="wplc-chat-filter"><?php esc_html_e( 'Chat status', 'wp-live-chat' ); ?></label>
				<select id="wplc-chat-filter" name="status">
					<option value=""><?php esc_html_e( 'Open and closed', 'wp-live-chat' ); ?></option>
					<option value="open" <?php selected( $status, 'open' ); ?>><?php esc_html_e( 'Chat open', 'wp-live-chat' ); ?></option>
					<option value="closed" <?php selected( $status, 'closed' ); ?>><?php esc_html_e( 'Chat closed', 'wp-live-chat' ); ?></option>
				</select>

				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'wp-live-chat' ); ?></button>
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

			<table class="widefat striped wplc-leads-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Email', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Phone', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Source page', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Created', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Stage', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Rating', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Messages', 'wp-live-chat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Chat', 'wp-live-chat' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="9"><?php esc_html_e( 'No leads yet. Every chat started on the site shows up here with the contact details the visitor entered.', 'wp-live-chat' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							$wplc_page    = (string) $row->page_url;
							$wplc_parsed  = wp_parse_url( $wplc_page );
							$wplc_source  = is_array( $wplc_parsed ) && isset( $wplc_parsed['host'] )
								? $wplc_parsed['host'] . ( isset( $wplc_parsed['path'] ) ? $wplc_parsed['path'] : '' )
								: $wplc_page;
							$wplc_chat_url = add_query_arg(
								array(
									'page'   => 'wplc-chats',
									'thread' => (int) $row->id,
								),
								admin_url( 'admin.php' )
							);
							?>
							<tr>
								<td><strong><?php echo esc_html( WPLC_DB::display_name( $row ) ); ?></strong></td>
								<td><a href="mailto:<?php echo esc_attr( $row->visitor_email ); ?>"><?php echo esc_html( $row->visitor_email ); ?></a></td>
								<td><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $row->visitor_phone ) ); ?>"><?php echo esc_html( $row->visitor_phone ); ?></a></td>
								<td class="wplc-lead-source" title="<?php echo esc_attr( $wplc_page ); ?>"><?php echo esc_html( $wplc_source ); ?></td>
								<td><?php echo esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
								<td>
									<label class="screen-reader-text" for="wplc-lead-<?php echo (int) $row->id; ?>"><?php esc_html_e( 'Lead stage', 'wp-live-chat' ); ?></label>
									<select id="wplc-lead-<?php echo (int) $row->id; ?>" class="wplc-lead-select" data-id="<?php echo (int) $row->id; ?>">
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
								<td><?php echo esc_html( number_format_i18n( (int) $row->message_count ) ); ?></td>
								<td><a class="button button-small" href="<?php echo esc_url( $wplc_chat_url ); ?>"><?php esc_html_e( 'View chat', 'wp-live-chat' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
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

		$rows = array();
		$page = 1;

		do {
			$batch = WPLC_DB::get_leads(
				array(
					'search'      => $search,
					'lead_status' => $lead_status,
					'status'      => $status,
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
