<?php

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public function __construct( $code = '' ) {
			$this->code = $code;
		}
		public function get_error_code() {
			return $this->code;
		}
	}
}

function sanitize_text_field( $value ) {
	return is_string( $value ) ? trim( $value ) : $value;
}

function sanitize_email( $value ) {
	return is_string( $value ) ? trim( $value ) : $value;
}

function esc_url_raw( $value ) {
	return is_string( $value ) ? trim( $value ) : $value;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function apply_filters( $hook, $value ) {
	return $value;
}

require_once dirname( __DIR__ ) . '/includes/class-tinker-wp-logger.php';
require_once dirname( __DIR__ ) . '/includes/class-tinker-wp-client.php';
require_once dirname( __DIR__ ) . '/includes/class-tinker-wp-webhook-controller.php';

function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags );
}
