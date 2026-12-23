<?php
/**
 * Pruebas con WordPress, WooCommerce y Ubigeo reales. Cambia la configuración y crea productos y un pedido:
 * usar solo un sitio de prueba. Uso: php tests/run.php /ruta/al/sitio/wp-load.php
 */

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require $argv[1];
ini_set( 'display_errors', '1' );

$failed = 0;
function check( $name, $actual, $expected ) {
	global $failed;
	$ok = $actual === $expected;
	if ( ! $ok ) $failed++;
	echo $ok ? 'ok    ' : 'FALLA ', $name, $ok ? '' : "\n      esperado " . var_export( $expected, true ) . "\n      obtenido " . var_export( $actual, true ), "\n";
}

// ── Preparación ──
global $wpdb;
$ids = array_map( 'intval', $wpdb->get_col( "SELECT idDist FROM {$wpdb->prefix}ubigeo_distrito ORDER BY idDist LIMIT 4" ) );
[ $near, $far, $rest ] = $ids;

$rate   = function ( $price, $min = '', $max = '' ) { return [ 'price' => $price, 'min_days' => $min, 'max_days' => $max ]; };
$config = [
	'zones'    => [
		[ 'id' => 'a', 'name' => 'Cerca', 'standard' => $rate( '20', '1', '2' ), 'express' => $rate( '30', '0', '0' ), 'free_shipping' => true, 'note' => '', 'districts' => [ [ 'id' => $near, 'name' => 'A' ] ] ],
		[ 'id' => 'b', 'name' => 'Lejos', 'standard' => $rate( '50,5' ), 'express' => $rate( '' ), 'free_shipping' => false, 'note' => 'Nota <b>B</b>', 'districts' => [ [ 'id' => $far, 'name' => 'B' ], [ 'id' => $near, 'name' => 'repetido' ] ] ],
	],
	'fallback' => [ 'standard' => $rate( '15' ), 'express' => $rate( '' ), 'free_shipping' => true, 'note' => 'Agencia' ],
	'weight'   => [ 'divisor' => '5000', 'limit' => '30', 'surcharge' => '50', 'quote_limit' => '60', 'quote_note' => 'Más de {limite}', 'quote_link' => 'WhatsApp', 'quote_url' => 'https://example.test/' ],
	'delivery' => [ 'cutoff' => '12:00', 'closed_days' => [], 'worked_days' => [] ],
];
$saved = epz_save_settings( $config );

foreach ( WC_Shipping_Zones::get_zones() as $zone ) ( new WC_Shipping_Zone( $zone['zone_id'] ) )->delete( true );
$zone = new WC_Shipping_Zone();
$zone->set_zone_name( 'Perú' );
$zone->add_location( 'PE', 'country' );
$zone->save();
$method = function ( $type, $options ) use ( $zone ) {
	$id = $zone->add_shipping_method( $type );
	update_option( "woocommerce_{$type}_{$id}_settings", $options );
	return "$type:$id";
};
$standard = $method( 'epz_district', [ 'title' => 'Estándar', 'rate_type' => 'standard', 'tax_status' => 'none' ] );
$express  = $method( 'epz_district', [ 'title' => 'Express', 'rate_type' => 'express', 'tax_status' => 'none' ] );
$free     = $method( 'free_shipping', [ 'title' => 'Gratis', 'requires' => 'min_amount', 'min_amount' => '800' ] );
$pickup   = $method( 'local_pickup', [ 'title' => 'Recojo', 'cost' => '0' ] );

$product = function ( $price, $weight, $side ) {
	$p = new WC_Product_Simple();
	$p->set_name( 'Prueba' );
	$p->set_regular_price( $price );
	$p->set_weight( $weight );
	if ( $side ) { $p->set_length( $side ); $p->set_width( $side ); $p->set_height( $side ); }
	return $p->save();
};
$light = $product( 100, 1, 0 );
$heavy = $product( 100, 20, 0 );
$bulky = $product( 100, 1, 55 ); // 166375 cm³ ÷ 5000 = 33,275 kg

wc_load_cart();
WC()->customer->set_billing_country( 'PE' );
WC()->customer->set_shipping_country( 'PE' );

/** Tarifas del carrito: [ id => costo ] */
$rates = function ( $district, $product_id, $quantity = 1 ) {
	if ( null === $district ) unset( $_POST['billing_distrito'] ); else $_POST['billing_distrito'] = (string) $district;
	WC()->cart->empty_cart();
	WC()->cart->add_to_cart( $product_id, $quantity );
	WC()->cart->calculate_totals();
	$packages = WC()->shipping()->get_packages();
	return array_map( function ( $rate ) { return (float) $rate->get_cost(); }, $packages[0]['rates'] ?? [] );
};

// ── Configuración ──
check( 'coma decimal', $saved['zones'][1]['standard']['price'], 50.5 );
check( 'distrito repetido: queda en la primera zona', array_column( $saved['zones'][1]['districts'], 'id' ), [ $far ] );
check( 'nota sin HTML', $saved['zones'][1]['note'], 'Nota B' );
check( 'precio vacío no es 0', $saved['zones'][1]['express']['price'], '' );
check( 'precio 0 se conserva', epz_clean_rate( $rate( '0' ) )['price'], 0.0 );
check( 'textos que faltan: por defecto', $saved['texts']['eta_single'], 'Llega el {fecha}' );
check( 'enlace peligroso fuera', epz_sanitize_settings( [ 'weight' => [ 'quote_url' => 'javascript:alert(1)' ] ] )['weight']['quote_url'], '' );
check( 'datos rotos no dan error', epz_sanitize_settings( [ 'zones' => 'x', 'fallback' => 3, 'delivery' => [ 'closed_days' => [ [], '2026-02-31', 'x' ] ] ] )['delivery']['closed_days'], [] );
check( 'guardar dos veces da lo mismo', epz_sanitize_settings( $saved ), $saved );

// ── Tarifas ──
check( 'zona con estándar y express', $rates( $near, $light ), [ $standard => 20.0, $express => 30.0, $pickup => 0.0 ] );
check( 'cambio de distrito, mismo carrito: sin express', $rates( $far, $light ), [ $standard => 50.5, $pickup => 0.0 ] );
check( 'resto del país', $rates( $rest, $light ), [ $standard => 15.0, $pickup => 0.0 ] );
check( 'distrito que no existe', $rates( 99999999, $light ), [ $pickup => 0.0 ] );
check( 'distrito vacío', $rates( '', $light ), [ $pickup => 0.0 ] );

$config['zones'][0]['standard']['price'] = '22';
epz_save_settings( $config );
WC()->cart->calculate_totals();
check( 'precio nuevo en un carrito abierto', $rates( $near, $light )[ $standard ], 22.0 );
$config['zones'][0]['standard']['price'] = '20';
epz_save_settings( $config );

$_POST = [ 'post_data' => "billing_distrito=$near&ship_to_different_address=1&shipping_distrito=$far" ];
check( 'enviar a otra dirección', epz_customer_district(), $far );
$_POST = [ 'post_data' => "billing_distrito=$near&shipping_distrito=$far" ];
check( 'misma dirección', epz_customer_district(), $near );
do_action( 'woocommerce_checkout_update_order_review', $_POST['post_data'] );
$_POST = [];
check( 'distrito recordado en la sesión', epz_customer_district(), $near );
$_POST = [ 'post_data' => 'billing_distrito=' ];
check( 'distrito vaciado: no se usa el recordado', epz_customer_district(), 0 );
do_action( 'woocommerce_checkout_update_order_review', $_POST['post_data'] );
$_POST = [];
update_user_meta( 1, 'billing_distrito', (string) $far );
wp_set_current_user( 1 );
check( 'inicia sesión sin haber elegido: distrito de su cuenta', epz_customer_district(), $far );
wp_set_current_user( 0 );

WC()->customer->set_shipping_country( 'CL' );
WC()->customer->set_billing_country( 'CL' );
check( 'otro país', $rates( $near, $light ), [] );
WC()->customer->set_shipping_country( 'PE' );
WC()->customer->set_billing_country( 'PE' );

// ── Peso ──
check( 'recargo por peso real (40 kg)', $rates( $near, $heavy, 2 ), [ $standard => 30.0, $express => 45.0, $pickup => 0.0 ] );
check( 'recargo por volumen', $rates( $near, $bulky )[ $standard ], 30.0 );
check( '60 kg justos: todavía se cobra', isset( $rates( $near, $heavy, 3 )[ $standard ] ), true );
check( '80 kg: solo recojo', $rates( $near, $heavy, 4 ), [ $pickup => 0.0 ] );
check( '80 kg: enlace del aviso aparte', epz_notice_parts(), [ 'text' => 'Más de 60 kg', 'link' => 'WhatsApp', 'url' => 'https://example.test/' ] );
check( '80 kg: aviso con enlace', epz_notice(), 'Más de 60 kg <a href="https://example.test/" target="_blank" rel="noopener">WhatsApp</a>' );
check( 'más de S/ 800 y 180 kg: tampoco gratis', isset( $rates( $near, $heavy, 9 )[ $free ] ), false );

// ── Datos comunes ──
$rates( '', $light );
check( 'aviso sin distrito', epz_notice(), epz_settings()['texts']['notice_district'] );
$rates( $near, $light );
check( 'sin aviso cuando hay envío', epz_notice(), '' );
WC()->session->set( 'chosen_shipping_methods', [ $express ] );
check( 'datos del envío elegido', epz_current_shipping()['eta'], epz_eta_text( 0, 0 ) );
check( 'shortcode', do_shortcode( '[epz_shipping field="eta"]' ), '<span data-shipping-field="eta">' . epz_eta_text( 0, 0 ) . '</span>' );
check( 'shortcode con un dato que no existe', do_shortcode( '[epz_shipping field="x"]' ), '' );
$no_rate = $config;
$no_rate['zones'][1]['standard']['price'] = '';
epz_save_settings( $no_rate );
$rates( $far, $light );
check( 'aviso en un distrito sin envío', epz_notice(), epz_settings()['texts']['notice_unavailable'] );
epz_save_settings( $config );

// ── Envío gratis ──
check( 'gratis primero, sin estándar', $rates( $near, $light, 9 ), [ $free => 0.0, $express => 30.0, $pickup => 0.0 ] );
check( 'gratis hereda los días', WC()->shipping()->get_packages()[0]['rates'][ $free ]->get_meta_data()['_epz_max_days'], '2' );
check( 'zona sin gratis', $rates( $far, $light, 9 ), [ $standard => 50.5, $pickup => 0.0 ] );
/** Como el cliente: elige una opción con 1 unidad, luego cambia la cantidad y/o el distrito sin vaciar el carrito */
$choose = function ( $from, $option, $to, $quantity ) use ( $rates, $light ) {
	$rates( $from, $light );
	WC()->session->set( 'chosen_shipping_methods', [ $option ] );
	WC()->cart->calculate_totals();
	$_POST['billing_distrito'] = (string) $to;
	WC()->cart->set_quantity( array_key_first( WC()->cart->get_cart() ), $quantity );
	WC()->cart->calculate_totals();
};
$choose( $near, $express, $near, 9 );
check( 'express elegido se respeta al llegar al gratis', WC()->session->get( 'chosen_shipping_methods' ), [ $express ] );
$choose( $near, $standard, $near, 9 );
check( 'estándar elegido pasa a gratis', WC()->session->get( 'chosen_shipping_methods' ), [ $free ] );
check( 'total sin envío', (float) WC()->cart->get_total( 'edit' ), 900.0 );

// Estándar a la vista, tachado
$config['free'] = [ 'show_standard' => true ];
sleep( 1 ); // WooCommerce marca su caché de tarifas por segundo
epz_save_settings( $config );
check( 'gratis primero, estándar a la vista', array_keys( $rates( $near, $light, 9 ) ), [ $free, $standard, $express, $pickup ] );
$shown = WC()->shipping()->get_packages()[0]['rates'];
check( 'estándar reemplazado', [ epz_is_replaced( $shown[ $standard ] ), epz_is_replaced( $shown[ $express ] ), epz_is_replaced( $shown[ $free ] ) ], [ true, false, false ] );
check( 'dice por qué no se elige', epz_cart_rate_info( $shown[ $standard ] )['note'], epz_settings()['texts']['replaced_note'] );
check( 'precio tachado', substr_count( wc_cart_totals_shipping_method_label( $shown[ $standard ] ), '<del class="shipping-rate__old-price">' ), 1 );
check( 'los demás precios, normales', str_contains( wc_cart_totals_shipping_method_label( $shown[ $express ] ), '<del' ), false );
WC()->session->set( 'chosen_shipping_methods', [ $standard ] );
WC()->cart->calculate_totals();
check( 'elegir el reemplazado cobra gratis', [ WC()->session->get( 'chosen_shipping_methods' ), (float) WC()->cart->get_total( 'edit' ) ], [ [ $free ], 900.0 ] );
WC()->session->set( 'chosen_shipping_methods', [ $express ] );
WC()->cart->calculate_totals();
check( 'express se respeta con el estándar a la vista', WC()->session->get( 'chosen_shipping_methods' ), [ $express ] );
check( 'sin gratis, el estándar es normal', epz_is_replaced( $rates( $near, $light ) ? WC()->shipping()->get_packages()[0]['rates'][ $standard ] : null ), false );
$choose( $near, $standard, $near, 9 );
check( 'estándar elegido pasa a gratis, a la vista', WC()->session->get( 'chosen_shipping_methods' ), [ $free ] );
add_filter( 'epz_show_details', '__return_false' );
check( 'textos apagados por el proyecto', epz_rate_details_html( $shown[ $express ] ), '' );
remove_filter( 'epz_show_details', '__return_false' );
unset( $config['free'] );
sleep( 1 );
epz_save_settings( $config );
check( 'configuración de la 0.1.0: sin cambios', epz_settings()['free'], [ 'show_standard' => false ] );

$choose( $near, $express, $far, 1 );
check( 'express que ya no llega pasa a estándar', WC()->session->get( 'chosen_shipping_methods' ), [ $standard ] );
$choose( '', $pickup, $near, 1 );
check( 'recojo elegido por descarte pasa a delivery', WC()->session->get( 'chosen_shipping_methods' ), [ $standard ] );
$choose( $near, $pickup, $far, 1 );
check( 'recojo elegido por el cliente se respeta', WC()->session->get( 'chosen_shipping_methods' ), [ $pickup ] );

// ── Fechas ──
$dates = function ( $since, $min, $max ) {
	return array_map( function ( $d ) { return $d->format( 'Y-m-d' ); }, epz_delivery_dates( $min, $max, new DateTimeImmutable( $since, wp_timezone() ) ) );
};
check( 'Semana Santa 2027', array_slice( epz_national_holidays( 2027 ), 1, 2 ), [ '2027-03-25', '2027-03-26' ] );
check( 'Semana Santa 2025 y 2038', [ epz_national_holidays( 2025 )[2], epz_national_holidays( 2038 )[2] ], [ '2025-04-18', '2038-04-23' ] );
check( 'antes de la hora límite', $dates( '2026-12-14 11:59', 0, 1 ), [ '2026-12-14', '2026-12-15' ] );
check( 'a la hora límite', $dates( '2026-12-14 12:00', 0, 0 ), [ '2026-12-15', '2026-12-15' ] );
check( 'viernes tarde', $dates( '2026-12-18 15:00', 1, 1 ), [ '2026-12-22', '2026-12-22' ] );
check( 'salta Navidad y fin de semana', $dates( '2026-12-24 10:00', 1, 1 ), [ '2026-12-28', '2026-12-28' ] );
$config['delivery'] = [ 'cutoff' => '12:00', 'closed_days' => [ '2026-12-28' ], 'worked_days' => [ '2026-12-25' ] ];
epz_save_settings( $config );
check( 'feriado con despacho', $dates( '2026-12-24 10:00', 1, 1 ), [ '2026-12-25', '2026-12-25' ] );
check( 'día sin despacho', $dates( '2026-12-24 10:00', 2, 2 ), [ '2026-12-29', '2026-12-29' ] );
check( 'sin días no hay fecha', epz_eta_text( '', '' ), '' );

// ── Pedido ──
$rates( $near, $heavy, 2 );
$order = wc_create_order();
WC()->session->set( 'chosen_shipping_methods', [ $standard ] );
WC()->checkout()->create_order_shipping_lines( $order, [ $standard ], WC()->shipping()->get_packages() );
$order->set_date_created( new WC_DateTime( '2026-12-14 10:00', wp_timezone() ) );
$order->calculate_totals();
$order->save();
$order = wc_get_order( $order->get_id() );
$value = $order->get_order_item_totals()['shipping']['value'];
$item  = current( $order->get_shipping_methods() );
check( 'pedido: costo guardado', (float) $order->get_shipping_total(), 30.0 );
check( 'pedido: fecha desde la compra', str_contains( $value, epz_eta_text( 1, 2, $order->get_date_created() ) ), true );
check( 'pedido: recargo escrito', str_contains( $value, 'Incluye +50 % por pesar más de 30 kg' ), true );
check( 'pedido: meta oculta al cliente', array_filter( array_column( $item->get_formatted_meta_data(), 'key' ), function ( $key ) { return str_contains( $key, 'epz' ); } ), [] );

set_query_var( 'order-received', $order->get_id() );
check( 'Gracias sin la clave del pedido: nada', epz_current_shipping()['eta'], '' );
$_GET['key'] = $order->get_order_key();
check( 'Gracias con la clave: fecha del pedido', epz_current_shipping()['eta'], epz_eta_text( 1, 2, $order->get_date_created() ) );
$order->set_customer_id( 1 );
$order->save();
check( 'Gracias de otra cuenta, aun con la clave: nada', epz_current_shipping()['eta'], '' );
unset( $_GET['key'] );
set_query_var( 'order-received', '' );

// ── Actualizaciones (GitHub simulado) ──
$release = [ 'code' => 200, 'body' => '{"version":"9.1.0","requires":"6.5","requires_php":"8.0"}' ];
add_filter( 'pre_http_request', function ( $response, $args, $url ) use ( &$release ) {
	return str_contains( $url, 'update.json' ) ? [ 'headers' => [], 'cookies' => [], 'filename' => null, 'body' => $release['body'], 'response' => [ 'code' => $release['code'], 'message' => '' ] ] : $response;
}, 10, 3 );
$file   = plugin_basename( EPZ_FILE );
$update = apply_filters( 'update_plugins_github.com', false, [], $file, [] );
check( 'versión nueva', $update['version'] ?? null, '9.1.0' );
check( 'descarga del repositorio propio', $update['package'] ?? null, epz_repository() . '/releases/download/v9.1.0/envio-por-zonas.zip' );
check( 'no responde por otros plugins', apply_filters( 'update_plugins_github.com', false, [], 'otro/otro.php', [] ), false );
$release['body'] = '{"version":"../../x"}';
check( 'versión inválida se ignora', apply_filters( 'update_plugins_github.com', false, [], $file, [] ), false );
$release['code'] = 404;
check( 'GitHub caído: sin aviso ni error', apply_filters( 'update_plugins_github.com', false, [], $file, [] ), false );

echo $failed ? "\n$failed fallas\n" : "\nTodo bien\n";
exit( $failed ? 1 : 0 );
