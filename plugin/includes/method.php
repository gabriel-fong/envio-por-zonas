<?php
/**
 * Método de envío de WooCommerce. Cada instancia cobra una columna del panel: Estándar o Express.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_shipping_methods', function ( $methods ) {
	$methods['epz_district'] = 'EPZ_District_Method';
	return $methods;
} );

add_action( 'woocommerce_shipping_init', function () {
	if ( class_exists( 'EPZ_District_Method' ) ) return;

	class EPZ_District_Method extends WC_Shipping_Method {

		public function __construct( $instance_id = 0 ) {
			$this->id                 = 'epz_district';
			$this->instance_id        = absint( $instance_id );
			$this->method_title       = 'Envío por distrito';
			$this->method_description = 'Cobra según el distrito del cliente. Las tarifas se editan en WooCommerce › Envío por Zonas.';
			$this->supports           = [ 'shipping-zones', 'instance-settings', 'instance-settings-modal' ];
			$this->instance_form_fields = [
				'title'      => [ 'title' => 'Nombre', 'type' => 'text', 'default' => 'Envío a domicilio', 'description' => 'Lo que ve el cliente en el checkout.', 'desc_tip' => true ],
				'rate_type'  => [ 'title' => 'Tarifa que cobra', 'type' => 'select', 'default' => 'standard', 'options' => [ 'standard' => 'Estándar', 'express' => 'Express' ] ],
				'tax_status' => [ 'title' => 'Impuesto', 'type' => 'select', 'default' => 'none', 'options' => [ 'none' => 'El precio es final', 'taxable' => 'Sumar impuestos' ] ],
			];
			$this->title      = $this->get_option( 'title' );
			$this->tax_status = $this->get_option( 'tax_status' );
			add_action( 'woocommerce_update_options_shipping_' . $this->id, [ $this, 'process_admin_options' ] );
		}

		public function calculate_shipping( $package = [] ) {
			if ( 'PE' !== ( $package['destination']['country'] ?? '' ) || epz_needs_quote( $package ) ) return;

			$type = $this->get_option( 'rate_type' );
			$zone = epz_zone_for_district( epz_package_district( $package ) );
			$rate = $zone[ $type ] ?? null;
			if ( ! $rate || '' === $rate['price'] ) return;

			$cost      = (float) $rate['price'];
			$surcharge = $cost > 0 ? epz_weight_surcharge( $package ) : 0;
			if ( $surcharge ) $cost = round( $cost * ( 1 + $surcharge / 100 ), wc_get_price_decimals() );

			$this->add_rate( apply_filters( 'epz_rate', [
				'id'        => $this->get_rate_id(),
				'label'     => $this->title,
				'cost'      => $cost,
				'package'   => $package,
				'meta_data' => array_filter( [
					'_epz_type'      => $type,
					'_epz_min_days'  => (string) $rate['min_days'],
					'_epz_max_days'  => (string) $rate['max_days'],
					'_epz_note'      => $zone['note'],
					'_epz_surcharge' => $surcharge ? epz_surcharge_text( $surcharge ) : '',
				], 'strlen' ),
			], $zone, $package ) );
		}
	}
} );

// Se guarda ya escrito: el pedido conserva lo que vio el cliente aunque la regla cambie después
function epz_surcharge_text( $percent ) {
	$settings = epz_settings();
	return strtr( $settings['texts']['surcharge_note'], [
		'{recargo}' => epz_number_text( $percent ),
		'{limite}'  => epz_weight_text( $settings['weight']['limit'] ),
	] );
}

// WooCommerce oculta al cliente la meta que empieza con «_»; en el pedido del admin hay que pedirlo
add_filter( 'woocommerce_hidden_order_itemmeta', function ( $keys ) {
	return array_merge( $keys, [ '_epz_type', '_epz_min_days', '_epz_max_days', '_epz_note', '_epz_surcharge', '_epz_replaced' ] );
} );
