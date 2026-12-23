<?php
/**
 * Envío gratis de WooCommerce, solo en las zonas que lo tienen marcado. Cuando aplica, reemplaza al estándar:
 * se quita de la lista o, si el panel lo pide, queda a la vista sin poder elegirse (meta _epz_replaced).
 * El express y el recojo siguen disponibles.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_shipping_free_shipping_is_available', function ( $available, $package ) {
	if ( ! $available || 'PE' !== ( $package['destination']['country'] ?? '' ) ) return $available;
	if ( epz_needs_quote( $package ) ) return false;
	$zone = epz_zone_for_district( epz_package_district( $package ) );
	return ! $zone || $zone['free_shipping']; // Sin distrito todavía no se sabe la zona: se ofrece
}, 10, 2 );

add_filter( 'woocommerce_package_rates', function ( $rates ) {
	$free = null;
	foreach ( $rates as $id => $rate ) {
		if ( 'free_shipping' === $rate->get_method_id() ) { $free = $id; break; }
	}
	if ( null === $free ) return $rates;

	foreach ( $rates as $id => $rate ) {
		$meta = $rate->get_meta_data();
		if ( 'standard' !== ( $meta['_epz_type'] ?? '' ) ) continue;
		// El gratis es el estándar sin costo: llega en los mismos días y con la misma nota
		foreach ( [ '_epz_min_days', '_epz_max_days', '_epz_note' ] as $key ) {
			if ( isset( $meta[ $key ] ) ) $rates[ $free ]->add_meta_data( $key, $meta[ $key ] );
		}
		if ( epz_settings()['free']['show_standard'] ) $rate->add_meta_data( '_epz_replaced', '1' );
		else unset( $rates[ $id ] );
	}
	return [ $free => $rates[ $free ] ] + $rates;
}, 20 );

function epz_is_replaced( $rate ) {
	return $rate instanceof WC_Shipping_Rate && ! empty( $rate->get_meta_data()['_epz_replaced'] );
}

// El navegador solo la muestra deshabilitada. Si aun así llega elegida, aquí se cambia por el gratis
add_action( 'woocommerce_after_calculate_totals', function ( $cart ) {
	if ( ! WC()->session ) return;
	$chosen  = (array) WC()->session->get( 'chosen_shipping_methods', [] );
	$changed = false;
	foreach ( WC()->shipping()->get_packages() as $key => $package ) {
		$rates = $package['rates'] ?? [];
		if ( ! epz_is_replaced( $rates[ $chosen[ $key ] ?? '' ] ?? null ) ) continue;
		foreach ( $rates as $id => $rate ) {
			if ( 'free_shipping' !== $rate->get_method_id() ) continue;
			$chosen[ $key ] = $id;
			$changed        = true;
			break;
		}
	}
	if ( ! $changed ) return;
	WC()->session->set( 'chosen_shipping_methods', $chosen );
	$cart->calculate_totals(); // Ya no queda ninguna reemplazada elegida: no se repite
}, 20 );
