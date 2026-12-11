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
			'wplc_start'  => 'start',
			'wplc_poll'   => 'poll',
			'wplc_send'   => 'send',
			'wplc_typing' => 'typing',
			'wplc_rate'   => 'rate',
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
			'wplc_admin_typing'  => 'admin_typing',
			'wplc_admin_lead'    => 'admin_lead',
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
	 * Transient key for one side's typing flag.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $side            visitor|agent.
	 * @return string
	 */
	private static function typing_key( $conversation_id, $side ) {
		return 'wplc_typing_' . ( 'agent' === $side ? 'a' : 'v' ) . '_' . (int) $conversation_id;
	}

	/**
	 * Flag one side as typing for a few seconds.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $side            visitor|agent.
	 * @return void
	 */
	private static function set_typing( $conversation_id, $side ) {
		set_transient( self::typing_key( $conversation_id, $side ), 1, 6 );
	}

	/**
	 * Whether the other side is typing right now.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $side            Side to look up.
	 * @return bool
	 */
	private static function is_typing( $conversation_id, $side ) {
		return (bool) get_transient( self::typing_key( $conversation_id, $side ) );
	}

	/**
	 * Everything the widget needs after a poll or a new conversation.
	 *
	 * @param object $conversation Conversation row.
	 * @param array  $messages     Formatted messages.
	 * @return array
	 */
	private static function visitor_payload( $conversation, $messages ) {
		$settings = WPLC_DB::get_settings();
		$hours    = WPLC_Hours::is_open();
		$online   = $hours && WPLC_Presence::is_online();
		$notice   = '';

		if ( ! $online ) {
			$notice = $hours ? (string) $settings['away_message'] : WPLC_Hours::closed_notice();
		}

		return array(
			'token'      => (string) $conversation->visitor_token,
			'status'     => (string) $conversation->status,
			'online'     => $online,
			'hours_open' => $hours,
			'notice'     => $notice,
			'typing'     => self::is_typing( (int) $conversation->id, 'agent' ),
			'rating'     => (int) $conversation->rating,
			'rating_on'  => ! empty( $settings['rating_enabled'] ),
			'messages'   => $messages,
		);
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

		wp_send_json_success( self::visitor_payload( $conversation, $messages ) );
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

		$first = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$last  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$page  = isset( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : '';

		$first = mb_substr( $first, 0, 100 );
		$last  = mb_substr( $last, 0, 100 );

		$settings = WPLC_DB::get_settings();
		$contact  = ! empty( $settings['show_contact_form'] );
		$digits   = preg_replace( '/\D/', '', $phone );

		if ( $contact ) {
			// The pre-chat form enforces only the fields the admin marked required.
			if ( ! empty( $settings['require_name'] ) && '' === $first ) {
				wp_send_json_error(
					array(
						'code'    => 'name',
						'message' => __( 'Please enter your first name.', 'wp-live-chat' ),
					),
					400
				);
			}

			if ( ! empty( $settings['require_last_name'] ) && '' === $last ) {
				wp_send_json_error(
					array(
						'code'    => 'last_name',
						'message' => __( 'Please enter your last name.', 'wp-live-chat' ),
					),
					400
				);
			}

			if ( '' !== $email && ! is_email( $email ) ) {
				wp_send_json_error(
					array(
						'code'    => 'email',
						'message' => __( 'Please enter a valid email address.', 'wp-live-chat' ),
					),
					400
				);
			}

			if ( ! empty( $settings['require_email'] ) && ! is_email( $email ) ) {
				wp_send_json_error(
					array(
						'code'    => 'email',
						'message' => __( 'Please enter your email address.', 'wp-live-chat' ),
					),
					400
				);
			}

			if ( '' !== $digits && ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) ) {
				wp_send_json_error(
					array(
						'code'    => 'phone',
						'message' => __( 'Please enter a valid contact number.', 'wp-live-chat' ),
					),
					400
				);
			}

			if ( ! empty( $settings['require_phone'] ) && ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) ) {
				wp_send_json_error(
					array(
						'code'    => 'phone',
						'message' => __( 'Please enter your contact number.', 'wp-live-chat' ),
					),
					400
				);
			}
		} else {
			// With the pre-chat form switched off, chats start as a guest.
			$first = '';
			$last  = '';
			$email = '';
			$phone = '';
		}

		// Contact-detail spam guard: five new conversations per address per 10 minutes.
		$start_key = 'wplc_start_' . md5( self::client_ip() );
		$starts    = (int) get_transient( $start_key );

		if ( $starts >= 5 ) {
			wp_send_json_error(
				array(
					'code'    => 'slow_down',
					'message' => __( 'Too many chats started from this connection. Please try again in a few minutes.', 'wp-live-chat' ),
				),
				429
			);
		}

		set_transient( $start_key, $starts + 1, 10 * MINUTE_IN_SECONDS );

		$token           = bin2hex( random_bytes( 16 ) );
		$conversation_id = (int) WPLC_DB::create_conversation(
			$token,
			$page,
			$first,
			$last,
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

		if ( ! $conversation ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not start the chat. Please try again.', 'wp-live-chat' ) ),
				500
			);
		}

		wp_send_json_success( self::visitor_payload( $conversation, $messages ) );
	}

	/**
	 * Flag the visitor as typing so the dashboard can show an indicator.
	 *
	 * @return void
	 */
	public static function typing() {
		self::verify_public_nonce();

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

		$conversation = self::is_valid_token( $token ) ? WPLC_DB::get_conversation_by_token( $token ) : null;

		if ( ! $conversation || 'open' !== $conversation->status ) {
			wp_send_json_success( array( 'typing' => false ) );
		}

		self::set_typing( (int) $conversation->id, 'visitor' );

		wp_send_json_success( array( 'typing' => true ) );
	}

	/**
	 * Store the visitor's satisfaction rating for a conversation.
	 *
	 * @return void
	 */
	public static function rate() {
		self::verify_public_nonce();

		$settings = WPLC_DB::get_settings();

		if ( empty( $settings['rating_enabled'] ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Ratings are switched off.', 'wp-live-chat' ) ),
				403
			);
		}

		$token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$rating = isset( $_POST['rating'] ) ? absint( $_POST['rating'] ) : 0;

		$conversation = self::is_valid_token( $token ) ? WPLC_DB::get_conversation_by_token( $token ) : null;

		if ( ! $conversation ) {
			wp_send_json_error(
				array( 'message' => __( 'Conversation not found.', 'wp-live-chat' ) ),
				404
			);
		}

		if ( $rating < 1 || $rating > 5 ) {
			wp_send_json_error(
				array( 'message' => __( 'Please choose a rating from 1 to 5.', 'wp-live-chat' ) ),
				400
			);
		}

		if ( ! WPLC_DB::set_rating( (int) $conversation->id, $rating ) ) {
			wp_send_json_error(
				array(
					'code'    => 'already',
					'message' => __( 'Thanks — this chat has already been rated.', 'wp-live-chat' ),
				),
				409
			);
		}

		wp_send_json_success( array( 'rating' => max( 1, min( 5, $rating ) ) ) );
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

		// Tell the team by email when nobody is watching the dashboard.
		WPLC_DB::notify_new_message( $conversation_id, $body, WPLC_DB::display_name( $conversation ) );

		delete_transient( self::typing_key( $conversation_id, 'visitor' ) );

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
				'name'    => WPLC_DB::display_name( $row ),
				'email'   => (string) $row->visitor_email,
				'phone'   => (string) $row->visitor_phone,
				'status'  => (string) $row->status,
				'lead'    => (string) $row->lead_status,
				'rating'  => (int) $row->rating,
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
					'name'    => WPLC_DB::display_name( $row ),
					'first'   => (string) $row->visitor_name,
					'last'    => (string) $row->visitor_last_name,
					'email'   => (string) $row->visitor_email,
					'phone'   => (string) $row->visitor_phone,
					'page'    => (string) $row->page_url,
					'status'  => (string) $row->status,
					'lead'    => (string) $row->lead_status,
					'rating'  => (int) $row->rating,
					'typing'  => self::is_typing( $id, 'visitor' ),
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

		delete_transient( self::typing_key( $id, 'agent' ) );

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
				'online'     => true,
				'agents'     => WPLC_Presence::count(),
				'hours_open' => WPLC_Hours::is_open(),
			)
		);
	}

	/**
	 * Flag the agent as typing so the visitor sees an indicator.
	 *
	 * @return void
	 */
	public static function admin_typing() {
		self::verify_admin();

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		if ( ! $id || ! WPLC_DB::get_conversation( $id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Conversation not found.', 'wp-live-chat' ) ),
				404
			);
		}

		self::set_typing( $id, 'agent' );

		wp_send_json_success( array( 'typing' => true ) );
	}

	/**
	 * Move a conversation through the lead stages.
	 *
	 * @return void
	 */
	public static function admin_lead() {
		self::verify_admin();

		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

		if ( ! $id || ! WPLC_DB::get_conversation( $id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Conversation not found.', 'wp-live-chat' ) ),
				404
			);
		}

		if ( ! WPLC_DB::set_lead_status( $id, $status ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid lead stage.', 'wp-live-chat' ) ),
				400
			);
		}

		wp_send_json_success( array( 'status' => $status ) );
	}
}
