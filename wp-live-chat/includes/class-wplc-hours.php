<?php
/**
 * Business hours: opening schedule in the site timezone.
 *
 * @package WP_Live_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPLC_Hours
 *
 * The schedule is stored as seven day entries (`mon` … `sun`) with an open
 * time, a close time and a closed flag, all in the site's own timezone. When
 * business hours are switched off every day counts as open, so the widget
 * falls back to plain agent presence.
 */
class WPLC_Hours {

	/**
	 * Day keys in week order.
	 *
	 * @return string[]
	 */
	public static function day_keys() {
		return array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
	}

	/**
	 * Translated day labels keyed by day key.
	 *
	 * @return array
	 */
	public static function day_labels() {
		return array(
			'mon' => __( 'Monday', 'wp-live-chat' ),
			'tue' => __( 'Tuesday', 'wp-live-chat' ),
			'wed' => __( 'Wednesday', 'wp-live-chat' ),
			'thu' => __( 'Thursday', 'wp-live-chat' ),
			'fri' => __( 'Friday', 'wp-live-chat' ),
			'sat' => __( 'Saturday', 'wp-live-chat' ),
			'sun' => __( 'Sunday', 'wp-live-chat' ),
		);
	}

	/**
	 * Default weekly schedule: weekdays 9–5, weekend closed.
	 *
	 * @return array
	 */
	public static function default_schedule() {
		return WPLC_DB::default_hours();
	}

	/**
	 * Whether business hours are in use at all.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = WPLC_DB::get_settings();

		return ! empty( $settings['hours_enabled'] );
	}

	/**
	 * Sanitized schedule.
	 *
	 * @return array
	 */
	public static function schedule() {
		$settings = WPLC_DB::get_settings();

		return WPLC_DB::normalize_hours( isset( $settings['hours'] ) ? $settings['hours'] : array() );
	}

	/**
	 * Whether the site is inside opening hours right now.
	 *
	 * Returns true when business hours are switched off, so callers can always
	 * ask "may someone answer?" without checking the setting first.
	 *
	 * @return bool
	 */
	public static function is_open() {
		if ( ! self::is_enabled() ) {
			return true;
		}

		$schedule = self::schedule();
		$now      = current_datetime();
		$key      = strtolower( $now->format( 'D' ) );

		if ( ! isset( $schedule[ $key ] ) ) {
			return true;
		}

		return self::day_is_open( $schedule[ $key ], $now->format( 'H:i' ) );
	}

	/**
	 * Whether one day entry covers the given clock time.
	 *
	 * A close time earlier than the open time means the window runs past
	 * midnight, e.g. 18:00–02:00.
	 *
	 * @param array  $day     Day entry with open, close and closed keys.
	 * @param string $current Time in H:i.
	 * @return bool
	 */
	private static function day_is_open( $day, $current ) {
		if ( ! empty( $day['closed'] ) ) {
			return false;
		}

		$open  = isset( $day['open'] ) ? $day['open'] : '';
		$close = isset( $day['close'] ) ? $day['close'] : '';

		if ( '' === $open || '' === $close || $open === $close ) {
			return false;
		}

		if ( $close > $open ) {
			return $current >= $open && $current < $close;
		}

		return $current >= $open || $current < $close;
	}

	/**
	 * Next moment the site opens, for the out-of-hours widget notice.
	 *
	 * @return array|null Array with day (may be empty for today) and time.
	 */
	public static function next_open() {
		if ( ! self::is_enabled() ) {
			return null;
		}

		$schedule = self::schedule();
		$labels   = self::day_labels();
		$now      = current_datetime();
		$today    = (int) $now->format( 'N' ) - 1;
		$current  = $now->format( 'H:i' );

		for ( $offset = 0; $offset < 8; $offset++ ) {
			$index = ( $today + $offset ) % 7;
			$key   = self::day_keys()[ $index ];
			$day   = $schedule[ $key ];

			if ( ! empty( $day['closed'] ) || '' === $day['open'] || $day['open'] === $day['close'] ) {
				continue;
			}

			if ( 0 === $offset ) {
				if ( $current < $day['open'] ) {
					return array(
						'day'  => '',
						'time' => self::format_time( $day['open'] ),
					);
				}

				continue;
			}

			return array(
				'day'  => $labels[ $key ],
				'time' => self::format_time( $day['open'] ),
			);
		}

		return null;
	}

	/**
	 * Notice shown to visitors outside business hours, including when the site
	 * opens again.
	 *
	 * @return string
	 */
	public static function closed_notice() {
		$settings = WPLC_DB::get_settings();
		$text     = trim( (string) $settings['closed_message'] );
		$next     = self::next_open();

		if ( ! $next ) {
			return $text;
		}

		$when = '' !== $next['day']
			? sprintf(
				/* translators: 1: day name, 2: time */
				__( 'We reopen %1$s at %2$s.', 'wp-live-chat' ),
				$next['day'],
				$next['time']
			)
			: sprintf(
				/* translators: %s: time */
				__( 'We reopen today at %s.', 'wp-live-chat' ),
				$next['time']
			);

		return trim( $text . ' ' . $when );
	}

	/**
	 * Human readable time from an H:i value, in the site's time format.
	 *
	 * @param string $value Time in H:i.
	 * @return string
	 */
	public static function format_time( $value ) {
		$parts = explode( ':', (string) $value );

		if ( 2 !== count( $parts ) ) {
			return (string) $value;
		}

		$local = new DateTimeImmutable(
			sprintf( '2020-01-01 %02d:%02d:00', (int) $parts[0], (int) $parts[1] ),
			wp_timezone()
		);

		$format = (string) get_option( 'time_format' );

		return wp_date( '' !== $format ? $format : 'g:i a', $local->getTimestamp() );
	}
}
