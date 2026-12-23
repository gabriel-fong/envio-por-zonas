<?php
/**
 * Conexión con Bricks: el elemento «Shipping options» y las etiquetas dinámicas. Se carga solo con Bricks activo.
 *
 * Bricks vuelve a dibujar ese elemento y el resumen del pedido con cada cambio del checkout, así que lo de aquí se
 * actualiza solo dentro de ellos. En otro lugar de la página, usar el shortcode [epz_shipping].
 */

defined( 'ABSPATH' ) || exit;

// Bricks 2.4.5 o superior: los datos van dentro de la etiqueta de la opción, con su nombre. En versiones anteriores
// este filtro no existe y salen debajo de la opción, con el gancho de WooCommerce (display.php)
add_filter( 'bricks/woocommerce/shipping_options/primary_label', function ( $label, $rate ) {
	remove_action( 'woocommerce_after_shipping_rate', 'epz_print_rate_details' );
	$details = $rate instanceof WC_Shipping_Rate ? epz_rate_details_html( $rate ) : '';
	return $details ? '<span class="' . esc_attr( epz_rate_class( $rate ) ) . '"><span class="shipping-rate__name">' . $label . '</span>' . $details . '</span>' : $label;
}, 10, 2 );

add_filter( 'bricks/woocommerce/shipping_options/secondary_label', function ( $label, $rate ) {
	return '' !== $label && epz_is_replaced( $rate ) && epz_show_details() ? '<del class="shipping-rate__old-price">' . $label . '</del>' : $label;
}, 10, 2 );

// El aviso va dentro del elemento: Bricks lo reemplaza entero al refrescar, y afuera se repetiría
add_filter( 'bricks/frontend/render_element', function ( $html, $element ) {
	if ( 'woocommerce-shipping-options' !== ( $element->name ?? '' ) || ! is_string( $html ) || ! epz_show_details() ) return $html;
	$notice = epz_notice();
	$end    = strrpos( $html, '</div>' );
	if ( ! $notice || false === $end ) return $html;
	return substr_replace( $html, '<div class="shipping-notice">' . wp_kses_post( $notice ) . '</div>', $end, 0 );
}, 10, 2 );

// ── Etiquetas dinámicas ──

add_filter( 'bricks/dynamic_tags_list', function ( $tags ) {
	$labels = [
		'shipping_eta'       => 'Fecha de entrega',
		'shipping_surcharge' => 'Recargo por peso',
		'shipping_note'      => 'Nota de la zona',
		'shipping_notice'    => 'Aviso sin envío a domicilio',
	];
	foreach ( $labels as $name => $label ) $tags[] = [ 'name' => '{' . $name . '}', 'label' => $label, 'group' => 'Envío por Zonas' ];
	return $tags;
} );

function epz_bricks_tag( $name ) {
	$info  = epz_current_shipping();
	$field = substr( $name, strlen( 'shipping_' ) );
	return 'notice' === $field ? $info['notice'] : esc_html( $info[ $field ] );
}

add_filter( 'bricks/dynamic_data/render_tag', function ( $tag ) {
	if ( ! is_string( $tag ) || ! preg_match( '/^\{?(shipping_(?:eta|surcharge|note|notice))\}?$/', $tag, $match ) ) return $tag;
	return epz_bricks_tag( $match[1] );
}, 20 );

function epz_bricks_replace_tags( $content ) {
	if ( ! is_string( $content ) || ! str_contains( $content, '{shipping_' ) ) return $content;
	return preg_replace_callback( '/\{(shipping_(?:eta|surcharge|note|notice))\}/', function ( $match ) { return epz_bricks_tag( $match[1] ); }, $content );
}
add_filter( 'bricks/dynamic_data/render_content', 'epz_bricks_replace_tags', 20 );
add_filter( 'bricks/frontend/render_data', 'epz_bricks_replace_tags', 20 );
