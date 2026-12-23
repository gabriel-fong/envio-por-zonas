<?php
/**
 * Lo que ve el cliente en las plantillas de WooCommerce: debajo de cada opción, en Gracias, Mi cuenta y los correos.
 *
 * Clases para el diseño de cada proyecto: shipping-rate, shipping-rate__name, __eta, __surcharge, __note, __old-price y
 * shipping-notice. La opción reemplazada por el envío gratis lleva además shipping-rate--replaced.
 *
 * Un proyecto que pinta estos textos a su manera los apaga con add_filter( 'epz_show_details', '__return_false' ).
 */

defined( 'ABSPATH' ) || exit;

function epz_show_details() {
	return (bool) apply_filters( 'epz_show_details', true );
}

/** Fecha, recargo y nota de una tarifa, cada uno en su línea; '' si no tiene ninguno. */
function epz_rate_details_html( WC_Shipping_Rate $rate ) {
	$html = '';
	if ( ! epz_show_details() ) return $html;
	foreach ( array_filter( epz_cart_rate_info( $rate ), 'strlen' ) as $name => $text ) {
		$html .= '<span class="shipping-rate__' . esc_attr( $name ) . '">' . esc_html( $text ) . '</span>';
	}
	return $html;
}

add_action( 'woocommerce_after_shipping_rate', 'epz_print_rate_details' );

function epz_rate_class( $rate ) {
	return 'shipping-rate' . ( epz_is_replaced( $rate ) ? ' shipping-rate--replaced' : '' );
}

function epz_print_rate_details( $rate ) {
	$html = epz_rate_details_html( $rate );
	if ( $html ) echo '<small class="' . esc_attr( epz_rate_class( $rate ) ) . '">' . $html . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

// Precio de la opción reemplazada, tachado
add_filter( 'woocommerce_cart_shipping_method_full_label', function ( $label, $rate ) {
	if ( ! epz_is_replaced( $rate ) || ! epz_show_details() ) return $label;
	return preg_replace( '/<span class="woocommerce-Price-amount.*<\/span>/s', '<del class="shipping-rate__old-price">$0</del>', $label );
}, 10, 2 );

// La opción reemplazada no se puede elegir. WooCommerce y los builders redibujan la lista: se repite en cada cambio
add_action( 'wp_footer', function () {
	if ( ( ! is_cart() && ! is_checkout() ) || ! epz_show_details() || ! epz_settings()['free']['show_standard'] ) return;
	wp_print_inline_script_tag( "(function () {
	function lock() {
		document.querySelectorAll('.shipping-rate--replaced').forEach(function (details) {
			var option = details.closest('li, label');
			var input = option && option.querySelector('input.shipping_method');
			if (input) input.disabled = true;
		});
	}
	lock();
	if (window.jQuery) jQuery(document.body).on('updated_checkout updated_shipping_method updated_wc_div', lock);
})();" );
}, 99 );

// Lo mínimo para que cada dato vaya en su línea. Con :where(), cualquier clase del proyecto manda sobre esto
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_cart() && ! is_checkout() ) return;
	wp_register_style( 'epz-shipping-rate', false, [], epz_version() );
	wp_enqueue_style( 'epz-shipping-rate' );
	wp_add_inline_style( 'epz-shipping-rate', ':where(.shipping-rate){display:flex;flex-direction:column;gap:2px}' );
} );

add_filter( 'woocommerce_get_order_item_totals', function ( $rows, $order ) {
	if ( empty( $rows['shipping'] ) || ! epz_show_details() ) return $rows;
	foreach ( $order->get_shipping_methods() as $item ) {
		// El salto de línea separa los textos donde se quita el HTML (Etch, correos en texto)
		$lines = array_filter( epz_rate_info( [ $item, 'get_meta' ], $order->get_date_created() ), 'strlen' );
		if ( $lines ) $rows['shipping']['value'] .= "<br>\n<small>" . implode( "<br>\n", array_map( 'esc_html', $lines ) ) . '</small>';
	}
	return $rows;
}, 10, 2 );

// ── Aviso cuando no hay envío a domicilio ──

function epz_no_shipping_html( $html ) {
	return ( epz_show_details() ? epz_notice() : '' ) ?: $html;
}
add_filter( 'woocommerce_no_shipping_available_html', 'epz_no_shipping_html' );
add_filter( 'woocommerce_cart_no_shipping_available_html', 'epz_no_shipping_html' );

// Si queda otra opción (recojo), WooCommerce no muestra el mensaje de arriba: el aviso va en su propia fila
add_action( 'woocommerce_review_order_after_shipping', function () {
	if ( ! epz_show_details() ) return;
	$notice = array_filter( array_column( WC()->shipping()->get_packages(), 'rates' ) ) ? epz_notice() : '';
	if ( $notice ) echo '<tr class="shipping-notice"><td colspan="2">' . wp_kses_post( $notice ) . '</td></tr>';
} );
