<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tinker\TinkerPayments;
use Tinker\Webhook\WebhookHandler;

final class TinkerWebhookTest extends TestCase {
	private function signed_body( string $status, string $secret ): string {
		$event = array(
			'id'        => 'evt_1',
			'type'      => 'payment.completed',
			'source'    => 'payment',
			'timestamp' => '2026-01-01T00:00:00Z',
			'data'      => array(
				'amount'     => 100,
				'channel'    => 'mpesa',
				'created_at' => '2026-01-01T00:00:00Z',
				'currency'   => 'KES',
				'id'         => 'pay_1',
				'metadata'   => array( 'post_id' => 7 ),
				'reference'  => 'TXN-9',
				'status'     => $status,
			),
			'meta'      => array(
				'app_id'  => 'app',
				'version' => '1.0',
			),
		);
		$json  = wp_json_encode( $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		$event['security'] = array(
			'algorithm' => 'HMAC-SHA256',
			'signature' => 'sha256=' . hash_hmac( 'sha256', (string) $json, $secret ),
		);

		return (string) wp_json_encode( $event );
	}

	private function client(): Tinker_WP_Client {
		$sdk = $this->createMock( TinkerPayments::class );
		$sdk->method( 'webhooks' )->willReturn( new WebhookHandler() );

		return new Tinker_WP_Client( 'sandbox', 'pk', 'sk', new Tinker_WP_Logger(), $sdk );
	}

	public function test_parse_extracts_payment_fields(): void {
		$event = $this->client()->parse_webhook_payload( $this->signed_body( 'completed', 's3cret' ) );

		$this->assertSame( 'evt_1', $event['id'] );
		$this->assertSame( 'success', $event['status'] );
		$this->assertSame( 'pay_1', $event['payment_id'] );
		$this->assertSame( 'TXN-9', $event['reference'] );
		$this->assertSame( 7, $event['metadata']['post_id'] );
	}

	public function test_non_payment_event_has_no_status(): void {
		$body         = json_decode( $this->signed_body( 'success', 's' ), true );
		$body['type'] = 'purchase.completed';

		$event = $this->client()->parse_webhook_payload( wp_json_encode( $body ) );

		$this->assertSame( '', $event['status'] );
	}

	public function test_parse_invalid_json_returns_wp_error(): void {
		$this->assertInstanceOf( WP_Error::class, $this->client()->parse_webhook_payload( 'not json' ) );
	}

	public function test_signature_verification(): void {
		$body   = $this->signed_body( 'success', 's3cret' );
		$client = $this->client();

		$this->assertTrue( $client->verify_webhook_signature( $body, 's3cret' ) );
		$this->assertFalse( $client->verify_webhook_signature( $body, 'wrong' ) );
		$this->assertFalse( $client->verify_webhook_signature( $body, '' ) );
	}

	#[DataProvider( 'status_provider' )]
	public function test_status_mapping( string $input, string $expected ): void {
		$this->assertSame( $expected, Tinker_WP_Webhook_Controller::map_status( $input ) );
	}

	public static function status_provider(): array {
		return array(
			'success'   => array( 'success', 'success' ),
			'uppercase' => array( 'FAILED', 'failed' ),
			'cancelled' => array( 'cancelled', 'cancelled' ),
			'refunded'  => array( 'partially_refunded', 'partially_refunded' ),
			'unknown'   => array( 'weird', '' ),
			'empty'     => array( '', '' ),
		);
	}
}
