<?php
/**
 * Tinker settings page.
 *
 * @package TinkerPaymentsWordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings API integration.
 */
class Tinker_Settings {

	const OPTION = 'tinker_payments_settings';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	/**
	 * Get a setting value.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function get( $key ) {
		$defaults = array(
			'environment'    => 'sandbox',
			'public_key'     => '',
			'secret_key'     => '',
			'gateway'        => 'paystack',
			'webhook_secret' => '',
			'currency'       => 'KES',
			'return_page'    => '',
		);
		$options  = get_option( self::OPTION, array() );
		$options  = is_array( $options ) ? $options : array();
		$options  = array_merge( $defaults, $options );

		return (string) $options[ $key ];
	}

	/**
	 * Build a client from saved settings.
	 *
	 * @return Tinker_WP_Client
	 */
	public static function client() {
		return new Tinker_WP_Client(
			self::get( 'environment' ),
			self::get( 'public_key' ),
			self::get( 'secret_key' ),
			new Tinker_WP_Logger()
		);
	}

	/**
	 * Add the settings page.
	 */
	public function add_page() {
		add_options_page(
			__( 'Tinker Payments', 'tinker-payments-wordpress' ),
			__( 'Tinker Payments', 'tinker-payments-wordpress' ),
			'manage_options',
			'tinker-payments',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the setting.
	 */
	public function register() {
		register_setting(
			'tinker_payments',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();

		$out['environment'] = ( isset( $input['environment'] ) && 'live' === $input['environment'] ) ? 'live' : 'sandbox';
		$out['gateway']     = ( isset( $input['gateway'] ) && in_array( $input['gateway'], Tinker_WP_Client::GATEWAYS, true ) ) ? $input['gateway'] : 'paystack';
		$out['currency']    = isset( $input['currency'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $input['currency'] ), 0, 3 ) ) : 'KES';
		$out['return_page'] = isset( $input['return_page'] ) ? (string) absint( $input['return_page'] ) : '';

		foreach ( array( 'public_key', 'secret_key', 'webhook_secret' ) as $key ) {
			$value       = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
			$out[ $key ] = '' === $value ? self::get( $key ) : $value;
		}

		return $out;
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$name = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'tinker_payments' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="tinker-environment"><?php esc_html_e( 'Environment', 'tinker-payments-wordpress' ); ?></label></th>
						<td>
							<select id="tinker-environment" name="<?php echo esc_attr( $name ); ?>[environment]">
								<option value="sandbox" <?php selected( self::get( 'environment' ), 'sandbox' ); ?>><?php esc_html_e( 'Sandbox', 'tinker-payments-wordpress' ); ?></option>
								<option value="live" <?php selected( self::get( 'environment' ), 'live' ); ?>><?php esc_html_e( 'Live', 'tinker-payments-wordpress' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tinker-public-key"><?php esc_html_e( 'Public key', 'tinker-payments-wordpress' ); ?></label></th>
						<td><input type="text" class="regular-text" id="tinker-public-key" name="<?php echo esc_attr( $name ); ?>[public_key]" value="<?php echo esc_attr( self::get( 'public_key' ) ); ?>" autocomplete="off" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="tinker-secret-key"><?php esc_html_e( 'Secret key', 'tinker-payments-wordpress' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="tinker-secret-key" name="<?php echo esc_attr( $name ); ?>[secret_key]" value="" autocomplete="new-password" placeholder="<?php echo '' === self::get( 'secret_key' ) ? '' : '********'; ?>" />
							<p class="description"><?php esc_html_e( 'Leave blank to keep the saved value.', 'tinker-payments-wordpress' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tinker-gateway"><?php esc_html_e( 'Preferred gateway', 'tinker-payments-wordpress' ); ?></label></th>
						<td>
							<select id="tinker-gateway" name="<?php echo esc_attr( $name ); ?>[gateway]">
								<?php foreach ( Tinker_WP_Client::GATEWAYS as $gateway ) : ?>
									<option value="<?php echo esc_attr( $gateway ); ?>" <?php selected( self::get( 'gateway' ), $gateway ); ?>><?php echo esc_html( $gateway ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tinker-webhook-secret"><?php esc_html_e( 'Webhook signing secret', 'tinker-payments-wordpress' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="tinker-webhook-secret" name="<?php echo esc_attr( $name ); ?>[webhook_secret]" value="" autocomplete="new-password" placeholder="<?php echo '' === self::get( 'webhook_secret' ) ? '' : '********'; ?>" />
							<p class="description">
								<?php
								/* translators: %s: webhook URL. */
								printf( esc_html__( 'Webhook URL: %s', 'tinker-payments-wordpress' ), '<code>' . esc_html( rest_url( 'tinker-wp/v1/webhook' ) ) . '</code>' );
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tinker-currency"><?php esc_html_e( 'Currency', 'tinker-payments-wordpress' ); ?></label></th>
						<td><input type="text" class="small-text" id="tinker-currency" maxlength="3" name="<?php echo esc_attr( $name ); ?>[currency]" value="<?php echo esc_attr( self::get( 'currency' ) ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="tinker-return-page"><?php esc_html_e( 'Return page', 'tinker-payments-wordpress' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => esc_attr( $name ) . '[return_page]',
									'id'                => 'tinker-return-page',
									'selected'          => absint( self::get( 'return_page' ) ),
									'show_option_none'  => esc_html__( 'Home page', 'tinker-payments-wordpress' ),
									'option_none_value' => '',
								)
							);
							?>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
