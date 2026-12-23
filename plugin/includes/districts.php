<?php
/**
 * Distritos: los aporta el plugin Ubigeo de Perú (sus tablas y sus campos del checkout clásico).
 */

defined( 'ABSPATH' ) || exit;

function epz_places( $level, $parent = 0 ) {
	global $wpdb;
	$queries = [
		'departments' => "SELECT idDepa AS id, departamento AS name FROM {$wpdb->prefix}ubigeo_departamento ORDER BY departamento",
		'provinces'   => $wpdb->prepare( "SELECT idProv AS id, provincia AS name FROM {$wpdb->prefix}ubigeo_provincia WHERE idDepa = %d ORDER BY provincia", $parent ),
		'districts'   => $wpdb->prepare( "SELECT idDist AS id, distrito AS name FROM {$wpdb->prefix}ubigeo_distrito WHERE idProv = %d ORDER BY distrito", $parent ),
	];
	return isset( $queries[ $level ] ) ? $wpdb->get_results( $queries[ $level ], ARRAY_A ) : [];
}

function epz_district_exists( $district_id ) {
	global $wpdb;
	if ( ! $district_id ) return false;
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT idDist FROM {$wpdb->prefix}ubigeo_distrito WHERE idDist = %d", $district_id ) );
}

/** Distrito escrito en el checkout (null si la petición no trae el campo). Respeta «Enviar a otra dirección». */
function epz_posted_district() {
	// Solo se lee para calcular; el nonce del checkout lo valida WooCommerce.
	// phpcs:disable WordPress.Security.NonceVerification
	$data = $_POST;
	if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) parse_str( wp_unslash( $_POST['post_data'] ), $data );
	// phpcs:enable
	$key = ! empty( $data['ship_to_different_address'] ) && isset( $data['shipping_distrito'] ) ? 'shipping_distrito' : 'billing_distrito';
	return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? absint( $data[ $key ] ) : null;
}

/** Distrito del cliente: el del checkout, el de la sesión o el de su cuenta. 0 si no se sabe. */
function epz_customer_district() {
	$district = epz_posted_district();
	if ( null === $district && WC()->session ) $district = WC()->session->get( 'epz_district' );
	if ( null === $district && is_user_logged_in() ) $district = get_user_meta( get_current_user_id(), 'billing_distrito', true );
	return absint( apply_filters( 'epz_customer_district', absint( $district ) ) );
}

add_action( 'woocommerce_checkout_update_order_review', function () {
	$district = epz_posted_district();
	// Vacío no se recuerda: si el cliente inicia sesión después, vale el distrito de su cuenta
	if ( null !== $district && WC()->session ) WC()->session->set( 'epz_district', $district ?: null );
}, 5 );

// El distrito forma parte del paquete: al cambiarlo, WooCommerce recalcula en vez de usar la tarifa guardada
add_filter( 'woocommerce_cart_shipping_packages', function ( $packages ) {
	$district = epz_customer_district();
	foreach ( $packages as $key => $package ) $packages[ $key ]['epz_district'] = $district;
	return $packages;
} );

function epz_package_district( $package ) {
	return absint( $package['epz_district'] ?? epz_customer_district() );
}
