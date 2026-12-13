<?php
/**
 * Tinker payment post type.
 *
 * @package TinkerPaymentsWordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Private post type storing payment records.
 */
class Tinker_Payment_Post_Type {

	const POST_TYPE = 'tinker_payment';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
	}

	/**
	 * Register post type and meta.
	 */
	public function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Tinker Payments', 'tinker-payments-wordpress' ),
					'singular_name' => __( 'Tinker Payment', 'tinker-payments-wordpress' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_rest'    => false,
				'menu_icon'       => 'dashicons-money-alt',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap'    => true,
			)
		);

		foreach ( array( '_tinker_status', '_tinker_amount', '_tinker_currency', '_tinker_payment_id', '_tinker_payment_reference' ) as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => 'sanitize_text_field',
				)
			);
		}
	}

	/**
	 * Admin list columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function columns( $columns ) {
		return array(
			'cb'         => $columns['cb'] ?? '',
			'title'      => __( 'Reference', 'tinker-payments-wordpress' ),
			'status'     => __( 'Status', 'tinker-payments-wordpress' ),
			'amount'     => __( 'Amount', 'tinker-payments-wordpress' ),
			'payment_id' => __( 'Payment ID', 'tinker-payments-wordpress' ),
			'date'       => $columns['date'] ?? __( 'Date', 'tinker-payments-wordpress' ),
		);
	}

	/**
	 * Render a custom column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public function render_column( $column, $post_id ) {
		if ( 'status' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, '_tinker_status', true ) );
		} elseif ( 'amount' === $column ) {
			echo esc_html( get_post_meta( $post_id, '_tinker_amount', true ) . ' ' . get_post_meta( $post_id, '_tinker_currency', true ) );
		} elseif ( 'payment_id' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, '_tinker_payment_id', true ) );
		}
	}
}
