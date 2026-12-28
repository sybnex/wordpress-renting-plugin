<?php
/**
 * Buchungen: Verfügbarkeit, Anlegen, Status, Löschfrist.
 *
 * Felder pro Buchung (km_booking), jeweils als _km_<name>:
 *   object, from, to, status, name, email, phone, address, message, discount,
 *   price (Rappen), paid (Tag der Zahlung), note (intern),
 *   contract (Vertragstext bei der Anfrage), accepted (Zeitpunkt), token (Link für den Mieter),
 *   created (Unix-Zeit der Anfrage über die Website)
 */

defined( 'ABSPATH' ) || exit;

function km_statuses() {
	return array(
		'pending'   => __( 'Email not confirmed', 'kiss-miete' ),
		'requested' => __( 'Requested', 'kiss-miete' ),
		'confirmed' => __( 'Confirmed', 'kiss-miete' ),
		'declined'  => __( 'Declined', 'kiss-miete' ),
		'cancelled' => __( 'Cancelled', 'kiss-miete' ),
		'blocked'   => __( 'Blocked (own use)', 'kiss-miete' ),
	);
}

/** In diesen Zuständen ist der Tag vergeben, bei 'pending' nur während KM_HOLD Sekunden. */
const KM_ACTIVE = array( 'pending', 'requested', 'confirmed', 'blocked' );

const KM_HOLD = 3600;

const KM_FIELDS = array( 'object', 'from', 'to', 'status', 'name', 'email', 'phone', 'address', 'message', 'discount', 'price', 'paid', 'note', 'contract', 'accepted', 'token', 'created' );

function km_get_booking( $id ) {
	$booking = array( 'id' => (int) $id );
	foreach ( KM_FIELDS as $field ) {
		$booking[ $field ] = (string) get_post_meta( $id, '_km_' . $field, true );
	}
	$booking['object'] = (int) $booking['object'];
	$booking['price']  = (int) $booking['price'];
	return $booking;
}

function km_save_fields( $id, $fields ) {
	foreach ( $fields as $field => $value ) {
		if ( in_array( $field, KM_FIELDS, true ) ) {
			update_post_meta( $id, '_km_' . $field, wp_slash( (string) $value ) );
		}
	}
}

/** Buchungen, die einen Zeitraum berühren. */
function km_find_bookings( $object_id, $from, $to, $statuses = KM_ACTIVE ) {
	$query = array(
		array( 'key' => '_km_status', 'value' => $statuses, 'compare' => 'IN' ),
		array( 'key' => '_km_from', 'value' => $to, 'compare' => '<=' ),
		array( 'key' => '_km_to', 'value' => $from, 'compare' => '>=' ),
	);
	if ( $object_id ) {
		$query[] = array( 'key' => '_km_object', 'value' => (string) $object_id );
	}
	$bookings = array_map( 'km_get_booking', get_posts( array(
		'post_type'      => 'km_booking',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'cache_results'  => false,
		'no_found_rows'  => true,
		'meta_query'     => $query,
	) ) );
	return array_values( array_filter( $bookings, function ( $booking ) {
		return 'pending' !== $booking['status'] || (int) $booking['created'] > time() - KM_HOLD;
	} ) );
}

/** Belegte Tage als array( Tag => true ). */
function km_taken_days( $object_id, $from, $to ) {
	$days = array();
	foreach ( km_find_bookings( $object_id, $from, $to ) as $booking ) {
		for ( $day = max( $from, $booking['from'] ); $day <= min( $to, $booking['to'] ); $day = km_add_days( $day, 1 ) ) {
			$days[ $day ] = true;
		}
	}
	return $days;
}

function km_is_free( $object_id, $from, $to, $except = 0 ) {
	foreach ( km_find_bookings( $object_id, $from, $to ) as $booking ) {
		if ( $booking['id'] !== (int) $except ) {
			return false;
		}
	}
	return true;
}

/**
 * Führt etwas aus, während kein anderer Aufruf dieses Objekt buchen kann.
 * Zwei Anfragen in derselben Sekunde bekommen so nie denselben Tag.
 */
function km_locked( $object_id, $callback ) {
	global $wpdb;
	$name = 'km_' . md5( $wpdb->prefix . $object_id );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) ) ) {
		return false;
	}
	try {
		return $callback();
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}

/** Prüft einen Wunschtermin von der Website. Gibt '' oder eine Meldung zurück. */
function km_check_period( $object_id, $from, $to ) {
	if ( ! km_clean_date( $from ) || ! km_clean_date( $to ) || $to < $from ) {
		return __( 'Please choose a valid date.', 'kiss-miete' );
	}
	if ( $from < km_first_day( $object_id ) || $to > km_last_day( $object_id ) ) {
		return __( 'This date cannot be booked online.', 'kiss-miete' );
	}
	$days = km_count_days( $from, $to );
	$min  = km_limit( $object_id, 'min_days' );
	$max  = max( $min, km_limit( $object_id, 'max_days' ) );
	if ( $days < $min || $days > $max ) {
		/* translators: 1: smallest, 2: largest number of days */
		return sprintf( __( 'Possible rental period: %1$s to %2$s days.', 'kiss-miete' ), $min, $max );
	}
	if ( null === km_total_price( $object_id, $from, $to ) ) {
		return __( 'This date cannot be booked online.', 'kiss-miete' );
	}
	return '';
}

/** Legt eine Buchung an. Gibt die ID zurück, oder 0, wenn der Zeitraum nicht mehr frei ist. */
function km_create_booking( $fields ) {
	return (int) km_locked( $fields['object'], function () use ( $fields ) {
		if ( ! km_is_free( $fields['object'], $fields['from'], $fields['to'] ) ) {
			return 0;
		}
		$id = wp_insert_post( wp_slash( array(
			'post_type'   => 'km_booking',
			'post_status' => 'publish',
			'post_title'  => $fields['name'],
			'post_name'   => 'buchung-' . strtolower( wp_generate_password( 12, false ) ),
		) ) );
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		km_save_fields( $id, $fields + array( 'token' => bin2hex( random_bytes( 16 ) ) ) );
		return $id;
	} );
}

/**
 * Ändert den Status. false, wenn der Zeitraum inzwischen anders vergeben ist
 * oder die Buchung nicht (mehr) in einem der Zustände $only ist.
 */
function km_set_status( $id, $status, $only ) {
	return (bool) km_locked( km_get_booking( $id )['object'], function () use ( $id, $status, $only ) {
		clean_post_cache( $id ); // Unter der Sperre neu lesen, was ein anderer Aufruf geändert haben könnte.
		$booking = km_get_booking( $id );
		if ( ! in_array( $booking['status'], $only, true ) ) {
			return false;
		}
		if ( in_array( $status, KM_ACTIVE, true ) && ! km_is_free( $booking['object'], $booking['from'], $booking['to'], $id ) ) {
			return false;
		}
		km_save_fields( $id, array( 'status' => $status ) );
		return true;
	} );
}

/** Kann der Mieter selbst stornieren? Eine offene Anfrage immer, eine bestätigte Buchung bis zur Frist. */
function km_can_cancel( $booking ) {
	$last = km_add_days( $booking['from'], -km_limit( $booking['object'], 'cancel' ) );
	return 'requested' === $booking['status'] || ( 'confirmed' === $booking['status'] && current_time( 'Y-m-d' ) <= $last );
}

/* ---------- Löschfrist ---------- */

add_action( 'init', function () {
	if ( is_admin() && ! wp_next_scheduled( 'km_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'km_daily' );
	}
} );

/** Löscht Anfragen, deren Mailadresse nach einem Tag nicht bestätigt ist. */
add_action( 'km_daily', function () {
	$ids = get_posts( array(
		'post_type'      => 'km_booking',
		'post_status'    => 'any',
		'posts_per_page' => 500,
		'fields'         => 'ids',
		'meta_query'     => array(
			array( 'key' => '_km_status', 'value' => 'pending' ),
			array( 'key' => '_km_created', 'value' => time() - DAY_IN_SECONDS, 'compare' => '<', 'type' => 'UNSIGNED' ),
		),
	) );
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
} );

/** Entfernt Personendaten alter Buchungen. Objekt, Tag und Betrag bleiben für die Abrechnung. */
add_action( 'km_daily', function () {
	$months = (int) km_setting( 'months' );
	if ( $months < 1 ) {
		return;
	}
	$before = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " UTC -$months months" ) );
	$ids    = get_posts( array(
		'post_type'      => 'km_booking',
		'post_status'    => 'any',
		'posts_per_page' => 200,
		'fields'         => 'ids',
		'meta_query'     => array(
			array( 'key' => '_km_to', 'value' => $before, 'compare' => '<' ),
			array( 'key' => '_km_token', 'value' => '', 'compare' => '!=' ),
		),
	) );
	foreach ( $ids as $id ) {
		km_save_fields( $id, array_fill_keys( array( 'name', 'email', 'phone', 'address', 'message', 'note', 'contract', 'accepted', 'token' ), '' ) );
		wp_update_post( array( 'ID' => $id, 'post_title' => __( 'Data deleted', 'kiss-miete' ) ) );
	}
} );
