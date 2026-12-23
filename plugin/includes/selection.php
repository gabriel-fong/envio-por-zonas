<?php
/**
 * Opción elegida cuando cambia la lista de envíos (otro distrito, llega al envío gratis…).
 * WooCommerce vuelve a la primera opción, salvo con el recojo, que siempre conserva. Aquí se corrige en dos casos.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_shipping_chosen_method', function ( $default, $rates, $chosen ) {
	$delivery = array_filter( $rates, function ( $rate ) { return ! in_array( $rate->get_method_id(), [ 'local_pickup', 'pickup_location' ], true ); } );
	$had_delivery = WC()->session->get( 'epz_had_delivery' );
	WC()->session->set( 'epz_had_delivery', (bool) $delivery );

	if ( ! isset( $rates[ $chosen ] ) ) return $default;

	// El express que sigue disponible se queda: normalmente lo eligió el cliente, porque va después del estándar
	if ( 'express' === ( $rates[ $chosen ]->get_meta_data()['_epz_type'] ?? '' ) ) return $chosen;

	// Sin distrito, el recojo era lo único y quedó elegido solo: al aparecer el delivery, se propone el delivery
	if ( false === $had_delivery && $delivery && ! isset( $delivery[ $chosen ] ) ) return array_key_first( $delivery );

	return $default;
}, 10, 3 );
