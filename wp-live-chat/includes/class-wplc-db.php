<?php
/**
 * Storage layer: tables, settings and query helpers.
 *
 * @package WP_Live_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPLC_DB
 */
class WPLC_DB {

	/**
	 * Schema version. Bump when the table definitions change.
	 */
	const DB_VERSION = '1.2.0';

	/**
	 * Conversations table name.
	 *
	 * @return string
	 */
	public static function conversations_table() {
		global $wpdb;
		return $wpdb->prefix . 'wplc_conversations';
	}

	/**
	 * Messages table name.
	 *
	 * @return string
	 */
	public static function messages_table() {
		global $wpdb;
		return $wpdb->prefix . 'wplc_messages';
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'enabled'        => 1,
			'display_mode'   => 'all',
			'display_pages'  => array(),
			'widget_title'   => __( 'Chat with us', 'wp-live-chat' ),
			'greeting'       => __( 'Hi there! How can we help you today?', 'wp-live-chat' ),
			'away_message'   => __( 'We are away right now, but leave a message and we will reply as soon as we are back.', 'wp-live-chat' ),
			'closed_message' => __( 'We are closed at the moment. Leave your details and we will get back to you as soon as we open.', 'wp-live-chat' ),
			'accent_color'   => '#2563eb',
			'launcher_color' => '#2563eb',
			'launcher_icon'  => 'chat',
			'launcher_shape' => 'circle',
			'launcher_animation' => 'ring',
			'position'       => 'right',
			'collect_email'  => 1,
			'launcher_icon_color' => '#22c55e',
			'close_button_color'   => '#ffffff',
			'launcher_border_width' => 0,
			'launcher_border_color' => '#ffffff',
			'launcher_hover_enabled' => 0,
			'launcher_hover_color' => '',
			'launcher_icon_hover_color' => '',
			'auto_open_delay'     => 0,
			'show_contact_form'   => 1,
			'require_name'        => 1,
			'require_last_name'   => 1,
			'require_email'       => 1,
			'require_phone'       => 1,
			'contact_intro'       => __( 'Please share your details so we know how to reach you. Your message goes straight to our team.', 'wp-live-chat' ),
			'poll_interval'  => 5,
			'delete_data'    => 0,
			'hours_enabled'  => 0,
			'hours'          => self::default_hours(),
			'offline_reply'  => __( 'Thanks for getting in touch. Our team is offline at the moment, but we have your details and will reply as soon as we open.', 'wp-live-chat' ),
			'offline_reply_enabled' => 1,
			'away_reply_enabled'    => 1,
			'away_reply'            => __( 'Thanks for getting in touch. All of our agents are busy or away right now, but we have your message and will reply here as soon as possible.', 'wp-live-chat' ),
			'quick_replies'  => '',
			'admin_sound'    => 1,
			'email_admin_on_new_chat'    => 1,
			'email_admin_on_new_message' => 1,
			'notify_email'               => '',
			'rating_enabled' => 1,
			'inbox_enabled'  => 1,
			'inbox_slug'     => 'wplc-inbox',
			'inbox_title'    => __( 'Team inbox', 'wp-live-chat' ),
			'inbox_intro'    => __( 'Pick a conversation on the left to start replying. Replies go straight to the visitor.', 'wp-live-chat' ),
			'inbox_access'   => 'agents',
			'inbox_show_leads' => 1,
		);
	}

	/**
	 * Launcher icons offered in the settings screen.
	 *
	 * @return array
	 */
	public static function launcher_icons() {
		return array(
			'chat'     => __( 'Chat bubble', 'wp-live-chat' ),
			'headset'  => __( 'Headset', 'wp-live-chat' ),
			'question' => __( 'Question mark', 'wp-live-chat' ),
			'dots'     => __( 'Bubble with dots', 'wp-live-chat' ),
			'envelope' => __( 'Envelope', 'wp-live-chat' ),
			'phone'    => __( 'Phone', 'wp-live-chat' ),
			'sparkle'  => __( 'Sparkle', 'wp-live-chat' ),
			'heart'    => __( 'Heart', 'wp-live-chat' ),
		);
	}

	/**
	 * Address that gets the chat alerts: the live chat inbox, else the admin email.
	 *
	 * @return string
	 */
	public static function alert_recipient() {
		$settings = self::get_settings();
		$custom   = isset( $settings['notify_email'] ) ? trim( (string) $settings['notify_email'] ) : '';

		if ( '' !== $custom && is_email( $custom ) ) {
			return $custom;
		}

		$admin = (string) get_option( 'admin_email' );

		return is_email( $admin ) ? $admin : '';
	}

	/**
	 * Send one styled alert email with a login link to the conversation.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $subject         Email subject.
	 * @param string $title           Heading in the email.
	 * @param string $intro           Short line under the heading.
	 * @param array  $rows            Label => value rows.
	 * @return bool
	 */
	public static function send_alert( $conversation_id, $subject, $title, $intro, $rows ) {
		$to = self::alert_recipient();

		if ( '' === $to ) {
			return false;
		}

		$table = '';

		foreach ( (array) $rows as $label => $value ) {
			$table .= '<tr>'
				. '<td class="wplc-label">' . esc_html( $label ) . '</td>'
				. '<td>' . nl2br( esc_html( (string) $value ) ) . '</td>'
				. '</tr>';
		}

		$conversation_url = admin_url( 'admin.php?page=wplc-chats&thread=' . (int) $conversation_id );
		$login_url        = wp_login_url( $conversation_url );

		$html = '<!doctype html><html><head><meta charset="utf-8">'
			. '<style>'
			. 'body{margin:0;padding:24px;background:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1f2937;}'
			. '.card{max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.08);}'
			. '.head{background:#2563eb;color:#fff;padding:20px 24px;}'
			. '.head h1{margin:0;font-size:20px;font-weight:600;}'
			. '.head p{margin:6px 0 0;opacity:.9;font-size:14px;}'
			. '.body{padding:24px;}'
			. 'table{width:100%;border-collapse:collapse;}'
			. 'td{padding:10px 0;border-bottom:1px solid #e5e7eb;vertical-align:top;font-size:14px;}'
			. 'td.wplc-label{width:96px;color:#6b7280;font-weight:600;}'
			. '.btn{display:inline-block;margin-top:20px;padding:10px 18px;background:#2563eb;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;font-size:14px;}'
			. '.foot{padding:0 24px 24px;color:#6b7280;font-size:12px;}'
			. '</style></head><body>'
			. '<div class="card">'
			. '<div class="head"><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $intro ) . '</p></div>'
			. '<div class="body"><table>' . $table . '</table>'
			. '<a class="btn" href="' . esc_url( $login_url ) . '">' . esc_html__( 'Log in and open this chat', 'wp-live-chat' ) . '</a></div>'
			. '<div class="foot">' . esc_html__( 'Reply from Live Chat → Conversations in wp-admin.', 'wp-live-chat' ) . '</div>'
			. '</div></body></html>';

		return wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Email agents when a visitor writes while nobody is at the dashboard.
	 *
	 * One email per conversation every five minutes, so a busy chat does not
	 * fill the inbox.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $body            Visitor message.
	 * @param string $name            Visitor display name.
	 * @return bool
	 */
	public static function notify_new_message( $conversation_id, $body, $name = '' ) {
		$settings = self::get_settings();

		if ( empty( $settings['email_admin_on_new_message'] ) || WPLC_Presence::is_online() ) {
			return false;
		}

		$key = 'wplc_alert_' . (int) $conversation_id;

		if ( get_transient( $key ) ) {
			return false;
		}

		set_transient( $key, 1, 5 * MINUTE_IN_SECONDS );

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name = '' !== trim( (string) $name ) ? $name : __( 'Guest', 'wp-live-chat' );

		return self::send_alert(
			$conversation_id,
			/* translators: 1: visitor name, 2: site name */
			sprintf( __( 'New message from %1$s on %2$s', 'wp-live-chat' ), $name, $site ),
			__( 'New chat message', 'wp-live-chat' ),
			/* translators: %s: site name */
			sprintf( __( 'A visitor wrote on %s while no agent was online.', 'wp-live-chat' ), $site ),
			array(
				__( 'From', 'wp-live-chat' )     => $name,
				__( 'Message', 'wp-live-chat' )  => $body,
				__( 'Received', 'wp-live-chat' ) => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Default weekly opening schedule: weekdays 9–5, weekends closed.
	 *
	 * @return array
	 */
	public static function default_hours() {
		$hours = array();

		foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ) as $key ) {
			$hours[ $key ] = array(
				'open'   => '09:00',
				'close'  => '17:00',
				'closed' => in_array( $key, array( 'sat', 'sun' ), true ) ? 1 : 0,
			);
		}

		return $hours;
	}

	/**
	 * Coerce a stored schedule into seven complete day entries.
	 *
	 * @param mixed $hours Raw schedule.
	 * @return array
	 */
	public static function normalize_hours( $hours ) {
		$defaults = self::default_hours();
		$hours    = is_array( $hours ) ? $hours : array();
		$output   = array();

		foreach ( $defaults as $key => $day ) {
			$row = isset( $hours[ $key ] ) && is_array( $hours[ $key ] ) ? $hours[ $key ] : array();

			$open  = self::normalize_time( isset( $row['open'] ) ? $row['open'] : '' );
			$close = self::normalize_time( isset( $row['close'] ) ? $row['close'] : '' );

			$output[ $key ] = array(
				'open'   => '' !== $open ? $open : $day['open'],
				'close'  => '' !== $close ? $close : $day['close'],
				'closed' => empty( $row['closed'] ) ? 0 : 1,
			);
		}

		return $output;
	}

	/**
	 * Normalise a submitted time to H:i, or an empty string when unusable.
	 *
	 * @param string $value Raw time such as 9:00, 09:00 or 09:00:00.
	 * @return string
	 */
	public static function normalize_time( $value ) {
		$value = trim( (string) $value );

		if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $value, $match ) ) {
			return '';
		}

		$hour   = max( 0, min( 23, (int) $match[1] ) );
		$minute = max( 0, min( 59, (int) $match[2] ) );

		return sprintf( '%02d:%02d', $hour, $minute );
	}

	/**
	 * Lead stages offered in the dashboard.
	 *
	 * @return array
	 */
	public static function lead_statuses() {
		return array(
			'new'       => __( 'New', 'wp-live-chat' ),
			'contacted' => __( 'Contacted', 'wp-live-chat' ),
			'qualified' => __( 'Qualified', 'wp-live-chat' ),
			'won'       => __( 'Won', 'wp-live-chat' ),
			'lost'      => __( 'Lost', 'wp-live-chat' ),
		);
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$saved = get_option( 'wplc_settings', array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = wp_parse_args( $saved, self::default_settings() );

		$settings['poll_interval'] = max( 2, min( 30, (int) $settings['poll_interval'] ) );
		$settings['position']      = 'left' === $settings['position'] ? 'left' : 'right';
		$settings['hours']         = self::normalize_hours( $settings['hours'] );

		$flags = array(
			'show_contact_form',
			'require_name',
			'require_last_name',
			'require_email',
			'require_phone',
			'offline_reply_enabled',
			'away_reply_enabled',
			'email_admin_on_new_chat',
			'email_admin_on_new_message',
		);

		foreach ( $flags as $flag ) {
			$settings[ $flag ] = empty( $settings[ $flag ] ) ? 0 : 1;
		}

		if ( ! array_key_exists( (string) $settings['launcher_icon'], self::launcher_icons() ) ) {
			$settings['launcher_icon'] = 'chat';
		}

		/**
		 * Launcher shapes: round or rounded square.
		 *
		 * @return array
		 */
		$settings['launcher_shape'] = 'rounded' === $settings['launcher_shape'] ? 'rounded' : 'circle';

		$animations = array( 'none', 'ring', 'bounce', 'jiggle', 'shake' );
		$settings['launcher_animation'] = in_array( $settings['launcher_animation'], $animations, true ) ? $settings['launcher_animation'] : 'ring';

		$notify = isset( $settings['notify_email'] ) ? sanitize_email( (string) $settings['notify_email'] ) : '';
		$settings['notify_email'] = is_email( $notify ) ? $notify : '';

		$inbox_slug = isset( $settings['inbox_slug'] ) ? sanitize_title( (string) $settings['inbox_slug'] ) : '';
		$settings['inbox_slug'] = '' !== $inbox_slug ? $inbox_slug : 'wplc-inbox';

		$settings['inbox_access'] = isset( $settings['inbox_access'] ) && 'admins' === $settings['inbox_access'] ? 'admins' : 'agents';
		$settings['inbox_enabled'] = empty( $settings['inbox_enabled'] ) ? 0 : 1;
		$settings['inbox_show_leads'] = empty( $settings['inbox_show_leads'] ) ? 0 : 1;

		if ( empty( $settings['inbox_title'] ) ) {
			$settings['inbox_title'] = __( 'Team inbox', 'wp-live-chat' );
		}

		$accent = sanitize_hex_color( $settings['accent_color'] );
		if ( ! $accent ) {
			$accent = '#2563eb';
		}

		$launcher = sanitize_hex_color( $settings['launcher_color'] );
		if ( ! $launcher ) {
			$launcher = $accent;
		}

		$icon_color = sanitize_hex_color( $settings['launcher_icon_color'] );
		if ( ! $icon_color ) {
			$icon_color = '#22c55e';
		}

		$close_color = sanitize_hex_color( $settings['close_button_color'] );
		if ( ! $close_color ) {
			$close_color = '#ffffff';
		}

		$border_color = sanitize_hex_color( $settings['launcher_border_color'] );
		if ( ! $border_color ) {
			$border_color = '#ffffff';
		}

		$settings['accent_color']          = $accent;
		$settings['launcher_color']        = $launcher;
		$settings['launcher_icon_color']   = $icon_color;
		$settings['close_button_color']    = $close_color;
		$settings['launcher_border_width'] = max( 0, min( 8, (int) $settings['launcher_border_width'] ) );
		$settings['launcher_border_color'] = $border_color;

		$settings['launcher_hover_enabled'] = ! empty( $settings['launcher_hover_enabled'] ) ? 1 : 0;
		$hover_color = sanitize_hex_color( $settings['launcher_hover_color'] );
		$settings['launcher_hover_color'] = $hover_color ? $hover_color : '';

		$icon_hover_color = sanitize_hex_color( $settings['launcher_icon_hover_color'] );
		$settings['launcher_icon_hover_color'] = $icon_hover_color ? $icon_hover_color : '';

		$settings['auto_open_delay'] = max( 0, min( 300, (int) $settings['auto_open_delay'] ) );

		return $settings;
	}

	/**
	 * Create the tables, options and capability. Safe to run repeatedly.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$conversations   = self::conversations_table();
		$messages        = self::messages_table();

		dbDelta(
			"CREATE TABLE {$conversations} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				visitor_token char(32) NOT NULL,
				visitor_name varchar(100) NOT NULL DEFAULT '',
				visitor_last_name varchar(100) NOT NULL DEFAULT '',
				visitor_email varchar(190) NOT NULL DEFAULT '',
				visitor_phone varchar(40) NOT NULL DEFAULT '',
				page_url varchar(255) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'open',
				lead_status varchar(20) NOT NULL DEFAULT 'new',
				rating tinyint(3) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				last_message_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY visitor_token (visitor_token),
				KEY status (status),
				KEY lead_status (lead_status),
				KEY last_message_at (last_message_at)
			) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$messages} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				conversation_id bigint(20) unsigned NOT NULL,
				sender varchar(10) NOT NULL DEFAULT 'visitor',
				author_id bigint(20) unsigned NOT NULL DEFAULT 0,
				body text NOT NULL,
				is_read tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY conversation_id (conversation_id),
				KEY conversation_read (conversation_id,sender,is_read)
			) {$charset_collate};"
		);

		if ( false === get_option( 'wplc_settings', false ) ) {
			add_option( 'wplc_settings', self::default_settings() );
		}

		update_option( 'wplc_db_version', self::DB_VERSION );

		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( 'wplc_manage_chats' ) ) {
			$role->add_cap( 'wplc_manage_chats' );
		}
	}

	/**
	 * Run the installer when the stored schema version is stale.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'wplc_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Store a new conversation, including the greeting message.
	 *
	 * @param string $token      Random 32 character visitor token.
	 * @param string $page_url   Page the visitor started from.
	 * @param string $first_name Visitor first name, required by the start endpoint.
	 * @param string $last_name  Visitor last name, required by the start endpoint.
	 * @param string $email      Visitor email, required by the start endpoint.
	 * @param string $phone      Visitor contact number, required by the start endpoint.
	 * @return int Conversation ID.
	 */
	public static function create_conversation( $token, $page_url = '', $first_name = '', $last_name = '', $email = '', $phone = '' ) {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$wpdb->insert(
			self::conversations_table(),
			array(
				'visitor_token'     => $token,
				'visitor_name'      => substr( $first_name, 0, 100 ),
				'visitor_last_name' => substr( $last_name, 0, 100 ),
				'visitor_email'     => substr( $email, 0, 190 ),
				'visitor_phone'     => substr( $phone, 0, 40 ),
				'page_url'          => substr( $page_url, 0, 255 ),
				'status'            => 'open',
				'lead_status'       => 'new',
				'created_at'        => $now,
				'updated_at'        => $now,
				'last_message_at'   => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		$conversation_id = (int) $wpdb->insert_id;
		$settings        = self::get_settings();

		if ( $conversation_id && '' !== trim( $settings['greeting'] ) ) {
			self::add_message( $conversation_id, 'agent', 0, $settings['greeting'] );
		}

		$open = WPLC_Hours::is_open();

		// Outside business hours the visitor still gets an answer straight away.
		if ( $conversation_id && ! $open && ! empty( $settings['offline_reply_enabled'] ) && '' !== trim( (string) $settings['offline_reply'] ) ) {
			self::add_message( $conversation_id, 'agent', 0, (string) $settings['offline_reply'] );
		}

		// During business hours, tell visitors when nobody is at the dashboard.
		if ( $conversation_id && $open && ! empty( $settings['away_reply_enabled'] ) && ! WPLC_Presence::is_online() && '' !== trim( (string) $settings['away_reply'] ) ) {
			self::add_message( $conversation_id, 'agent', 0, (string) $settings['away_reply'] );
		}

		// Email the team when a chat starts and nobody is at the dashboard.
		if ( $conversation_id && ! empty( $settings['email_admin_on_new_chat'] ) && ! WPLC_Presence::is_online() ) {
			$name   = trim( (string) $first_name . ' ' . (string) $last_name );
			$name   = '' !== $name ? $name : __( 'Guest', 'wp-live-chat' );
			$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			self::send_alert(
				$conversation_id,
				/* translators: %s: site name */
				sprintf( __( 'New chat started on %s', 'wp-live-chat' ), $site ),
				__( 'New chat started', 'wp-live-chat' ),
				/* translators: %s: site name */
				sprintf( __( 'A visitor started a chat on %s while no agent was online.', 'wp-live-chat' ), $site ),
				array(
					__( 'Visitor', 'wp-live-chat' ) => $name,
					__( 'Email', 'wp-live-chat' )   => '' !== $email ? $email : '-',
					__( 'Phone', 'wp-live-chat' )   => '' !== $phone ? $phone : '-',
					__( 'Page', 'wp-live-chat' )    => '' !== $page_url ? $page_url : '-',
					__( 'Started', 'wp-live-chat' ) => current_time( 'mysql' ),
				)
			);

		}

		return $conversation_id;
	}

	/**
	 * Fetch one conversation by ID.
	 *
	 * @param int $id Conversation ID.
	 * @return object|null
	 */
	public static function get_conversation( $id ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::conversations_table() . ' WHERE id = %d',
				$id
			)
		);
	}

	/**
	 * Fetch one conversation by its visitor token.
	 *
	 * @param string $token Visitor token.
	 * @return object|null
	 */
	public static function get_conversation_by_token( $token ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::conversations_table() . ' WHERE visitor_token = %s',
				$token
			)
		);
	}

	/**
	 * Append a message to a conversation.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $sender          visitor|agent|system.
	 * @param int    $author_id       WordPress user ID for agent messages.
	 * @param string $body            Plain text body.
	 * @return int Message ID.
	 */
	public static function add_message( $conversation_id, $sender, $author_id, $body ) {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$wpdb->insert(
			self::messages_table(),
			array(
				'conversation_id' => $conversation_id,
				'sender'          => $sender,
				'author_id'       => (int) $author_id,
				'body'            => $body,
				'is_read'         => 0,
				'created_at'      => $now,
			),
			array( '%d', '%s', '%d', '%s', '%d', '%s' )
		);

		$message_id = (int) $wpdb->insert_id;

		$wpdb->update(
			self::conversations_table(),
			array(
				'updated_at'      => $now,
				'last_message_at' => $now,
			),
			array( 'id' => $conversation_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return $message_id;
	}

	/**
	 * Read a single message row.
	 *
	 * @param int $id Message ID.
	 * @return object|null
	 */
	public static function get_message( $id ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::messages_table() . ' WHERE id = %d',
				$id
			)
		);
	}

	/**
	 * Fetch messages for a conversation.
	 *
	 * With $after_id = 0 the newest $limit messages are returned, oldest first.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @param int $after_id        Return only messages newer than this ID.
	 * @param int $limit           Maximum number of rows.
	 * @return array
	 */
	public static function get_messages( $conversation_id, $after_id = 0, $limit = 100 ) {
		global $wpdb;

		$table = self::messages_table();
		$limit = max( 1, min( 200, (int) $limit ) );

		if ( $after_id > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE conversation_id = %d AND id > %d ORDER BY id ASC LIMIT %d",
					$conversation_id,
					$after_id,
					$limit
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY id DESC LIMIT %d",
					$conversation_id,
					$limit
				)
			);
			$rows = array_reverse( (array) $rows );
		}

		return (array) $rows;
	}

	/**
	 * Mark the messages of one side as read.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $sender          Sender whose messages become read.
	 * @return void
	 */
	public static function mark_read( $conversation_id, $sender ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::messages_table() . ' SET is_read = 1 WHERE conversation_id = %d AND sender = %s AND is_read = 0',
				$conversation_id,
				$sender
			)
		);
	}

	/**
	 * Change a conversation status.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $status          open|closed.
	 * @return void
	 */
	public static function set_status( $conversation_id, $status ) {
		global $wpdb;

		$wpdb->update(
			self::conversations_table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $conversation_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Save visitor details on a conversation.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $first_name      Visitor first name.
	 * @param string $last_name       Visitor last name.
	 * @param string $email           Visitor email.
	 * @param string $phone           Visitor contact number.
	 * @return void
	 */
	public static function update_visitor( $conversation_id, $first_name, $last_name, $email, $phone = '' ) {
		global $wpdb;

		$wpdb->update(
			self::conversations_table(),
			array(
				'visitor_name'      => $first_name,
				'visitor_last_name' => $last_name,
				'visitor_email'     => $email,
				'visitor_phone'     => $phone,
				'updated_at'        => current_time( 'mysql', true ),
			),
			array( 'id' => $conversation_id ),
			array( '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Full name of a conversation's visitor, or “Guest”.
	 *
	 * @param object $row Conversation row.
	 * @return string
	 */
	public static function display_name( $row ) {
		$first = isset( $row->visitor_name ) ? trim( (string) $row->visitor_name ) : '';
		$last  = isset( $row->visitor_last_name ) ? trim( (string) $row->visitor_last_name ) : '';
		$name  = trim( $first . ' ' . $last );

		return '' !== $name ? $name : __( 'Guest', 'wp-live-chat' );
	}

	/**
	 * Change a conversation's lead stage.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $lead_status     new|contacted|qualified|won|lost.
	 * @return bool
	 */
	public static function set_lead_status( $conversation_id, $lead_status ) {
		global $wpdb;

		if ( ! array_key_exists( $lead_status, self::lead_statuses() ) ) {
			return false;
		}

		$wpdb->update(
			self::conversations_table(),
			array(
				'lead_status' => $lead_status,
				'updated_at'  => current_time( 'mysql', true ),
			),
			array( 'id' => $conversation_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return true;
	}

	/**
	 * Store the visitor's satisfaction rating, once per conversation.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @param int $rating          1–5.
	 * @return bool
	 */
	public static function set_rating( $conversation_id, $rating ) {
		global $wpdb;

		$rating = max( 1, min( 5, (int) $rating ) );

		$row = self::get_conversation( $conversation_id );

		if ( ! $row || (int) $row->rating > 0 ) {
			return false;
		}

		$wpdb->update(
			self::conversations_table(),
			array( 'rating' => $rating ),
			array( 'id' => $conversation_id ),
			array( '%d' ),
			array( '%d' )
		);

		return true;
	}

	/**
	 * Oldest record the licence still lets the site see.
	 *
	 * @return string UTC datetime, or an empty string for no limit.
	 */
	public static function history_floor() {
		$days = WPLC_License::history_days();

		if ( $days <= 0 ) {
			return '';
		}

		return gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
	}

	/**
	 * Rows that are stored but hidden by the licence history window.
	 *
	 * @return int
	 */
	public static function hidden_count() {
		global $wpdb;

		$floor = self::history_floor();

		if ( '' === $floor ) {
			return 0;
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::conversations_table() . ' WHERE created_at < %s', $floor )
		);
	}

	/**
	 * WHERE clause and parameters shared by the lead queries.
	 *
	 * @param array $args search, lead_status, status, history.
	 * @return array
	 */
	private static function leads_where( $args ) {
		global $wpdb;

		$where  = '1=1';
		$params = array();

		if ( ! isset( $args['history'] ) || false !== $args['history'] ) {
			$floor = self::history_floor();

			if ( '' !== $floor ) {
				$where   .= ' AND c.created_at >= %s';
				$params[] = $floor;
			}
		}

		$search = trim( (string) $args['search'] );

		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where  .= ' AND ( c.visitor_name LIKE %s OR c.visitor_last_name LIKE %s OR c.visitor_email LIKE %s OR c.visitor_phone LIKE %s OR c.visitor_token LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( array_key_exists( (string) $args['lead_status'], self::lead_statuses() ) ) {
			$where   .= ' AND c.lead_status = %s';
			$params[] = (string) $args['lead_status'];
		}

		if ( in_array( (string) $args['status'], array( 'open', 'closed' ), true ) ) {
			$where   .= ' AND c.status = %s';
			$params[] = (string) $args['status'];
		}

		return array( $where, $params );
	}

	/**
	 * Paged lead list with message counts.
	 *
	 * @param array $args search, lead_status, status, per_page, page, orderby, order.
	 * @return array
	 */
	public static function get_leads( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'      => '',
				'lead_status' => '',
				'status'      => '',
				'history'     => true,
				'per_page'    => 25,
				'page'        => 1,
				'orderby'     => 'created_at',
				'order'       => 'desc',
			)
		);

		$conversations = self::conversations_table();
		$messages      = self::messages_table();

		list( $where, $params ) = self::leads_where( $args );

		$per_page = max( 1, min( 200, (int) $args['per_page'] ) );
		$page     = max( 1, (int) $args['page'] );
		$offset   = ( $page - 1 ) * $per_page;

		$orderby = in_array( $args['orderby'], array( 'created_at', 'last_message_at', 'visitor_name' ), true )
			? $args['orderby']
			: 'created_at';
		$order   = 'asc' === strtolower( (string) $args['order'] ) ? 'ASC' : 'DESC';

		$params[] = $per_page;
		$params[] = $offset;

		$sql = $wpdb->prepare(
			"SELECT c.*,
				( SELECT COUNT(*) FROM {$messages} m WHERE m.conversation_id = c.id ) AS message_count,
				( SELECT m.body FROM {$messages} m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1 ) AS last_message
			FROM {$conversations} c
			WHERE {$where}
			ORDER BY c.{$orderby} {$order}
			LIMIT %d OFFSET %d",
			$params
		);

		return (array) $wpdb->get_results( $sql );
	}

	/**
	 * Number of leads matching the same filters as get_leads().
	 *
	 * @param array $args search, lead_status, status.
	 * @return int
	 */
	public static function count_leads( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'      => '',
				'lead_status' => '',
				'status'      => '',
			)
		);

		list( $where, $params ) = self::leads_where( $args );

		$sql = 'SELECT COUNT(*) FROM ' . self::conversations_table() . ' c WHERE ' . $where;

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params );
		}

		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Summary figures for the Leads screen.
	 *
	 * @return array
	 */
	public static function lead_totals() {
		global $wpdb;

		$conversations = self::conversations_table();
		$week_ago      = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );
		$floor         = self::history_floor();
		$range         = '' !== $floor ? $wpdb->prepare( ' AND created_at >= %s', $floor ) : '';

		return array(
			'total'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$conversations} WHERE 1=1 {$range}" ),
			'week'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$conversations} WHERE created_at >= %s {$range}", $week_ago ) ),
			'new'      => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$conversations} WHERE lead_status = %s {$range}", 'new' ) ),
			'won'      => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$conversations} WHERE lead_status = %s {$range}", 'won' ) ),
			'rating'   => (float) $wpdb->get_var( "SELECT AVG(rating) FROM {$conversations} WHERE rating > 0 {$range}" ),
			'rated'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$conversations} WHERE rating > 0 {$range}" ),
		);
	}

	/**
	 * Lead list with unread counts and last message previews.
	 *
	 * @param string $status all|open|closed.
	 * @param string $search Name, email or token fragment.
	 * @param int    $limit  Maximum rows.
	 * @return array
	 */
	public static function get_conversations( $status = 'all', $search = '', $limit = 100 ) {
		global $wpdb;

		$conversations = self::conversations_table();
		$messages      = self::messages_table();
		$where         = '1=1';
		$params        = array();

		if ( in_array( $status, array( 'open', 'closed' ), true ) ) {
			$where   .= ' AND c.status = %s';
			$params[] = $status;
		}

		$search = trim( (string) $search );
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where   .= ' AND ( c.visitor_name LIKE %s OR c.visitor_email LIKE %s OR c.visitor_phone LIKE %s OR c.visitor_token LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$floor = self::history_floor();
		if ( '' !== $floor ) {
			$where   .= ' AND c.created_at >= %s';
			$params[] = $floor;
		}

		$params[] = max( 1, min( 200, (int) $limit ) );

		$sql = $wpdb->prepare(
			"SELECT c.*,
				( SELECT COUNT(*) FROM {$messages} m WHERE m.conversation_id = c.id AND m.sender = 'visitor' AND m.is_read = 0 ) AS unread,
				( SELECT m.body FROM {$messages} m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1 ) AS last_message
			FROM {$conversations} c
			WHERE {$where}
			ORDER BY ( c.status = 'open' ) DESC, c.last_message_at DESC
			LIMIT %d",
			$params
		);

		return (array) $wpdb->get_results( $sql );
	}

	/**
	 * Number of visitor messages nobody has read yet.
	 *
	 * @return int
	 */
	public static function unread_count() {
		global $wpdb;

		return (int) $wpdb->get_var(
			'SELECT COUNT(*) FROM ' . self::messages_table() . " WHERE sender = 'visitor' AND is_read = 0"
		);
	}

	/**
	 * Shape a message row for JSON output.
	 *
	 * @param object $row Message row.
	 * @return array
	 */
	public static function format_message( $row ) {
		$author = '';

		if ( ! empty( $row->author_id ) ) {
			$user   = get_userdata( (int) $row->author_id );
			$author = $user ? $user->display_name : '';
		}

		return array(
			'id'     => (int) $row->id,
			'sender' => (string) $row->sender,
			'body'   => (string) $row->body,
			'time'   => (int) strtotime( $row->created_at . ' UTC' ),
			'author' => $author,
		);
	}
}
