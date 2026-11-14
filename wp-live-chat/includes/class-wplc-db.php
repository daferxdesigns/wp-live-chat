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
	const DB_VERSION = '1.1.0';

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
			'enabled'       => 1,
			'widget_title'  => __( 'Chat with us', 'wp-live-chat' ),
			'greeting'      => __( 'Hi there! How can we help you today?', 'wp-live-chat' ),
			'away_message'  => __( 'We are away right now, but leave a message and we will reply as soon as we are back.', 'wp-live-chat' ),
			'accent_color'  => '#2563eb',
			'position'      => 'right',
			'collect_email' => 1,
			'poll_interval' => 5,
			'delete_data'   => 0,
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
				visitor_email varchar(190) NOT NULL DEFAULT '',
				visitor_phone varchar(40) NOT NULL DEFAULT '',
				page_url varchar(255) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'open',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				last_message_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY visitor_token (visitor_token),
				KEY status (status),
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
	 * @param string $token    Random 32 character visitor token.
	 * @param string $page_url Page the visitor started from.
	 * @param string $name     Visitor name, optional.
	 * @param string $email    Visitor email, required by the start endpoint.
	 * @param string $phone    Visitor contact number, required by the start endpoint.
	 * @return int Conversation ID.
	 */
	public static function create_conversation( $token, $page_url = '', $name = '', $email = '', $phone = '' ) {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$wpdb->insert(
			self::conversations_table(),
			array(
				'visitor_token'   => $token,
				'visitor_name'    => substr( $name, 0, 100 ),
				'visitor_email'   => substr( $email, 0, 190 ),
				'visitor_phone'   => substr( $phone, 0, 40 ),
				'page_url'        => substr( $page_url, 0, 255 ),
				'status'          => 'open',
				'created_at'      => $now,
				'updated_at'      => $now,
				'last_message_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		$conversation_id = (int) $wpdb->insert_id;
		$settings        = self::get_settings();

		if ( $conversation_id && '' !== trim( $settings['greeting'] ) ) {
			self::add_message( $conversation_id, 'agent', 0, $settings['greeting'] );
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
	 * @param string $name            Visitor name.
	 * @param string $email           Visitor email.
	 * @param string $phone           Visitor contact number.
	 * @return void
	 */
	public static function update_visitor( $conversation_id, $name, $email, $phone = '' ) {
		global $wpdb;

		$wpdb->update(
			self::conversations_table(),
			array(
				'visitor_name'  => $name,
				'visitor_email' => $email,
				'visitor_phone' => $phone,
				'updated_at'    => current_time( 'mysql', true ),
			),
			array( 'id' => $conversation_id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Conversation list with unread counts and last message previews.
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
