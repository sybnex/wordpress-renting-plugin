<?php
/**
 * Updates von GitHub über die eingebaute Schnittstelle von WordPress ("Update URI").
 *
 * Jedes Release enthält kiss-miete.zip und update.json. Die Download-Adresse
 * wird hier gebaut und nicht aus der Antwort übernommen: Installiert wird nur
 * aus diesem einen Repository.
 */

defined( 'ABSPATH' ) || exit;

const KM_REPO = 'https://github.com/sybnex/wordpress-renting-plugin';

/** Angaben zur neuesten Version, oder null, wenn die Antwort fehlt oder nicht stimmt. */
function km_latest_release() {
	$response = wp_remote_get( KM_REPO . '/releases/latest/download/update.json', array( 'timeout' => 10 ) );
	$info     = 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
	foreach ( array( 'version', 'requires', 'requires_php' ) as $key ) {
		if ( ! is_array( $info ) || ! isset( $info[ $key ] ) || ! is_string( $info[ $key ] ) || ! preg_match( '/^\d+(\.\d+){1,2}$/D', $info[ $key ] ) ) {
			return null;
		}
	}
	$info['package'] = KM_REPO . '/releases/download/v' . $info['version'] . '/kiss-miete.zip';
	return $info;
}

add_filter( 'update_plugins_github.com', function ( $update, $plugin ) {
	$info = KM_REPO === $plugin['UpdateURI'] ? km_latest_release() : null;
	return ! $info ? $update : array(
		'slug'         => 'kiss-miete',
		'version'      => $info['version'],
		'url'          => KM_REPO,
		'package'      => $info['package'],
		'requires'     => $info['requires'],
		'requires_php' => $info['requires_php'],
	);
}, 10, 2 );

// WordPress schickt sonst bei jeder Anfrage die Adresse der Website mit.
add_filter( 'http_request_args', function ( $args, $url ) {
	if ( 0 === strpos( $url, KM_REPO . '/' ) ) {
		$args['user-agent'] = 'KISS-Miete';
	}
	return $args;
}, 10, 2 );

// Fenster "Details ansehen" in der Plugin-Liste.
add_filter( 'plugins_api', function ( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || empty( $args->slug ) || 'kiss-miete' !== $args->slug ) {
		return $result;
	}
	$info    = km_latest_release();
	$details = array(
		'name'     => 'KISS Miete',
		'slug'     => 'kiss-miete',
		'version'  => $info ? $info['version'] : KM_VERSION,
		'author'   => '<a href="https://github.com/sybnex">sybnex</a>',
		'homepage' => KM_REPO,
		'sections' => array(
			'description' => km_details_description(),
			'changelog'   => km_details_changelog( $info && isset( $info['changes'] ) && is_array( $info['changes'] ) ? $info['changes'] : array() ),
		),
	);
	if ( $info ) {
		$details['requires']      = $info['requires'];
		$details['requires_php']  = $info['requires_php'];
		$details['download_link'] = $info['package'];
	}
	return (object) $details;
}, 10, 3 );

function km_details_description() {
	$features = array(
		__( 'Any number of objects, from the party room to the lawn mower', 'kiss-miete' ),
		__( 'Price for each weekday, own price for public holidays, discount and deposit', 'kiss-miete' ),
		__( 'Calendar with free days and prices, request form with contract', 'kiss-miete' ),
		__( 'Confirm or decline with one click, emails go out by themselves', 'kiss-miete' ),
		__( 'Tenants confirm their request by email and can cancel it themselves', 'kiss-miete' ),
		__( 'Weekly plan of who hands over the key', 'kiss-miete' ),
		__( 'Accounting per year with export for Excel', 'kiss-miete' ),
		__( 'Own role “Rental manager” for people who only look after the rentals', 'kiss-miete' ),
	);
	$usage    = array(
		'[miete]'                   => __( 'overview of all objects', 'kiss-miete' ),
		'[miete objekt="ofenhaus"]' => __( 'calendar and request form of one object (its slug)', 'kiss-miete' ),
	);
	$html     = '<ul>';
	foreach ( $features as $feature ) {
		$html .= '<li>' . esc_html( $feature ) . '</li>';
	}
	$html .= '</ul><h3>' . esc_html__( 'How to use it', 'kiss-miete' ) . '</h3><p>' . esc_html__( 'Every object has its own page. Use the block “Rental” or a shortcode to show them elsewhere:', 'kiss-miete' ) . '</p><ul>';
	foreach ( $usage as $code => $text ) {
		$html .= '<li><code>' . esc_html( $code ) . '</code><br>' . esc_html( $text ) . '</li>';
	}
	$html .= '</ul><h3>' . esc_html__( 'Block days for yourself', 'kiss-miete' ) . '</h3><p>' . esc_html__( 'Add a new booking with the status “Blocked (own use)”.', 'kiss-miete' ) . '</p>';
	$html .= '<h3>' . esc_html__( 'Privacy', 'kiss-miete' ) . '</h3><p>' . esc_html__( 'Tenant data stays in your WordPress and is deleted after the period in the settings. The plugin only contacts GitHub, to look for updates, and does not send the address of your website along.', 'kiss-miete' ) . '</p>';
	return $html;
}

/** Die Einträge kommen von aussen und werden deshalb geprüft und maskiert. */
function km_details_changelog( $changes ) {
	$html = '';
	foreach ( $changes as $change ) {
		if ( ! isset( $change['version'], $change['date'], $change['items'] ) || ! is_string( $change['version'] ) || ! km_clean_date( $change['date'] ) || ! is_array( $change['items'] ) ) {
			continue;
		}
		$html .= '<h4>' . esc_html( $change['version'] . ' – ' . km_format( _x( 'F j, Y', 'date format', 'kiss-miete' ), $change['date'] ) ) . '</h4><ul>';
		foreach ( array_filter( $change['items'], 'is_string' ) as $item ) {
			$html .= '<li>' . esc_html( $item ) . '</li>';
		}
		$html .= '</ul>';
	}
	return $html . '<p><a href="' . KM_REPO . '/releases" target="_blank" rel="noopener">' . esc_html__( 'All versions and changes on GitHub', 'kiss-miete' ) . '</a></p>';
}
