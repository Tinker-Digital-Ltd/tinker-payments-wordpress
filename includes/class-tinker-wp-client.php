<?php
/**
 * Tinker SDK client wrapper.
 *
 * @package TinkerPaymentsWordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin client abstraction for Tinker SDK calls.
 */
class Tinker_WP_Client {

	const GATEWAYS = array( 'mpesa', 'paystack', 'stripe' );

	/**
	 * Environment.
	 *
	 * @var string
	 */
	protected $environment;

	/**
	 * Public key.
	 *
	 * @var string
	 */
	protected $public_key;

	/**
	 * Secret key.
	 *
	 * @var string
	 */
	protected $secret_key;

	/**
	 * Logger.
	 *
	 * @var Tinker_WP_Logger
	 */
	protected $logger;

	/**
	 * SDK instance override.
	 *
	 * @var \Tinker\TinkerPayments|null
	 */
	protected $sdk;

	/**
	 * Constructor.
	 *
	 * @param string                      $environment Environment.
	 * @param string                      $public_key  Public key.
	 * @param string                      $secret_key  Secret key.
	 * @param Tinker_WP_Logger               $logger      Logger.
	 * @param \Tinker\TinkerPayments|null $sdk         Optional SDK instance.
	 */
	public function __construct( $environment, $public_key, $secret_key, Tinker_WP_Logger $logger, $sdk = null ) {
		$this->environment = ( 'live' === $environment ) ? 'live' : 'sandbox';
		$this->public_key  = (string) $public_key;
		$this->secret_key  = (string) $secret_key;
		$this->logger      = $logger;
		$this->sdk         = $sdk;
	}

	/**
	 * Validate and normalize gateway value.
	 *
	 * @param string $gateway Gateway.
	 * @return string
	 */
	public function normalize_gateway( $gateway ) {
		$normalized = strtolower( sanitize_text_field( (string) $gateway ) );
		return in_array( $normalized, self::GATEWAYS, true ) ? $normalized : 'paystack';
	}

	/**
	 * Initiate a payment.
	 *
	 * @param array $payload Payment payload.
	 * @return array|WP_Error
	 */
	public function initiate_payment( array $payload ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$request = new \Tinker\Model\DTO\InitiatePaymentRequest(
				(float) $payload['amount'],
				strtoupper( (string) $payload['currency'] ),
				$this->normalize_gateway( $payload['gateway'] ),
				(string) $payload['merchant_reference'],
				esc_url_raw( (string) $payload['return_url'] ),
				! empty( $payload['customer_phone'] ) ? sanitize_text_field( (string) $payload['customer_phone'] ) : null,
				! empty( $payload['customer_email'] ) ? sanitize_email( (string) $payload['customer_email'] ) : null,
				! empty( $payload['transaction_desc'] ) ? sanitize_text_field( (string) $payload['transaction_desc'] ) : null,
				isset( $payload['metadata'] ) && is_array( $payload['metadata'] ) ? $payload['metadata'] : null
			);

			$data = $sdk->transactions()->initiate( $request )->getInitiationData();
			if ( null === $data || '' === $data->paymentReference ) {
				return new WP_Error( 'tinker_invalid_initiate_response', 'Missing initiation data in SDK response.' );
			}

			return array(
				'payment_reference' => sanitize_text_field( $data->paymentReference ),
				'status'            => \Tinker\Enum\PaymentStatus::text( $data->status ),
				'authorization_url' => esc_url_raw( (string) $data->authorizationUrl ),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker initiate payment failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_initiate_failed', 'Failed to initiate payment with Tinker.' );
		}
	}

	/**
	 * Parse webhook payload through the SDK parser.
	 *
	 * @param string $payload Raw body.
	 * @return array|WP_Error
	 */
	public function parse_webhook_payload( $payload ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$event   = $sdk->webhooks()->handle( (string) $payload );
			$payment = ( 'payment' === $event->source && str_starts_with( $event->type, 'payment.' ) && isset( $event->rawData['status'] ) ) ? $event->getPaymentData() : null;
			$meta    = isset( $event->rawData['metadata'] ) && is_array( $event->rawData['metadata'] ) ? $event->rawData['metadata'] : array();

			return array(
				'id'            => $event->id,
				'type'          => $event->type,
				'source'        => $event->source,
				'is_setup_test' => $event->isSetupTest(),
				'status'        => null === $payment ? '' : \Tinker\Enum\PaymentStatus::text( $payment->status ),
				'payment_id'    => null === $payment ? '' : $payment->id,
				'reference'     => null === $payment ? '' : $payment->reference,
				'metadata'      => $meta,
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker webhook parse failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_webhook_parse_failed', 'Failed to parse webhook payload.' );
		}
	}

	/**
	 * Verify webhook signature through the SDK verifier.
	 *
	 * @param string $payload Raw body.
	 * @param string $secret  Webhook secret.
	 * @return bool|WP_Error
	 */
	public function verify_webhook_signature( $payload, $secret ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			return $sdk->webhooks()->verifySignature( (string) $payload, (string) $secret );
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker webhook signature verification failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_webhook_verify_failed', 'Failed to verify webhook signature.' );
		}
	}

	/**
	 * Build SDK instance.
	 *
	 * @return \Tinker\TinkerPayments|WP_Error
	 */
	protected function build_sdk() {
		if ( null !== $this->sdk ) {
			return $this->sdk;
		}

		if ( ! class_exists( '\\Tinker\\TinkerPayments' ) ) {
			return new WP_Error( 'tinker_sdk_missing', 'Tinker SDK is not installed. Run composer install.' );
		}

		if ( '' === $this->public_key || '' === $this->secret_key ) {
			return new WP_Error( 'tinker_missing_keys', 'Missing Tinker API keys.' );
		}

		$base_url = apply_filters( 'tinker_api_base_url', ( 'live' === $this->environment ) ? 'https://api.tinkerpayments.com/v1' : 'https://sandbox-api.tinkerpayments.com/v1', $this->environment );
		return new \Tinker\TinkerPayments( $this->public_key, $this->secret_key, null, null, $base_url );
	}
}
