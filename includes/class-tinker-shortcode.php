<?php
/**
 * Tinker payment shortcode.
 *
 * @package TinkerPaymentsWordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the payment form and handles its submission.
 */
class Tinker_Shortcode {

	const ACTION = 'tinker_payment_submit';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_shortcode( 'tinker_payment', array( $this, 'render' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle_submit' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_submit' ) );
	}

	/**
	 * Sign the fixed payment fields so they cannot be altered client-side.
	 *
	 * @param string $amount      Amount.
	 * @param string $currency    Currency.
	 * @param string $description Description.
	 * @return string
	 */
	protected function sign( $amount, $currency, $description ) {
		return hash_hmac( 'sha256', $amount . '|' . $currency . '|' . $description, wp_salt( 'auth' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'amount'      => '',
				'currency'    => Tinker_Settings::get( 'currency' ),
				'description' => '',
			),
			$atts,
			'tinker_payment'
		);

		$amount = (float) $atts['amount'];
		if ( $amount <= 0 ) {
			return '';
		}

		$amount      = number_format( $amount, 2, '.', '' );
		$currency    = strtoupper( sanitize_text_field( $atts['currency'] ) );
		$description = sanitize_text_field( $atts['description'] );

		ob_start();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tinker_error'] ) ) {
			echo '<p class="tinker-payment-error">' . esc_html__( 'The payment could not be started. Please try again.', 'tinker-payments-wordpress' ) . '</p>';
		}
		?>
		<form class="tinker-payment-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<input type="hidden" name="amount" value="<?php echo esc_attr( $amount ); ?>" />
			<input type="hidden" name="currency" value="<?php echo esc_attr( $currency ); ?>" />
			<input type="hidden" name="description" value="<?php echo esc_attr( $description ); ?>" />
			<input type="hidden" name="sig" value="<?php echo esc_attr( $this->sign( $amount, $currency, $description ) ); ?>" />
			<?php wp_nonce_field( self::ACTION, 'tinker_nonce' ); ?>
			<p><strong><?php echo esc_html( $amount . ' ' . $currency ); ?></strong> <?php echo esc_html( $description ); ?></p>
			<p>
				<label for="tinker-email"><?php esc_html_e( 'Email', 'tinker-payments-wordpress' ); ?></label>
				<input type="email" id="tinker-email" name="email" />
			</p>
			<p>
				<label for="tinker-phone"><?php esc_html_e( 'Phone', 'tinker-payments-wordpress' ); ?></label>
				<input type="tel" id="tinker-phone" name="phone" />
			</p>
			<p><button type="submit"><?php esc_html_e( 'Pay now', 'tinker-payments-wordpress' ); ?></button></p>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Handle form submission.
	 */
	public function handle_submit() {
		if ( ! isset( $_POST['tinker_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tinker_nonce'] ) ), self::ACTION ) ) {
			wp_die( esc_html__( 'Security check failed.', 'tinker-payments-wordpress' ), '', array( 'response' => 403 ) );
		}

		$amount      = isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '';
		$currency    = isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( $_POST['currency'] ) ) : '';
		$description = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';
		$sig         = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';
		$email       = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone       = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';

		if ( ! hash_equals( $this->sign( $amount, $currency, $description ), $sig ) ) {
			wp_die( esc_html__( 'Invalid payment request.', 'tinker-payments-wordpress' ), '', array( 'response' => 400 ) );
		}

		$gateway = Tinker_Settings::get( 'gateway' );
		if ( ( 'mpesa' === $gateway && '' === $phone ) || ( 'mpesa' !== $gateway && ! is_email( $email ) ) ) {
			$this->back( 'tinker_error' );
		}

		$return_page = absint( Tinker_Settings::get( 'return_page' ) );
		$return_url  = $return_page > 0 ? (string) get_permalink( $return_page ) : home_url( '/' );
		$reference   = 'TNK-' . strtoupper( wp_generate_password( 12, false ) );

		$post_id = wp_insert_post(
			array(
				'post_type'   => Tinker_Payment_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $reference,
				'meta_input'  => array(
					'_tinker_status'   => 'pending',
					'_tinker_amount'   => $amount,
					'_tinker_currency' => $currency,
				),
			)
		);
		if ( ! $post_id ) {
			$this->back( 'tinker_error' );
		}

		$result = Tinker_Settings::client()->initiate_payment(
			array(
				'amount'             => $amount,
				'currency'           => $currency,
				'gateway'            => $gateway,
				'merchant_reference' => $reference,
				'return_url'         => $return_url,
				'customer_phone'     => $phone,
				'customer_email'     => $email,
				'transaction_desc'   => $description,
				'metadata'           => array( 'post_id' => $post_id ),
			)
		);

		if ( ! is_wp_error( $result ) && 'mpesa' !== $gateway && '' === $result['authorization_url'] ) {
			$result = new WP_Error( 'tinker_missing_authorization_url' );
		}

		if ( is_wp_error( $result ) ) {
			update_post_meta( $post_id, '_tinker_status', 'failed' );
			$this->back( 'tinker_error' );
		}

		update_post_meta( $post_id, '_tinker_payment_reference', $result['payment_reference'] );

		if ( '' !== $result['authorization_url'] ) {
			wp_redirect( $result['authorization_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Hosted checkout is on an external host.
			exit;
		}

		wp_safe_redirect( add_query_arg( 'tinker_ref', rawurlencode( $reference ), $return_url ) );
		exit;
	}

	/**
	 * Redirect back to the referring page with a query flag.
	 *
	 * @param string $flag Query arg.
	 */
	protected function back( $flag ) {
		$referer = wp_get_referer();
		wp_safe_redirect( add_query_arg( $flag, '1', $referer ? $referer : home_url( '/' ) ) );
		exit;
	}
}
