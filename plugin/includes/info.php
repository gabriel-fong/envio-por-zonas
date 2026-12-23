<?php
/**
 * Datos comunes del envío: los mismos para el checkout de WooCommerce, el shortcode, Bricks o cualquier builder.
 *
 * epz_rate_info()        textos de una tarifa: [ eta, surcharge, note ]
 * epz_current_shipping() lo mismo para el envío elegido en el carrito o el del pedido que se está viendo, más notice
 * epz_notice()           aviso cuando no hay envío a domicilio: falta el distrito, no llega o se cotiza a mano
 */

defined( 'ABSPATH' ) || exit;

/** @param callable $meta Devuelve el valor de una clave de la tarifa o de la línea de envío del pedido. */
function epz_rate_info( callable $meta, ?DateTimeInterface $since = null ) {
	return apply_filters( 'epz_rate_info', [
		'eta'       => epz_eta_text( $meta( '_epz_min_days' ), $meta( '_epz_max_days' ), $since ),
		'surcharge' => (string) $meta( '_epz_surcharge' ),
		'note'      => (string) $meta( '_epz_note' ),
	] );
}

function epz_cart_rate_info( WC_Shipping_Rate $rate ) {
	$data = $rate->get_meta_data();
	// Reemplazada por el envío gratis: en lugar de su recargo y su nota, dice por qué no se puede elegir
	if ( epz_is_replaced( $rate ) ) $data = [ '_epz_surcharge' => '', '_epz_note' => epz_settings()['texts']['replaced_note'] ] + $data;
	return epz_rate_info( function ( $key ) use ( $data ) { return $data[ $key ] ?? ''; } );
}

/** Pedido de Gracias, de Pagar pedido o de Mi cuenta, solo si quien mira puede verlo. */
function epz_viewed_order() {
	$received = absint( get_query_var( 'order-received' ) ) ?: absint( get_query_var( 'order-pay' ) );
	$order    = wc_get_order( $received ?: absint( get_query_var( 'view-order' ) ) );
	if ( ! $order instanceof WC_Order ) return null;
	// phpcs:ignore WordPress.Security.NonceVerification
	$key = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : '';
	// Como WooCommerce: con la clave basta, salvo que el pedido sea de otra cuenta
	$own = ! $order->get_customer_id() || get_current_user_id() === $order->get_customer_id();
	if ( $received && $key && $own && $order->key_is_valid( $key ) ) return $order;
	// Sin sesión, WooCommerce da por dueño a cualquier visitante en los pedidos sin cuenta
	return is_user_logged_in() && current_user_can( 'view_order', $order->get_id() ) ? $order : null;
}

/** ¿La página es de un pedido? Entonces nunca se muestran datos del carrito. */
function epz_is_order_page() {
	return get_query_var( 'order-received' ) || get_query_var( 'order-pay' ) || get_query_var( 'view-order' );
}

function epz_current_shipping() {
	$info = [ 'eta' => '', 'surcharge' => '', 'note' => '', 'notice' => '' ];

	if ( epz_is_order_page() ) {
		$order = epz_viewed_order();
		$item  = $order ? current( $order->get_shipping_methods() ) : null;
		return $item ? array_merge( $info, epz_rate_info( [ $item, 'get_meta' ], $order->get_date_created() ) ) : $info;
	}

	if ( ! WC()->cart || ! WC()->session ) return $info;
	// Si la página muestra el dato antes de dibujar el carrito o el checkout, WooCommerce aún no calculó el envío
	if ( ! WC()->shipping()->get_packages() && WC()->cart->needs_shipping() ) WC()->cart->calculate_shipping();
	$chosen = (array) WC()->session->get( 'chosen_shipping_methods' );
	foreach ( WC()->shipping()->get_packages() as $key => $package ) {
		$rate = $package['rates'][ $chosen[ $key ] ?? '' ] ?? null;
		if ( ! $rate ) continue;
		$info = array_merge( $info, epz_cart_rate_info( $rate ) );
		break;
	}
	$info['notice'] = epz_notice();
	return $info;
}

/** Aviso en HTML (puede llevar un enlace), o '' si no hay nada que avisar. */
function epz_notice() {
	$notice = epz_notice_parts();
	$html   = esc_html( $notice['text'] );
	if ( $notice['url'] ) $html .= ' <a href="' . esc_url( $notice['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $notice['link'] ) . '</a>';
	return $html;
}

/** Aviso en partes: [ text, link, url ]. Vacías si hay envío a domicilio o el sitio no usa este método en la zona. */
function epz_notice_parts() {
	$none = [ 'text' => '', 'link' => '', 'url' => '' ];
	if ( ! WC()->cart || ! WC()->cart->needs_shipping() ) return $none;
	$settings = epz_settings();
	foreach ( WC()->cart->get_shipping_packages() as $key => $package ) {
		if ( 'PE' !== ( $package['destination']['country'] ?? '' ) ) continue;
		$methods = wp_list_pluck( wc_get_shipping_zone( $package )->get_shipping_methods( true ), 'id' );
		if ( ! in_array( 'epz_district', $methods, true ) ) continue;

		if ( epz_needs_quote( $package ) ) {
			$weight = $settings['weight'];
			$notice = [ 'text' => strtr( $weight['quote_note'], [ '{limite}' => epz_weight_text( $weight['quote_limit'] ) ] ) ] + $none;
			return $weight['quote_url'] && $weight['quote_link'] ? array_merge( $notice, [ 'link' => $weight['quote_link'], 'url' => $weight['quote_url'] ] ) : $notice;
		}
		if ( ! epz_package_district( $package ) ) return array_merge( $none, [ 'text' => $settings['texts']['notice_district'] ] );

		foreach ( WC()->shipping()->get_packages()[ $key ]['rates'] ?? [] as $rate ) {
			if ( ! in_array( $rate->get_method_id(), [ 'local_pickup', 'pickup_location' ], true ) ) continue 2;
		}
		return array_merge( $none, [ 'text' => $settings['texts']['notice_unavailable'] ] );
	}
	return $none;
}

// ── Shortcode: [epz_shipping field="eta|surcharge|note|notice"] ──
// Se actualiza solo cuando el cliente cambia el distrito o el envío, en cualquier lugar de la página de checkout

function epz_field_html( $field, $info ) {
	$value = 'notice' === $field ? $info['notice'] : esc_html( $info[ $field ] );
	return '<span data-shipping-field="' . esc_attr( $field ) . '">' . $value . '</span>';
}

add_shortcode( 'epz_shipping', function ( $atts ) {
	$field = shortcode_atts( [ 'field' => 'eta' ], $atts )['field'];
	$info  = epz_current_shipping();
	return isset( $info[ $field ] ) ? epz_field_html( $field, $info ) : '';
} );

add_filter( 'woocommerce_update_order_review_fragments', function ( $fragments ) {
	$info = epz_current_shipping();
	foreach ( array_keys( $info ) as $field ) $fragments[ '[data-shipping-field="' . $field . '"]' ] = epz_field_html( $field, $info );
	return $fragments;
} );
