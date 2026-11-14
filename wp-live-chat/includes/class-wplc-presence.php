<?php
/**
 * Agent presence: which agents currently have the chat dashboard open.
 *
 * @package WP_Live_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPLC_Presence
 *
 * Presence lives in one transient holding user ID => last heartbeat timestamp.
 * The dashboard sends a heartbeat every HEARTBEAT seconds; an agent counts as
 * online while their last heartbeat is newer than WINDOW seconds. When nobody
 * reports in, the transient expires on its own and the widget shows as away.
 */
class WPLC_Presence {

	/**
	 * Transient holding the heartbeat map.
	 */
	const TRANSIENT = 'wplc_agents_online';

	/**
	 * Seconds a saved heartbeat keeps an agent online. Three heartbeats, so a
	 * single slow request does not flip the widget to away.
	 */
	const WINDOW = 75;

	/**
	 * Seconds between dashboard heartbeats. Kept in sync with admin.js.
	 */
	const HEARTBEAT = 30;

	/**
	 * Store a heartbeat for the current agent.
	 *
	 * @return void
	 */
	public static function record() {
		$user_id = get_current_user_id();

		if ( ! $user_id || ! self::can_answer() ) {
			return;
		}

		$now    = time();
		$agents = self::stored();

		$agents[ $user_id ] = $now;

		foreach ( $agents as $id => $stamp ) {
			if ( (int) $stamp < $now - self::WINDOW ) {
				unset( $agents[ $id ] );
			}
		}

		set_transient( self::TRANSIENT, $agents, self::WINDOW + self::HEARTBEAT );
	}

	/**
	 * IDs of agents whose heartbeat is still fresh.
	 *
	 * @return int[]
	 */
	public static function online_agents() {
		$cutoff = time() - self::WINDOW;
		$online = array();

		foreach ( self::stored() as $user_id => $stamp ) {
			if ( (int) $stamp >= $cutoff ) {
				$online[] = (int) $user_id;
			}
		}

		return $online;
	}

	/**
	 * Whether at least one agent is at the dashboard right now.
	 *
	 * @return bool
	 */
	public static function is_online() {
		return ! empty( self::online_agents() );
	}

	/**
	 * Number of agents currently online.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::online_agents() );
	}

	/**
	 * Whether the current user may answer conversations.
	 *
	 * @return bool
	 */
	private static function can_answer() {
		return current_user_can( 'wplc_manage_chats' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Stored heartbeat map, whatever its age.
	 *
	 * @return array
	 */
	private static function stored() {
		$agents = get_transient( self::TRANSIENT );

		return is_array( $agents ) ? $agents : array();
	}
}
