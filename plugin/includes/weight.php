<?php
/**
 * Peso del paquete. Los límites van en la unidad de peso de WooCommerce.
 */

defined( 'ABSPATH' ) || exit;

/** El mayor entre el peso real y el volumétrico (cm³ ÷ divisor = kg). Un producto sin alguna medida no suma volumen. */
function epz_package_weight( $package ) {
	$divisor = (float) epz_settings()['weight']['divisor'];
	$real    = 0.0;
	$volume  = 0.0;
	foreach ( $package['contents'] ?? [] as $item ) {
		$product = $item['data'];
		$real   += (float) $product->get_weight() * $item['quantity'];
		$sides   = array_map( function ( $side ) { return (float) wc_get_dimension( (float) $side, 'cm' ); }, [ $product->get_length(), $product->get_width(), $product->get_height() ] );
		$volume += array_product( $sides ) * $item['quantity'];
	}
	if ( $divisor <= 0 ) return $real;
	return max( $real, (float) wc_get_weight( $volume / $divisor, get_option( 'woocommerce_weight_unit' ), 'kg' ) );
}

/** Porcentaje de recargo que toca a este paquete; 0 si no pasa el límite o la regla está vacía. */
function epz_weight_surcharge( $package ) {
	$weight = epz_settings()['weight'];
	$limit  = (float) $weight['limit'];
	return $limit > 0 && epz_package_weight( $package ) > $limit ? (float) $weight['surcharge'] : 0.0;
}

/** ¿Pesa tanto que el envío se cotiza a mano? Entonces no hay tarifa por distrito ni envío gratis. */
function epz_needs_quote( $package ) {
	$limit = (float) epz_settings()['weight']['quote_limit'];
	return $limit > 0 && epz_package_weight( $package ) > $limit;
}

function epz_number_text( $number ) {
	return str_replace( '.', wc_get_price_decimal_separator(), (string) round( (float) $number, 2 ) );
}

function epz_weight_text( $number ) {
	return epz_number_text( $number ) . ' ' . get_option( 'woocommerce_weight_unit' );
}
