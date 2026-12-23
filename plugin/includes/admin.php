<?php
/**
 * WooCommerce › Envío por Zonas. El panel lo dibuja assets/admin.js con la configuración guardada.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_submenu_page( 'woocommerce', 'Envío por Zonas', 'Envío por Zonas', 'manage_woocommerce', 'envio-por-zonas', 'epz_render_page' );
}, 99 );

add_filter( 'plugin_action_links_' . plugin_basename( EPZ_FILE ), function ( $links ) {
	return array_merge( [ '<a href="' . esc_url( admin_url( 'admin.php?page=envio-por-zonas' ) ) . '">Ajustes</a>' ], $links );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'woocommerce_page_envio-por-zonas' !== $hook ) return;
	wp_enqueue_style( 'epz-admin', plugins_url( 'assets/admin.css', EPZ_FILE ), [], epz_version() );
	wp_enqueue_script( 'epz-admin', plugins_url( 'assets/admin.js', EPZ_FILE ), [], epz_version(), true );
	wp_add_inline_script( 'epz-admin', 'window.epzAdmin = ' . wp_json_encode( [
		'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		'nonce'       => wp_create_nonce( 'epz_admin' ),
		'settings'    => epz_settings(),
		'departments' => epz_places( 'departments' ),
		'currency'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
		'weightUnit'  => get_option( 'woocommerce_weight_unit' ),
	] ) . ';', 'before' );
} );

/** Lo que falta en el sitio para que las tarifas aparezcan en el checkout. */
function epz_setup_warnings() {
	$warnings = [];
	if ( ! epz_places( 'departments' ) ) {
		$warnings[] = 'Falta la lista de distritos. Instala y activa el plugin «Ubigeo de Perú para WooCommerce y WordPress».';
	} elseif ( 'on' !== get_option( 'ubigeo_checkout_checkbox' ) ) {
		$warnings[] = 'El checkout no pide el distrito. Actívalo en los ajustes de Ubigeo de Perú.';
	}
	if ( has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ) {
		$warnings[] = 'La página de checkout usa el bloque de WooCommerce, que no tiene campo de distrito. Usa el checkout clásico: [woocommerce_checkout].';
	}
	$has_method = false;
	foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
		foreach ( $zone['shipping_methods'] as $method ) $has_method = $has_method || ( 'epz_district' === $method->id && 'yes' === $method->enabled );
	}
	if ( ! $has_method ) {
		$warnings[] = 'Agrega el método «Envío por distrito» a la zona de Perú en WooCommerce › Ajustes › Envío. Para ofrecer express, agrégalo dos veces y elige la tarifa de cada uno.';
	}
	return $warnings;
}

function epz_render_page() {
	echo '<div class="wrap"><h1>Envío por Zonas</h1><hr class="wp-header-end">';
	foreach ( epz_setup_warnings() as $warning ) echo '<div class="notice notice-warning"><p>' . esc_html( $warning ) . '</p></div>';
	echo '<div id="epz-admin" class="zone-settings"></div></div>';
}

function epz_check_request() {
	check_ajax_referer( 'epz_admin', 'nonce' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) wp_send_json_error( 'No tienes permiso para cambiar los envíos.', 403 );
}

add_action( 'wp_ajax_epz_places', function () {
	epz_check_request();
	wp_send_json_success( epz_places( sanitize_key( $_POST['level'] ?? '' ), absint( $_POST['parent'] ?? 0 ) ) );
} );

function epz_posted_settings() {
	epz_check_request();
	$raw = json_decode( wp_unslash( $_POST['settings'] ?? '' ), true );
	if ( ! is_array( $raw ) || ! isset( $raw['zones'], $raw['fallback'] ) ) wp_send_json_error( 'Los datos no llegaron completos. No se guardó nada.' );
	return $raw;
}

add_action( 'wp_ajax_epz_save', function () {
	wp_send_json_success( epz_save_settings( epz_posted_settings() ) );
} );

// Un archivo importado se limpia y se completa antes de mostrarlo; no se guarda hasta «Guardar cambios»
add_action( 'wp_ajax_epz_check', function () {
	wp_send_json_success( epz_sanitize_settings( epz_posted_settings() ) );
} );
