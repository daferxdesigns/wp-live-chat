<?php
/**
 * Serial-number licensing and plan limits.
 *
 * A serial is self-contained: it carries its own expiry day, its plan and an
 * HMAC signature, so any site can validate it offline with no server call.
 *
 * Format: WPLC-AAAAA-BBBBB-CCCCC-DDDDD
 *   Payload (10 chars, signed):
 *     old serials  4 base32 chars of expiry day + 6 random chars
 *     new serials  4 base32 chars of expiry day + "1" + plan char + 4 random chars
 *   Signature: first 10 HMAC bytes mapped onto the alphabet.
 *
 * The "1" plan marker is not in the alphabet, so old and new serials are always
 * told apart. Old serials have no plan: they keep full access.
 *
 * Generate new serials with tools/generate-serials.mjs.
 *
 * @package WP_Live_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPLC_License
 */
class WPLC_License {

	const OPTION   = 'wplc_license';
	const SECRET   = 'a7f3c1d94e6b8205f14c98d3ab72e6051c8f4d37e9a26b5084fd1c7e3a96b2d4';
	const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
	const PREFIX   = 'WPLC';
	const EPOCH    = 1704067200; // 2024-01-01 00:00:00 UTC.
	const BODY_LEN = 20;
	const SIG_LEN  = 10;
	const CODE_LEN = 24;
	const MARKER   = '1';

	/**
	 * Licence window after expiry, in days: hidden history length.
	 */
	const GRACE_DAYS   = 30;
	const LIMITED_DAYS = 15;

	/**
	 * Where licence sales go.
	 *
	 * @return array
	 */
	public static function contact() {
		return array(
			'name'  => 'Daryl Impang',
			'email' => 'darl132@gmail.com',
		);
	}

	/**
	 * The three subscription plans.
	 *
	 * @return array
	 */
	public static function plans() {
		return array(
			'starter' => array(
				'label'      => __( 'Starter', 'wp-live-chat' ),
				'price'      => '29',
				'currency'   => 'AUD',
				'period'     => __( 'per month', 'wp-live-chat' ),
				'history'    => 90,
				'agents'     => 1,
				'full_leads' => false,
				'features'   => array(
					__( '1 agent', 'wp-live-chat' ),
					__( '90 days of chat and leads history', 'wp-live-chat' ),
					__( 'Colours, icons and button shape', 'wp-live-chat' ),
					__( 'Email alerts to one inbox', 'wp-live-chat' ),
				),
			),
			'growth'  => array(
				'label'      => __( 'Growth', 'wp-live-chat' ),
				'price'      => '59',
				'currency'   => 'AUD',
				'period'     => __( 'per month', 'wp-live-chat' ),
				'history'    => 365,
				'agents'     => 3,
				'full_leads' => true,
				'popular'    => true,
				'features'   => array(
					__( '3 agents', 'wp-live-chat' ),
					__( '365 days of history', 'wp-live-chat' ),
					__( 'Full leads view with the whole archive', 'wp-live-chat' ),
					__( 'Pre-chat rules, hours and auto-replies', 'wp-live-chat' ),
				),
			),
			'pro'     => array(
				'label'      => __( 'Pro', 'wp-live-chat' ),
				'price'      => '99',
				'currency'   => 'AUD',
				'period'     => __( 'per month', 'wp-live-chat' ),
				'history'    => 0,
				'agents'     => 0,
				'full_leads' => true,
				'features'   => array(
					__( 'Unlimited agents', 'wp-live-chat' ),
					__( 'Unlimited history, nothing hidden', 'wp-live-chat' ),
					__( 'Full leads view with every row', 'wp-live-chat' ),
					__( 'Priority help from the developer', 'wp-live-chat' ),
				),
			),
		);
	}

	/**
	 * Buy link for one plan: an email to the licence contact.
	 *
	 * @param string $plan Plan key.
	 * @return string
	 */
	public static function purchase_url( $plan = '' ) {
		$contact = self::contact();
		$plans   = self::plans();
		$label   = isset( $plans[ $plan ] ) ? $plans[ $plan ]['label'] : __( 'a plan', 'wp-live-chat' );

		$subject = sprintf(
			/* translators: 1: plan name, 2: site address */
			__( 'Live Chat license: %1$s for %2$s', 'wp-live-chat' ),
			$label,
			home_url()
		);

		$body = sprintf(
			/* translators: 1: plan name, 2: site name, 3: site address */
			__( "Hello Daryl,\n\nI would like to buy the %1\$s plan of WP Live Chat for %2\$s (%3\$s).\n\nPlease send me the serial number and payment details.\n\nThank you.", 'wp-live-chat' ),
			$label,
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			home_url()
		);

		return 'mailto:' . $contact['email'] . '?subject=' . rawurlencode( $subject ) . '&body=' . rawurlencode( $body );
	}

	/**
	 * Strip formatting and upper-case a serial.
	 *
	 * @param string $serial Raw input.
	 * @return string
	 */
	public static function normalize( $serial ) {
		return strtoupper( (string) preg_replace( '/[^0-9A-Za-z]/', '', (string) $serial ) );
	}

	/**
	 * Present a serial in its grouped form.
	 *
	 * @param string $serial Raw input.
	 * @return string
	 */
	public static function format( $serial ) {
		$code = self::normalize( $serial );

		if ( self::CODE_LEN !== strlen( $code ) ) {
			return (string) $serial;
		}

		return self::PREFIX . '-' . implode( '-', str_split( substr( $code, strlen( self::PREFIX ) ), 5 ) );
	}

	/**
	 * Check a serial's signature and read its expiry and plan.
	 *
	 * @param string $serial Raw input.
	 * @return array|null Array with serial, expires and plan, or null.
	 */
	public static function parse( $serial ) {
		$code = self::normalize( $serial );

		if ( self::CODE_LEN !== strlen( $code ) || 0 !== strpos( $code, self::PREFIX ) ) {
			return null;
		}

		$body = substr( $code, strlen( self::PREFIX ) );

		for ( $i = 0; $i < self::BODY_LEN; $i++ ) {
			$char = $body[ $i ];

			// The plan marker sits at payload position 4 and is outside the alphabet.
			if ( 4 === $i && self::MARKER === $char ) {
				continue;
			}

			if ( false === strpos( self::ALPHABET, $char ) ) {
				return null;
			}
		}

		$payload = substr( $body, 0, self::BODY_LEN - self::SIG_LEN );
		$sig     = substr( $body, self::BODY_LEN - self::SIG_LEN );

		if ( ! hash_equals( self::sign( $payload ), $sig ) ) {
			return null;
		}

		$days = self::decode( substr( $payload, 0, 4 ) );

		if ( null === $days ) {
			return null;
		}

		$plan = 'pro';

		if ( self::MARKER === $payload[4] ) {
			$codes = array(
				'A' => 'starter',
				'B' => 'growth',
				'C' => 'pro',
			);
			$plan  = isset( $codes[ $payload[5] ] ) ? $codes[ $payload[5] ] : 'growth';
		}

		return array(
			'serial'  => self::PREFIX . $body,
			// Valid through the end of the expiry day, UTC.
			'expires' => self::EPOCH + ( ( $days + 1 ) * DAY_IN_SECONDS ) - 1,
			'plan'    => $plan,
		);
	}

	/**
	 * Validate a serial for activation.
	 *
	 * @param string $serial Raw input.
	 * @return array|WP_Error Parsed serial on success.
	 */
	public static function validate( $serial ) {
		$parsed = self::parse( $serial );

		if ( null === $parsed ) {
			return new WP_Error(
				'wplc_license_invalid',
				__( 'That serial number is not valid. Check it and try again.', 'wp-live-chat' )
			);
		}

		if ( $parsed['expires'] <= time() ) {
			return new WP_Error(
				'wplc_license_expired',
				__( 'That serial number has expired. Enter a current one.', 'wp-live-chat' )
			);
		}

		return $parsed;
	}

	/**
	 * Stored licence data.
	 *
	 * @return array
	 */
	public static function current() {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * The serial this site is activated with.
	 *
	 * @return string
	 */
	public static function serial() {
		$license = self::current();

		return isset( $license['serial'] ) ? (string) $license['serial'] : '';
	}

	/**
	 * Expiry timestamp of the stored serial, or 0 when there is none.
	 *
	 * The expiry is re-read from the serial itself, so editing the option
	 * cannot extend it.
	 *
	 * @return int
	 */
	public static function expires() {
		$serial = self::serial();

		if ( '' === $serial ) {
			return 0;
		}

		$parsed = self::parse( $serial );

		return $parsed ? (int) $parsed['expires'] : 0;
	}

	/**
	 * Whether the site holds a valid, unexpired serial.
	 *
	 * @return bool
	 */
	public static function is_valid() {
		return self::expires() > time();
	}

	/**
	 * Plan key carried by the serial.
	 *
	 * @return string starter|growth|pro, or an empty string without a serial.
	 */
	public static function plan_key() {
		$parsed = self::parse( self::serial() );

		return $parsed ? (string) $parsed['plan'] : '';
	}

	/**
	 * Plan data for the current serial.
	 *
	 * @return array With key, label, history, agents and full_leads.
	 */
	public static function plan() {
		$plans = self::plans();
		$key   = self::plan_key();

		if ( isset( $plans[ $key ] ) ) {
			$plan         = $plans[ $key ];
			$plan['key']  = $key;

			return $plan;
		}

		return array(
			'key'        => '',
			'label'      => __( 'No active plan', 'wp-live-chat' ),
			'price'      => '',
			'currency'   => 'AUD',
			'period'     => '',
			'history'    => 0,
			'agents'     => 0,
			'full_leads' => false,
			'features'   => array(),
		);
	}

	/**
	 * Whether the whole settings screen can be changed.
	 *
	 * Without a live serial an editor may still change the basic look and text.
	 *
	 * @return bool
	 */
	public static function can_edit_all() {
		return self::is_valid();
	}

	/**
	 * How many days of history stay visible. 0 means no limit.
	 *
	 * Live plan: the plan length. Expired: 30 days for the first 30 days after
	 * expiry, then 15 days. No serial at all: 15 days.
	 *
	 * @return int
	 */
	public static function history_days() {
		if ( self::is_valid() ) {
			$plan = self::plan();

			return max( 0, (int) $plan['history'] );
		}

		$expires = self::expires();

		if ( $expires <= 0 ) {
			return self::LIMITED_DAYS;
		}

		$since = time() - $expires;

		return $since < ( self::GRACE_DAYS * DAY_IN_SECONDS ) ? self::GRACE_DAYS : self::LIMITED_DAYS;
	}

	/**
	 * Whether the site may open the complete lead archive.
	 *
	 * @return bool
	 */
	public static function full_leads_allowed() {
		if ( ! self::is_valid() ) {
			return false;
		}

		$plan = self::plan();

		return ! empty( $plan['full_leads'] );
	}

	/**
	 * How many agents the plan allows. 0 means no limit.
	 *
	 * @return int
	 */
	public static function agent_limit() {
		if ( ! self::is_valid() ) {
			return 0;
		}

		$plan = self::plan();

		return max( 0, (int) $plan['agents'] );
	}

	/**
	 * Whole days remaining on the licence.
	 *
	 * @return int
	 */
	public static function days_left() {
		$expires = self::expires();

		if ( $expires <= time() ) {
			return 0;
		}

		return (int) ceil( ( $expires - time() ) / DAY_IN_SECONDS );
	}

	/**
	 * Activate a serial on this site.
	 *
	 * @param string $serial Raw input.
	 * @return array|WP_Error
	 */
	public static function activate( $serial ) {
		$parsed = self::validate( $serial );

		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		update_option(
			self::OPTION,
			array(
				'serial'    => $parsed['serial'],
				'activated' => time(),
			),
			false
		);

		return $parsed;
	}

	/**
	 * Remove the licence from this site.
	 *
	 * @return void
	 */
	public static function deactivate() {
		delete_option( self::OPTION );
	}

	/**
	 * Signature for a payload.
	 *
	 * @param string $payload Ten-character payload.
	 * @return string
	 */
	private static function sign( $payload ) {
		$raw = hash_hmac( 'sha256', $payload, self::SECRET, true );
		$out = '';

		for ( $i = 0; $i < self::SIG_LEN; $i++ ) {
			$out .= self::ALPHABET[ ord( $raw[ $i ] ) & 31 ];
		}

		return $out;
	}

	/**
	 * Decode base32 characters into an integer.
	 *
	 * @param string $chars Encoded characters.
	 * @return int|null
	 */
	private static function decode( $chars ) {
		$value = 0;
		$len   = strlen( $chars );

		for ( $i = 0; $i < $len; $i++ ) {
			$pos = strpos( self::ALPHABET, $chars[ $i ] );

			if ( false === $pos ) {
				return null;
			}

			$value = ( $value * 32 ) + $pos;
		}

		return $value;
	}
}
