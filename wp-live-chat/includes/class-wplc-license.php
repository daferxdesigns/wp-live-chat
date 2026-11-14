<?php
/**
 * Serial-number licensing.
 *
 * A serial is self-contained: it carries its own expiry day and an HMAC
 * signature, so any site can validate it offline with no server call.
 *
 * Format: WPLC-AAAAA-BBBBB-CCCCC-DDDDD
 *   AAAAA BBBBB  payload: 4 base32 chars of expiry day + 6 random chars
 *   CCCCC DDDDD  signature: first 10 HMAC bytes mapped onto the alphabet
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
	 * Check a serial's signature and read its expiry.
	 *
	 * @param string $serial Raw input.
	 * @return array|null Array with serial and expires, or null when unreadable.
	 */
	public static function parse( $serial ) {
		$code = self::normalize( $serial );

		if ( self::CODE_LEN !== strlen( $code ) || 0 !== strpos( $code, self::PREFIX ) ) {
			return null;
		}

		$body = substr( $code, strlen( self::PREFIX ) );

		for ( $i = 0; $i < self::BODY_LEN; $i++ ) {
			if ( false === strpos( self::ALPHABET, $body[ $i ] ) ) {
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

		return array(
			'serial'  => self::PREFIX . $body,
			// Valid through the end of the expiry day, UTC.
			'expires' => self::EPOCH + ( ( $days + 1 ) * DAY_IN_SECONDS ) - 1,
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
