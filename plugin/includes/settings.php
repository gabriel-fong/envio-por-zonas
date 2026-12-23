<?php
/**
 * Configuración: una sola opción, epz_settings.
 *
 * zones    => [ [ id, name, standard, express, free_shipping, note, districts => [ [ id, name ] ] ] ]
 * fallback => [ standard, express, free_shipping, note ]  (distritos sin zona)
 * free     => [ show_standard ]  (con envío gratis, el estándar se ve tachado en vez de quitarse)
 * standard y express => [ price, min_days, max_days ]. Un precio vacío no es 0: esa tarifa no llega a la zona.
 */

defined( 'ABSPATH' ) || exit;

function epz_defaults() {
	$rate = [ 'price' => '', 'min_days' => '', 'max_days' => '' ];
	return [
		'zones'    => [],
		'fallback' => [ 'standard' => $rate, 'express' => $rate, 'free_shipping' => true, 'note' => '' ],
		'free'     => [ 'show_standard' => false ],
		'weight'   => [
			'divisor'     => '',
			'limit'       => '',
			'surcharge'   => '',
			'quote_limit' => '',
			'quote_note'  => 'Tu pedido pesa más de {limite}: coordinamos el envío contigo.',
			'quote_link'  => 'Escríbenos',
			'quote_url'   => '',
		],
		'delivery' => [ 'cutoff' => '', 'closed_days' => [], 'worked_days' => [] ],
		'texts'    => [
			'eta_range'      => 'Llega entre el {desde} y el {hasta}',
			'eta_single'     => 'Llega el {fecha}',
			'eta_tomorrow'   => 'Llega mañana, {fecha}',
			'eta_today'      => 'Llega hoy, {fecha}',
			'surcharge_note' => 'Incluye +{recargo} % por pesar más de {limite}',
			'replaced_note'  => 'Reemplazado por el envío gratis',
			'notice_district'    => 'Elige tu distrito para ver el costo del envío a domicilio.',
			'notice_unavailable' => 'No hay envío a domicilio a tu distrito.',
		],
	];
}

function epz_settings() {
	$saved    = get_option( 'epz_settings', [] );
	$settings = epz_defaults();
	foreach ( $settings as $key => $default ) {
		if ( ! isset( $saved[ $key ] ) || ! is_array( $saved[ $key ] ) ) continue;
		$settings[ $key ] = 'zones' === $key ? $saved[ $key ] : array_merge( $default, $saved[ $key ] );
	}
	return $settings;
}

function epz_clean_number( $value ) {
	$value = is_scalar( $value ) ? trim( str_replace( ',', '.', (string) $value ) ) : '';
	return is_numeric( $value ) ? max( 0.0, (float) $value ) : '';
}

function epz_clean_text( $value ) {
	return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
}

// Con un solo día escrito, el otro vale lo mismo
function epz_clean_rate( $rate ) {
	$rate = is_array( $rate ) ? $rate : [];
	$min  = epz_clean_number( $rate['min_days'] ?? '' );
	$max  = epz_clean_number( $rate['max_days'] ?? '' );
	$min  = '' === $min ? $max : $min;
	$max  = '' === $max ? $min : $max;
	return [
		'price'    => epz_clean_number( $rate['price'] ?? '' ),
		'min_days' => '' === $min ? '' : min( 365, (int) $min ),
		'max_days' => '' === $max ? '' : min( 365, max( (int) $min, (int) $max ) ),
	];
}

function epz_clean_zone_fields( $zone ) {
	return [
		'standard'      => epz_clean_rate( $zone['standard'] ?? [] ),
		'express'       => epz_clean_rate( $zone['express'] ?? [] ),
		'free_shipping' => ! empty( $zone['free_shipping'] ),
		'note'          => epz_clean_text( $zone['note'] ?? '' ),
	];
}

function epz_clean_dates( $dates ) {
	$dates = array_filter( (array) $dates, function ( $date ) {
		return is_string( $date ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	} );
	$dates = array_values( array_unique( $dates ) );
	sort( $dates );
	return $dates;
}

/** Limpia lo que llega del panel o de un archivo importado. Un distrito repetido se queda en la primera zona. */
function epz_sanitize_settings( $raw ) {
	$raw   = is_array( $raw ) ? $raw : [];
	$clean = epz_defaults();
	$part  = function ( $key ) use ( $raw ) { return isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : []; };

	$used = [];
	foreach ( $part( 'zones' ) as $zone ) {
		if ( ! is_array( $zone ) ) continue;
		$districts = [];
		foreach ( (array) ( $zone['districts'] ?? [] ) as $district ) {
			$id = is_array( $district ) ? absint( $district['id'] ?? 0 ) : 0;
			if ( ! $id || isset( $used[ $id ] ) ) continue;
			$used[ $id ] = true;
			$districts[] = [ 'id' => $id, 'name' => epz_clean_text( $district['name'] ?? '' ) ];
		}
		$clean['zones'][] = [
			'id'   => sanitize_key( epz_clean_text( $zone['id'] ?? '' ) ) ?: 'zone_' . wp_generate_password( 8, false ),
			'name' => epz_clean_text( $zone['name'] ?? '' ),
		] + epz_clean_zone_fields( $zone ) + [ 'districts' => $districts ];
	}

	$clean['fallback'] = epz_clean_zone_fields( $part( 'fallback' ) );

	$clean['free']['show_standard'] = ! empty( $part( 'free' )['show_standard'] );

	$weight = $part( 'weight' );
	foreach ( [ 'divisor', 'limit', 'surcharge', 'quote_limit' ] as $key ) $clean['weight'][ $key ] = epz_clean_number( $weight[ $key ] ?? '' );
	foreach ( [ 'quote_note', 'quote_link' ] as $key ) $clean['weight'][ $key ] = epz_clean_text( $weight[ $key ] ?? '' );
	$clean['weight']['quote_url'] = esc_url_raw( epz_clean_text( $weight['quote_url'] ?? '' ), [ 'http', 'https' ] );

	$delivery = $part( 'delivery' );
	$cutoff   = epz_clean_text( $delivery['cutoff'] ?? '' );
	$clean['delivery'] = [
		'cutoff'      => preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $cutoff ) ? $cutoff : '',
		'closed_days' => epz_clean_dates( $delivery['closed_days'] ?? [] ),
		'worked_days' => epz_clean_dates( $delivery['worked_days'] ?? [] ),
	];

	$texts = $part( 'texts' );
	foreach ( $clean['texts'] as $key => $default ) $clean['texts'][ $key ] = epz_clean_text( $texts[ $key ] ?? $default );

	return $clean;
}

function epz_save_settings( $raw ) {
	$clean = epz_sanitize_settings( $raw );
	update_option( 'epz_settings', $clean );
	// WooCommerce guarda las tarifas por paquete: sin esto, un carrito abierto seguiría con el precio anterior
	WC_Cache_Helper::get_transient_version( 'shipping', true );
	do_action( 'epz_settings_saved', $clean );
	return $clean;
}

/** Zona de un distrito; si no está en ninguna, la tarifa por defecto. null sin un distrito válido. */
function epz_zone_for_district( $district_id ) {
	$zone = null;
	if ( epz_district_exists( $district_id ) ) {
		$settings = epz_settings();
		$zone     = $settings['fallback'];
		foreach ( $settings['zones'] as $candidate ) {
			if ( in_array( (int) $district_id, array_map( 'intval', array_column( $candidate['districts'], 'id' ) ), true ) ) {
				$zone = $candidate;
				break;
			}
		}
	}
	return apply_filters( 'epz_zone', $zone, $district_id );
}
