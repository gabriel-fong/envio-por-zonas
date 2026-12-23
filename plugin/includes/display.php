<?php
/**
 * Lo que ve el cliente en las plantillas de WooCommerce: debajo de cada opción, en Gracias, Mi cuenta y los correos.
 *
 * Clases para el diseño de cada proyecto: shipping-rate, shipping-rate__name, __eta, __surcharge, __note y shipping-notice.
 */

defined( 'ABSPATH' ) || exit;

/** Fecha, recargo y nota de una tarifa, cada uno en su línea; '' si no tiene ninguno. */
function epz_rate_details_html( WC_Shipping_Rate $rate ) {
	$html = '';
	foreach ( array_filter( epz_cart_rate_info( $rate ), 'strlen' ) as $name => $text ) {
		$html .= '<span class="shipping-rate__' . esc_attr( $name ) . '">' . esc_html( $text ) . '</span>';
	}
	return $html;
}

add_action( 'woocommerce_after_shipping_rate', 'epz_print_rate_details' );

function epz_print_rate_details( $rate ) {
	$html = epz_rate_details_html( $rate );
	if ( $html ) echo '<small class="shipping-rate">' . $html . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

// Lo mínimo para que cada dato vaya en su línea. Con :where(), cualquier clase del proyecto manda sobre esto
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_cart() && ! is_checkout() ) return;
	wp_register_style( 'epz-shipping-rate', false, [], epz_version() );
	wp_enqueue_style( 'epz-shipping-rate' );
	wp_add_inline_style( 'epz-shipping-rate', ':where(.shipping-rate){display:flex;flex-direction:column;gap:2px}' );
} );

add_filter( 'woocommerce_get_order_item_totals', function ( $rows, $order ) {
	if ( empty( $rows['shipping'] ) ) return $rows;
	foreach ( $order->get_shipping_methods() as $item ) {
		// El salto de línea separa los textos donde se quita el HTML (Etch, correos en texto)
		$lines = array_filter( epz_rate_info( [ $item, 'get_meta' ], $order->get_date_created() ), 'strlen' );
		if ( $lines ) $rows['shipping']['value'] .= "<br>\n<small>" . implode( "<br>\n", array_map( 'esc_html', $lines ) ) . '</small>';
	}
	return $rows;
}, 10, 2 );

// ── Aviso cuando no hay envío a domicilio ──

function epz_no_shipping_html( $html ) {
	return epz_notice() ?: $html;
}
add_filter( 'woocommerce_no_shipping_available_html', 'epz_no_shipping_html' );
add_filter( 'woocommerce_cart_no_shipping_available_html', 'epz_no_shipping_html' );

// Si queda otra opción (recojo), WooCommerce no muestra el mensaje de arriba: el aviso va en su propia fila
add_action( 'woocommerce_review_order_after_shipping', function () {
	$notice = array_filter( array_column( WC()->shipping()->get_packages(), 'rates' ) ) ? epz_notice() : '';
	if ( $notice ) echo '<tr class="shipping-notice"><td colspan="2">' . wp_kses_post( $notice ) . '</td></tr>';
} );
