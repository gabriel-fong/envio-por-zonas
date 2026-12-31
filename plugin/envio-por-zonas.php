<?php
/**
 * Plugin Name:       Envío por Zonas para WooCommerce
 * Description:       Cobra el envío según el distrito del cliente (Perú): zonas con tarifa estándar y express, envío gratis por zona, recargo por peso y fecha de entrega.
 * Version:           0.1.2
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce, ubigeo-peru
 * Author:            Gabriel Fong
 * Author URI:        https://gabrielfongweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:        https://github.com/gabriel-fong/envio-por-zonas
 */

defined( 'ABSPATH' ) || exit;

const EPZ_FILE = __FILE__;

// El actualizador carga siempre: una corrección debe poder llegar aunque falte WooCommerce.
require __DIR__ . '/includes/updater.php';

add_action( 'before_woocommerce_init', function () {
	$features = \Automattic\WooCommerce\Utilities\FeaturesUtil::class;
	if ( ! class_exists( $features ) ) return;
	$features::declare_compatibility( 'custom_order_tables', EPZ_FILE, true );
	// Los campos de distrito de Ubigeo solo existen en el checkout clásico.
	$features::declare_compatibility( 'cart_checkout_blocks', EPZ_FILE, false );
} );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) return;
	foreach ( [ 'settings', 'districts', 'weight', 'dates', 'method', 'free-shipping', 'selection', 'info', 'display', 'etch' ] as $file ) {
		require __DIR__ . "/includes/$file.php";
	}
	if ( is_admin() ) require __DIR__ . '/includes/admin.php';
} );

// El tema carga después de los plugins
add_action( 'after_setup_theme', function () {
	if ( class_exists( 'WooCommerce' ) && defined( 'BRICKS_VERSION' ) ) require __DIR__ . '/includes/bricks.php';
} );

function epz_version() {
	return get_file_data( EPZ_FILE, [ 'v' => 'Version' ] )['v'];
}
