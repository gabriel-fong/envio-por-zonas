<?php
/**
 * Actualizaciones desde GitHub, con el sistema de WordPress (cabecera «Update URI»).
 *
 * Cada versión publicada lleva dos archivos: envio-por-zonas.zip y update.json. Se piden por la dirección fija
 * releases/latest/download, que no necesita clave ni gasta el límite de consultas de la API de GitHub.
 */

defined( 'ABSPATH' ) || exit;

function epz_repository() {
	return untrailingslashit( get_file_data( EPZ_FILE, [ 'uri' => 'Update URI' ] )['uri'] );
}

/** Datos de la última versión publicada, o null si no se pudo leer. */
function epz_latest_release() {
	$response = wp_remote_get( epz_repository() . '/releases/latest/download/update.json', [ 'timeout' => 10 ] );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) ) return null;
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || ! preg_match( '/^\d+\.\d+\.\d+$/', (string) ( $data['version'] ?? '' ) ) ) return null;
	return [
		'slug'         => 'envio-por-zonas',
		'version'      => $data['version'],
		'url'          => epz_repository(),
		// La dirección se arma aquí: el archivo no puede mandar la descarga a otro sitio
		'package'      => epz_repository() . '/releases/download/v' . $data['version'] . '/envio-por-zonas.zip',
		'requires'     => (string) ( $data['requires'] ?? '' ),
		'requires_php' => (string) ( $data['requires_php'] ?? '' ),
	];
}

// El filtro lo comparten todos los plugins alojados en GitHub: solo se responde por este
add_filter( 'update_plugins_github.com', function ( $update, $plugin_data, $plugin_file ) {
	return plugin_basename( EPZ_FILE ) === $plugin_file ? ( epz_latest_release() ?? $update ) : $update;
}, 10, 3 );

// «Ver detalles de la versión»
add_filter( 'plugins_api', function ( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || 'envio-por-zonas' !== ( $args->slug ?? '' ) ) return $result;
	$release = epz_latest_release();
	if ( ! $release ) return $result;
	$link = '<a href="' . esc_url( epz_repository() . '/releases' ) . '" target="_blank" rel="noopener">Ver los cambios de cada versión en GitHub</a>';
	return (object) ( $release + [
		'name'          => 'Envío por Zonas para WooCommerce',
		'homepage'      => epz_repository(),
		'download_link' => $release['package'],
		'sections'      => [ 'changelog' => "<p>$link</p>" ],
	] );
}, 10, 3 );
