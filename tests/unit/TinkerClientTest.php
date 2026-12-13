<?php

use PHPUnit\Framework\TestCase;
use Tinker\Api\TransactionManager;
use Tinker\Model\DTO\InitiatePaymentRequest;
use Tinker\Model\Transaction;
use Tinker\TinkerPayments;

final class TinkerClientTest extends TestCase {
	private function client( $sdk = null ): Tinker_WP_Client {
		return new Tinker_WP_Client( 'sandbox', 'pk', 'sk', new Tinker_WP_Logger(), $sdk );
	}

	private function payload(): array {
		return array(
			'amount'             => '100.00',
			'currency'           => 'kes',
			'gateway'            => 'mpesa',
			'merchant_reference' => 'TNK-1',
			'return_url'         => 'https://example.com/return',
			'customer_phone'     => '+254712345678',
		);
	}

	public function test_normalize_gateway(): void {
		$client = $this->client();

		$this->assertSame( 'mpesa', $client->normalize_gateway( 'MPESA' ) );
		$this->assertSame( 'paystack', $client->normalize_gateway( 'unknown' ) );
	}

	public function test_initiate_payment_maps_sdk_response(): void {
		$transactions = $this->createMock( TransactionManager::class );
		$transactions->expects( $this->once() )
			->method( 'initiate' )
			->with(
				$this->callback(
					static fn( InitiatePaymentRequest $r ) => 100.0 === $r->amount && 'KES' === $r->currency && 'mpesa' === $r->gateway && 'TNK-1' === $r->merchantReference
				)
			)
			->willReturn(
				new Transaction(
					array(
						'paymentReference' => 'TXN-9',
						'status'           => 'pending',
						'authorizationUrl' => 'https://pay.example/auth',
					)
				)
			);
		$sdk = $this->createMock( TinkerPayments::class );
		$sdk->method( 'transactions' )->willReturn( $transactions );

		$this->assertSame(
			array(
				'payment_reference' => 'TXN-9',
				'status'            => 'pending',
				'authorization_url' => 'https://pay.example/auth',
			),
			$this->client( $sdk )->initiate_payment( $this->payload() )
		);
	}

	public function test_initiate_payment_returns_wp_error_on_sdk_failure(): void {
		$transactions = $this->createMock( TransactionManager::class );
		$transactions->method( 'initiate' )->willThrowException( new RuntimeException( 'boom' ) );
		$sdk = $this->createMock( TinkerPayments::class );
		$sdk->method( 'transactions' )->willReturn( $transactions );

		$result = $this->client( $sdk )->initiate_payment( $this->payload() );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'tinker_initiate_failed', $result->get_error_code() );
	}

	public function test_initiate_payment_without_reference_is_error(): void {
		$transactions = $this->createMock( TransactionManager::class );
		$transactions->method( 'initiate' )->willReturn( new Transaction( array( 'status' => 'pending' ) ) );
		$sdk = $this->createMock( TinkerPayments::class );
		$sdk->method( 'transactions' )->willReturn( $transactions );

		$result = $this->client( $sdk )->initiate_payment( $this->payload() );

		$this->assertSame( 'tinker_invalid_initiate_response', $result->get_error_code() );
	}

	public function test_missing_keys_return_wp_error(): void {
		$client = new Tinker_WP_Client( 'sandbox', '', '', new Tinker_WP_Logger() );

		$result = $client->initiate_payment( $this->payload() );

		$this->assertSame( 'tinker_missing_keys', $result->get_error_code() );
	}
}
