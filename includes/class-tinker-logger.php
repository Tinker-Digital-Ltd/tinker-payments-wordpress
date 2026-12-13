<?php
/**
 * Tinker logger.
 *
 * @package TinkerPaymentsWordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logs to the PHP error log with secret redaction.
 */
class Tinker_Logger {

	/**
	 * Log an error message.
	 *
	 * @param string $message Message.
	 */
	public function error( $message ) {
		$sanitized = preg_replace( '/(secret|key|token|signature)\s*[:=]\s*[^\s]+/i', '$1=[REDACTED]', (string) $message );
		error_log( '[tinker-payments] ' . $sanitized ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}
