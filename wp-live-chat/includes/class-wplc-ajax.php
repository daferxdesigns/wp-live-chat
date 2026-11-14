<?php
/**
 * AJAX endpoints for visitors and agents.
 *
 * @package WP_Live_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPLC_Ajax
 */
class WPLC_Ajax {

	/**
	 * Register all endpoints.
	 *
	 * @return void
	 */
	public static function init() {
		$public = array(
			'wplc_start' => 'start',
			'wplc_poll'  => 'poll',
			'wplc_send'  => 'send',
		);

		foreach ( $public as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ) );
		}

		$private = array(
			'wplc_admin_threads' => 'admin_threads',
			'wplc_admin_thread'  => 'admin_thread',
			'wplc_admin_reply'   => 'admin_reply',
			'wplc_admin_status'  => 'admin_status',
			'wplc_heartbeat'     => 'heartbeat',
		);

		foreach ( $private as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
		}
	}

	/**
	 * Front-end nonce check.
	 *
	 * @return void
	 */
	private static function verify_public_nonce() {
		if ( ! check_ajax_referer( 'wplc_public', 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'code'    => 'expired',
					'message' => __( 'Your session expired. Please reload the page.', 'wp-live-chat' ),
				),
				403
			);
		}

		// Cached pages can still call in after the serial has expired.
		if ( ! WPLC_License::is_valid() ) {
			wp_send_json_error(
				array(
					'code'    => 'unlicensed',
					'message' => __( 'Chat is currently unavailable.', 'wp-live-chat' ),
				),
				403
			);
		}
	}

	/**
	 * Agent capability and nonce check.
	 *
	 * @return void
	 */
	private static function verify_admin() {
		if ( ! current_user_can( 'wplc_manage_chats' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You are not allowed to do that.', 'wp-live-chat' ) ),
				403
			);
		}

		if ( ! check_ajax_referer( 'wplc_admin', 'nonce', false ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Security check failed. Please reload the page.', 'wp-live-chat' ) ),
				403
			);
		}
	}

	/**
	 * Remote address of the current request.
	 *
	 * @return string
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return '' !== $ip ? $ip : '0.0.0.0';
	}

	/**
	 * Valid visitor token shape.
	 *
	 * @param string $token Candidate token.
	 * @return bool
	 */
	private static function is_valid_token( $token ) {
		return (bool) preg_match( '/^[a-f0-9]{32}$/', $token );
	}

	/**
	 * Poll a conversation, creating it on first contact.
	 *
	 * @return void
	 */
	public static function poll() {
		self::verify_public_nonce();

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$after = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
		$page  = isset( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : '';

		if ( ! self::is_valid_token( $token ) ) {
			$token = '';
		}

		$conversation = $token ? WPLC_DB::get_conversation_by_token( $token ) : null;

		if ( ! $conversation ) {
			// Conversations only begin through start(), once contact details exist.
			wp_send_json_error(
				array(
					'code'    => 'need_contact',
					'message' => __( 'Please share your details to start the chat.', 'wp-live-chat' ),
				),
				400
			);
		}

		$conversation_id = (int) $conversation->id;
		WPLC_DB::mark_read( $conversation_id, 'agent' );

		$messages = array();
		foreach ( WPLC_DB::get_messages( $conversation_id, $after ) as $row ) {
			$messages[] = WPLC_DB::format_message( $row );
		}

		wp_send_json_success(
			array(
				'token'    => $conversation->visitor_token,
				'status'   => $conversation->status,
				'online'   => WPLC_Presence::is_online(),
				'messages' => $messages,
			)
		);
	}

	/**
	 * Start a conversation once the visitor shares an email and contact number.
	 *
	 * This is the only place a conversation is created; poll() refuses to make
	 * one, so contact details are always captured before a chat begins.
	 *
	 * @return void
	 */
	public static function start() {
		self::verify_public_nonce();

		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$page  = isset( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : '';

		if ( ! is_email( $email ) ) {
			wp_send_json_error(
				array(
					'code'    => 'email',
					'message' => __( 'Please enter a valid email address.', 'wp-live-chat' ),
				),
				400
			);
		}

		$digits = preg_replace( '/\D/', '', $phone );

		if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
			wp_send_json_error(
				array(
					'code'    => 'phone',
					'message' => __( 'Please enter a valid contact number.', 'wp-live-chat' ),
				),
				400
			);
		}

		$token           = bin2hex( random_bytes( 16 ) );
		$conversation_id = (int) WPLC_DB::create_conversation(
			$token,
			$page,
			mb_substr( $name, 0, 100 ),
			mb_substr( $email, 0, 190 ),
			mb_substr( trim( $phone ), 0, 40 )
		);

		if ( ! $conversation_id ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not start the chat. Please try again.', 'wp-live-chat' ) ),
				500
			);
		}

		$conversation = WPLC_DB::get_conversation( $conversation_id );
		$messages     = array();

		foreach ( WPLC_DB::get_messages( $conversation_id ) as $row ) {
			$messages[] = WPLC_DB::format_message( $row );
		}

		wp_send_json_success(
			array(
				'token'    => $token,
				'status'   => $conversation ? (string) $conversation->status : 'open',
				'online'   => WPLC_Presence::is_online(),
				'messages' => $messages,
			)
		);
	}

	/**
	 * Store a visitor message.
	 *
	 * @return void
	 */
	public static function send() {
		self::verify_public_nonce();

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

		$body = isset( $_POST['message'] )
			? trim( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) )
			: '';

		if ( ! self::is_valid_token( $token ) ) {
			wp_send_json_error(
				array(
					'code'    => 'no_thread',
					'message' => __( 'Conversation not found. Please reload the page.', 'wp-live-chat' ),
				),
				400
			);
		}

		$conversation = WPLC_DB::get_conversation_by_token( $token );

		if ( ! $conversation ) {
			wp_send_json_error(
				array(
					'code'    => 'no_thread',
					'message' => __( 'Conversation not found. Please reload the page.', 'wp-live-chat' ),
				),
				400
			);
		}

		if ( 'open' !== $conversation->status ) {
			wp_send_json_error(
				array(
					'code'    => 'closed',
					'message' => __( 'This conversation is closed.', 'wp-live-chat' ),
				),
				400
			);
		}

		if ( '' === $body ) {
			wp_send_json_error(
				array(
					'code'    => 'empty',
					'message' => __( 'Please type a message first.', 'wp-live-chat' ),
				),
				400
			);
		}

		$body = mb_substr( $body, 0, 2000 );

		// Simple flood guard: 20 messages per minute per visitor and address.
		$rate_key = 'wplc_rate_' . md5( $token . '|' . self::client_ip() );
		$hits     = (int) get_transient( $rate_key );

		if ( $hits >= 20 ) {
			wp_send_json_error(
				array(
					'code'    => 'slow_down',
					'message' => __( 'Too many messages. Please wait a moment.', 'wp-live-chat' ),
				),
				429
			);
		}

		set_transient( $rate_key, $hits + 1, MINUTE_IN_SECONDS );

		$conversation_id = (int) $conversation->id;

		$message_id = WPLC_DB::add_message( $conversation_id, 'visitor', get_current_user_id(), $body );
		$message    = WPLC_DB::get_message( $message_id );

		wp_send_json_success(
			array(
				'message' => $message ? WPLC_DB::format_message( $message ) : null,
			)
		);
	}

	/**
	 * Conversation list for the agent dashboard.
	 *
	 * @return void
	 */
	public static function admin_threads() {
		self::verify_admin();

		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'all';
		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$rows   = WPLC_DB::get_conversations( $status, $search );

		$threads = array();
		foreach ( $rows as $row ) {
			$threads[] = array(
				'id'      => (int) $row->id,
				'name'    => '' !== $row->visitor_name ? $row->visitor_name : __( 'Guest', 'wp-live-chat' ),
				'email'   => (string) $row->visitor_email,
				'phone'   => (string) $row->visitor_phone,
				'status'  => (string) $row->status,
				'unread'  => (int) $row->unread,
				'preview' => wp_trim_words( (string) $row->last_message, 12, '…' ),
				'time'    => (int) strtotime( $row->last_message_at . ' UTC' ),
			);
		}

		wp_send_json_success(
			array(
				'threads' => $threads,
				'unread'  => WPLC_DB::unread_count(),
			)
		);
	}

	/**
	 * Messages of one conversation for the agent dashboard.
	 *
	 * @return void
	 */
	public static function admin_thread() {
		self::verify_admin();

		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$after = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
		$row   = $id ? WPLC_DB::get_conversation( $id ) : null;

		if ( ! $row ) {
			wp_send_json_error(
				array( 'message' => __( 'Conversation not found.', 'wp-live-chat' ) ),
				404
			);
		}

		WPLC_DB::mark_read( $id, 'visitor' );

		$messages = array();
		foreach ( WPLC_DB::get_messages( $id, $after ) as $message ) {
			$messages[] = WPLC_DB::format_message( $message );
		}

		wp_send_json_success(
			array(
				'conversation' => array(
					'id'      => (int) $row->id,
					'name'    => '' !== $row->visitor_name ? $row->visitor_name : __( 'Guest', 'wp-live-chat' ),
					'email'   => (string) $row->visitor_email,
					'phone'   => (string) $row->visitor_phone,
					'page'    => (string) $row->page_url,
					'status'  => (string) $row->status,
					'created' => (int) strtotime( $row->created_at . ' UTC' ),
				),
				'messages'     => $messages,
			)
		);
	}

	/**
	 * Agent reply.
	 *
	 * @return void
	 */
	public static function admin_reply() {
		self::verify_admin();

		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$body = isset( $_POST['message'] )
			? trim( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) )
			: '';

		$row = $id ? WPLC_DB::get_conversation( $id ) : null;

		if ( ! $row ) {
			wp_send_json_error(
				array( 'message' => __( 'Conversation not found.', 'wp-live-chat' ) ),
				404
			);
		}

		if ( '' === $body ) {
			wp_send_json_error(
				array( 'message' => __( 'Please type a reply first.', 'wp-live-chat' ) ),
				400
			);
		}

		$message_id = WPLC_DB::add_message( $id, 'agent', get_current_user_id(), mb_substr( $body, 0, 2000 ) );
		$message    = WPLC_DB::get_message( $message_id );

		if ( 'open' !== $row->status ) {
			WPLC_DB::set_status( $id, 'open' );
		}

		wp_send_json_success(
			array(
				'message' => $message ? WPLC_DB::format_message( $message ) : null,
			)
		);
	}

	/**
	 * Open or close a conversation.
	 *
	 * @return void
	 */
	public static function admin_status() {
		self::verify_admin();

		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

		if ( ! in_array( $status, array( 'open', 'closed' ), true ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid status.', 'wp-live-chat' ) ),
				400
			);
		}

		if ( ! $id || ! WPLC_DB::get_conversation( $id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Conversation not found.', 'wp-live-chat' ) ),
				404
			);
		}

		WPLC_DB::set_status( $id, $status );

		wp_send_json_success( array( 'status' => $status ) );
	}

	/**
	 * Refresh the current agent's presence and report who is online.
	 *
	 * The dashboard calls this every 30 seconds while it is open; the widget
	 * reads the same presence on each of its polls.
	 *
	 * @return void
	 */
	public static function heartbeat() {
		self::verify_admin();

		WPLC_Presence::record();

		wp_send_json_success(
			array(
				'online' => true,
				'agents' => WPLC_Presence::count(),
			)
		);
	}
}
