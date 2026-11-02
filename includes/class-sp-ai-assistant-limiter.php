<?php
/**
 * Per-visitor rate limits and the site-wide daily model cap.
 *
 * Counts live in transients, keyed by a hash of the client IP. The raw IP is never stored.
 * Windows are fixed from the first hit, so a later hit does not extend the window.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request limiter.
 */
class SP_AI_Assistant_Limiter {

	const MESSAGE_BURST = 20;
	const MESSAGE_DAY   = 120;
	const SUBMIT_HOUR   = 3;

	/**
	 * Whether this visitor may send another message. Increments the counters when allowed.
	 *
	 * @return bool
	 */
	public static function allow_message() {
		if ( self::count( 'msg10' ) >= self::MESSAGE_BURST || self::count( 'msg1d' ) >= self::MESSAGE_DAY ) {
			return false;
		}
		self::bump( 'msg10', 10 * MINUTE_IN_SECONDS );
		self::bump( 'msg1d', DAY_IN_SECONDS );
		return true;
	}

	/**
	 * Whether this visitor may submit another brief. Increments the counter when allowed.
	 *
	 * @return bool
	 */
	public static function allow_submit() {
		if ( self::count( 'submit' ) >= self::SUBMIT_HOUR ) {
			return false;
		}
		self::bump( 'submit', HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Whether the site may make another model call today. Increments the counter when allowed.
	 *
	 * The cap is a kill switch at 0. It resets at midnight in the site timezone.
	 *
	 * @return bool
	 */
	public static function allow_model_call() {
		if ( self::count( 'turns', false ) >= SP_AI_Assistant_Config::daily_turn_cap() ) {
			return false;
		}
		self::bump( 'turns', self::seconds_until_midnight(), false );
		return true;
	}

	/**
	 * Current count for a bucket, or 0 when the window has expired.
	 *
	 * @param string $name       Bucket name.
	 * @param bool   $per_client Scope the bucket to this visitor.
	 * @return int
	 */
	private static function count( $name, $per_client = true ) {
		$row = self::read( self::key( $name, $per_client ) );
		return $row ? (int) $row['n'] : 0;
	}

	/**
	 * Add one hit, keeping the window that started with the first hit.
	 *
	 * @param string $name       Bucket name.
	 * @param int    $ttl        Window length in seconds.
	 * @param bool   $per_client Scope the bucket to this visitor.
	 */
	private static function bump( $name, $ttl, $per_client = true ) {
		$key   = self::key( $name, $per_client );
		$row   = self::read( $key );
		$until = $row ? (int) $row['until'] : time() + $ttl;
		set_transient(
			$key,
			array(
				'n'     => $row ? (int) $row['n'] + 1 : 1,
				'until' => $until,
			),
			max( 1, $until - time() )
		);
	}

	/**
	 * Stored count, when its window is still open.
	 *
	 * @param string $key Transient key.
	 * @return array|null { n, until }
	 */
	private static function read( $key ) {
		$value = get_transient( $key );
		if ( ! is_array( $value ) || (int) ( $value['until'] ?? 0 ) <= time() ) {
			return null;
		}
		return $value;
	}

	/**
	 * Transient key. Per-visitor keys use a salted hash of REMOTE_ADDR.
	 *
	 * @param string $name       Bucket name.
	 * @param bool   $per_client Scope the bucket to this visitor.
	 * @return string
	 */
	private static function key( $name, $per_client ) {
		$scope = 'site';
		if ( $per_client ) {
			$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
			$ip    = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
			$scope = substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 40 );
		}
		return 'sp_ai_' . $name . '_' . $scope;
	}

	/**
	 * Seconds until midnight in the site timezone. At least a minute, so a request at
	 * 23:59 still has a window.
	 *
	 * @return int
	 */
	private static function seconds_until_midnight() {
		$now      = new DateTimeImmutable( 'now', wp_timezone() );
		$midnight = $now->modify( 'tomorrow' )->setTime( 0, 0 );
		return max( MINUTE_IN_SECONDS, $midnight->getTimestamp() - $now->getTimestamp() );
	}
}
