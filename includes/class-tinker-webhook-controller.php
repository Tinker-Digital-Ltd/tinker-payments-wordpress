<?php
/**
 * Tinker webhook controller.
 *
 * @package TinkerPaymentsWordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the webhook REST route.
 */
class Tinker_Webhook_Controller {

	const STATUSES = array( 'pending', 'authorised', 'success', 'cancelled', 'failed', 'blocked', 'refunded', 'partially_refunded', 'expired', 'reversed' );

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST route.
	 */
	public function register_routes() {
		register_rest_route(
			'tinker-wp/v1',
			'/webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Map an SDK payment status to a stored status.
	 *
	 * @param string $status SDK status.
	 * @return string Empty string when the status is unknown.
	 */
	public static function map_status( $status ) {
		$status = strtolower( trim( (string) $status ) );
		return in_array( $status, self::STATUSES, true ) ? $status : '';
	}

	/**
	 * Process an inbound webhook.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_webhook( WP_REST_Request $request ) {
		$client  = Tinker_Settings::client();
		$payload = (string) $request->get_body();

		$decoded = json_decode( $payload, true );
		$source  = is_array( $decoded ) && isset( $decoded['source'] ) ? $decoded['source'] : 'payment';
		if ( ! in_array( $source, array( 'payment', 'onboarding' ), true ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$event = $client->parse_webhook_payload( $payload );
		if ( is_wp_error( $event ) ) {
			return new WP_Error( 'tinker_invalid_payload', 'Invalid webhook payload.', array( 'status' => 400 ) );
		}

		$verified = $client->verify_webhook_signature( $payload, Tinker_Settings::get( 'webhook_secret' ) );
		if ( is_wp_error( $verified ) || ! $verified ) {
			return new WP_Error( 'tinker_invalid_signature', 'Invalid webhook signature.', array( 'status' => 401 ) );
		}

		$status = self::map_status( $event['status'] );
		if ( '' === $status ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$post_id = $this->resolve_payment( $event );
		if ( 0 === $post_id ) {
			return new WP_REST_Response(
				array(
					'ok'      => true,
					'ignored' => true,
				),
				202
			);
		}

		$processed = get_post_meta( $post_id, '_tinker_processed_events', true );
		$processed = is_array( $processed ) ? $processed : array();
		if ( in_array( $event['id'], $processed, true ) ) {
			return new WP_REST_Response(
				array(
					'ok'        => true,
					'duplicate' => true,
				),
				200
			);
		}

		$previous    = (string) get_post_meta( $post_id, '_tinker_status', true );
		$processed[] = $event['id'];
		update_post_meta( $post_id, '_tinker_processed_events', array_slice( $processed, -50 ) );
		update_post_meta( $post_id, '_tinker_status', $status );
		if ( '' !== $event['payment_id'] ) {
			update_post_meta( $post_id, '_tinker_payment_id', $event['payment_id'] );
		}

		if ( $previous !== $status ) {
			/**
			 * Fires when a payment record changes status.
			 *
			 * @param int    $post_id Payment post ID.
			 * @param string $status  New status.
			 * @param array  $event   Parsed webhook event.
			 */
			do_action( 'tinker_payment_status_changed', $post_id, $status, $event );
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Find the payment record for an event.
	 *
	 * @param array $event Parsed event.
	 * @return int Post ID, 0 when not found.
	 */
	protected function resolve_payment( array $event ) {
		$post_id = isset( $event['metadata']['post_id'] ) ? absint( $event['metadata']['post_id'] ) : 0;
		if ( $post_id > 0 && Tinker_Payment_Post_Type::POST_TYPE === get_post_type( $post_id ) ) {
			return $post_id;
		}

		if ( '' === $event['reference'] ) {
			return 0;
		}

		$ids = get_posts(
			array(
				'post_type'      => Tinker_Payment_Post_Type::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_tinker_payment_reference', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $event['reference'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return empty( $ids ) ? 0 : (int) $ids[0];
	}
}
