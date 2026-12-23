<?php
/**
 * Conexión con Etch: datos dinámicos. El checkout no la necesita: el de Etch (1.9 o superior) es el de WooCommerce.
 *
 * {shipping.eta}, {shipping.surcharge}, {shipping.note} y {shipping.notice}: el envío elegido, o el del pedido que se ve.
 * {shipping.notice_link} y {shipping.notice_url}: el enlace del aviso, aparte porque Etch escapa el HTML.
 * {rate.eta}, {rate.surcharge} y {rate.note}: cada opción, dentro del bucle woo.cart.shipping_rates del carrito.
 * Etch no los vuelve a dibujar al cambiar el checkout: ahí, usar el shortcode [epz_shipping].
 *
 * Sin Etch, este filtro nunca se ejecuta.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'etch/dynamic_data/global_context', function ( $context ) {
	// Etch calcula estos valores solo si la página los usa
	$deferred = 'Etch\Blocks\Global\DynamicContent\DeferredValue';
	if ( ! is_array( $context ) || ! class_exists( $deferred ) ) return $context;

	$context['shipping'] = new $deferred( function () {
		$info = epz_current_shipping();
		if ( ! $info['notice'] ) return $info + [ 'notice_link' => '', 'notice_url' => '' ];
		$notice = epz_notice_parts();
		return array_merge( $info, [ 'notice' => $notice['text'], 'notice_link' => $notice['link'], 'notice_url' => $notice['url'] ] );
	} );

	$cart = $context['woo']['cart'] ?? null;
	if ( $cart ) {
		$context['woo']['cart'] = new $deferred( function () use ( $cart, $deferred ) {
			$data = $deferred::unwrap( $cart );
			if ( ! isset( $data['shipping_rates'] ) ) return $data;
			$packages               = $data['shipping_rates'];
			$data['shipping_rates'] = new $deferred( function () use ( $packages, $deferred ) {
				return epz_etch_packages( $deferred::unwrap( $packages ) );
			} );
			return $data;
		} );
	}
	return $context;
}, 20 );

/** Agrega fecha, recargo y nota a cada opción de envío. */
function epz_etch_packages( $packages ) {
	if ( ! is_array( $packages ) ) return $packages;
	$calculated = WC()->shipping()->get_packages();
	foreach ( $packages as $key => $package ) {
		foreach ( $package['rates'] ?? [] as $index => $shown ) {
			$rate = $calculated[ $package['package_id'] ?? '' ]['rates'][ $shown['id'] ?? '' ] ?? null;
			if ( $rate instanceof WC_Shipping_Rate ) $packages[ $key ]['rates'][ $index ] += epz_cart_rate_info( $rate );
		}
	}
	return $packages;
}
