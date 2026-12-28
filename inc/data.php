<?php
/**
 * Mietobjekte, Einstellungen, Feiertage und Preise.
 *
 * Beträge sind überall ganze Rappen/Cents, Tage "JJJJ-MM-TT".
 *
 * Felder pro Mietobjekt (km_object):
 *   _km_prices     Preis pro Tag, Schlüssel 1 (Montag) bis 7 (Sonntag) und "holiday"; '' = nicht mietbar
 *   _km_times      Text zu Übergabe und Rückgabe, z. B. "09:00 bis 08:00 am Folgetag"
 *   _km_cancel (bis so viele Tage vorher kann der Mieter selbst stornieren)
 *   _km_min_days, _km_max_days, _km_lead (Tage Vorlauf), _km_months (wie weit im Voraus)
 *   _km_discount, _km_discount_label, _km_deposit
 *   _km_contract   Vertragstext mit Platzhaltern, leer = ohne Vertrag
 *   _km_info       Hinweise, die der Mieter erst mit der Bestätigung erhält
 *   _km_rules      Link zu Hausordnung / Anleitung
 *   _km_keeper     '' = niemand, 'plan' = laut Wochenplan, sonst Kennung der Person
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'km_load_language', 0 );
add_action( 'init', 'km_register_types' );

/** Eine Datei pro Sprache für alle Regionen, "de" gilt auch für de_CH. Sonst Englisch. */
function km_load_language() {
	$locale = determine_locale();
	load_textdomain( 'kiss-miete', dirname( __DIR__ ) . '/languages/kiss-miete-' . substr( $locale, 0, 2 ) . '.mo', $locale );
}

/** Rolle "Vermietung" und das eine Recht km_manage. Läuft bei der Aktivierung und nach Updates. */
function km_install() {
	add_role( 'km_manager', 'Vermietung', array( 'read' => true, 'upload_files' => true, 'km_manage' => true ) );
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'km_manage' );
	}
	update_option( 'km_version', KM_VERSION );
}
add_action( 'admin_init', function () {
	if ( KM_VERSION !== get_option( 'km_version' ) ) {
		km_install();
	}
} );
add_filter( 'editable_roles', function ( $roles ) {
	if ( isset( $roles['km_manager'] ) ) {
		$roles['km_manager']['name'] = __( 'Rental manager', 'kiss-miete' );
	}
	return $roles;
} );
// WooCommerce sperrt sonst alle aus der Verwaltung aus, die keine Beiträge schreiben dürfen.
add_filter( 'woocommerce_prevent_admin_access', function ( $prevent ) {
	return current_user_can( 'km_manage' ) ? false : $prevent;
} );

function km_register_types() {
	$caps = array( 'read' => 'read' );
	foreach ( array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts', 'create_posts' ) as $cap ) {
		$caps[ $cap ] = 'km_manage';
	}
	register_post_type( 'km_object', array(
		'labels'          => array(
			'name'               => __( 'Rental', 'kiss-miete' ),
			'singular_name'      => __( 'Rental object', 'kiss-miete' ),
			'all_items'          => __( 'Objects', 'kiss-miete' ),
			'add_new'            => __( 'New object', 'kiss-miete' ),
			'add_new_item'       => __( 'New object', 'kiss-miete' ),
			'edit_item'          => __( 'Edit object', 'kiss-miete' ),
			'view_item'          => __( 'View object', 'kiss-miete' ),
			'search_items'       => __( 'Search objects', 'kiss-miete' ),
			'not_found'          => __( 'No objects yet.', 'kiss-miete' ),
			'not_found_in_trash' => __( 'No objects in the trash.', 'kiss-miete' ),
		),
		'public'          => true,
		'menu_icon'       => 'dashicons-admin-home',
		'menu_position'   => 21,
		'supports'        => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
		'rewrite'         => array( 'slug' => 'miete', 'with_front' => false ),
		'capability_type' => 'km_object',
		'capabilities'    => $caps,
		'map_meta_cap'    => true,
	) );
	register_post_type( 'km_booking', array(
		'labels'              => array(
			'name'               => __( 'Bookings', 'kiss-miete' ),
			'singular_name'      => __( 'Booking', 'kiss-miete' ),
			'add_new'            => __( 'New booking', 'kiss-miete' ),
			'add_new_item'       => __( 'New booking', 'kiss-miete' ),
			'edit_item'          => __( 'Edit booking', 'kiss-miete' ),
			'search_items'       => __( 'Search bookings', 'kiss-miete' ),
			'not_found'          => __( 'No bookings yet.', 'kiss-miete' ),
			'not_found_in_trash' => __( 'No bookings in the trash.', 'kiss-miete' ),
		),
		'public'              => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_menu'        => false, // Menü in pages.php, damit es auch für die Rolle funktioniert.
		'supports'            => false,
		'rewrite'             => false,
		'query_var'           => false,
		'capability_type'     => 'km_booking',
		'capabilities'        => $caps,
		'map_meta_cap'        => true,
	) );
}

/* ---------- Einstellungen ---------- */

function km_setting( $key ) {
	$settings = (array) get_option( 'km_settings', array() );
	$defaults = array(
		'landlord' => get_bloginfo( 'name' ),
		'email'    => get_option( 'admin_email' ),
		'currency' => 'CHF',
		'holidays' => array( 'new_year', 'jan2', 'good_friday', 'easter', 'easter_monday', 'ascension', 'whit_sunday', 'whit_monday', 'aug1', 'christmas', 'dec26', 'dec27_31' ),
		'own_days' => '',
		'months'   => 24,
	);
	return isset( $settings[ $key ] ) ? $settings[ $key ] : $defaults[ $key ];
}

/* ---------- Tage und Beträge ---------- */

/** Prüft ein Datum im Format JJJJ-MM-TT und gibt es zurück, sonst ''. */
/**
 * Räumt eingetippten Text auf: unsichtbare Zeichen weg, besondere Leerzeichen zu normalen, keine am Rand.
 * Ein Feld, das nur aus Leerzeichen besteht, ist danach leer.
 */
function km_tidy( $text, $multiline = false ) {
	$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
	$text = (string) preg_replace( '/[\x{AD}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2069}\x{2800}\x{3164}\x{FEFF}]/u', '', $text );
	return trim( (string) preg_replace( $multiline ? '/[^\S\n ]/u' : '/\s+/u', ' ', $text ) );
}

/** Mailadresse ohne Leerzeichen, oder ''. Eine falsche wird nie stillschweigend "korrigiert". */
function km_clean_email( $text ) {
	$email = str_replace( ' ', '', km_tidy( $text ) );
	return is_email( $email ) ? $email : '';
}

function km_clean_date( $date ) {
	if ( ! is_string( $date ) || ! preg_match( '/^([12]\d{3})-(\d\d)-(\d\d)$/D', $date, $m ) ) {
		return '';
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $date : '';
}

function km_add_days( $day, $days ) {
	return gmdate( 'Y-m-d', strtotime( $day . ' 00:00 UTC' ) + $days * 86400 );
}

/** Anzahl Tage, beide Enden mitgezählt. */
function km_count_days( $from, $to ) {
	return (int) round( ( strtotime( $to . ' UTC' ) - strtotime( $from . ' UTC' ) ) / 86400 ) + 1;
}

function km_format( $format, $day ) {
	return wp_date( $format, date_create( $day . ' 12:00', wp_timezone() )->getTimestamp() );
}

function km_date( $day ) {
	return km_format( _x( 'D, F j, Y', 'date format', 'kiss-miete' ), $day );
}

function km_period( $from, $to ) {
	return $from === $to ? km_date( $from ) : km_date( $from ) . ' – ' . km_date( $to );
}

/** "1'200.50" oder "1200,5" in Rappen; '' wenn es kein Betrag ist. */
function km_parse_money( $text ) {
	// Auch "CHF 1'200.-" und "120.–" verstehen.
	$text = preg_replace( '/^[a-z]{2,4}(?=\d)|(?<=\d)[.,]?[-–—]+$/iu', '', str_replace( array( "'", '’', ' ' ), '', km_tidy( $text ) ) );
	$text = str_replace( ',', '.', (string) $text );
	return preg_match( '/^\d{1,7}(\.\d{1,2})?$/D', $text ) ? (int) round( (float) $text * 100 ) : '';
}

/** Rappen als Zahl für Formularfelder und CSV. */
function km_plain_money( $cents ) {
	return '' === $cents || null === $cents ? '' : number_format( $cents / 100, 2, '.', '' );
}

function km_money( $cents ) {
	return km_setting( 'currency' ) . ' ' . number_format_i18n( $cents / 100, 2 );
}

/* ---------- Feiertage ---------- */

function km_easter( $year ) {
	$a = $year % 19;
	$b = intdiv( $year, 100 );
	$c = $year % 100;
	$d = ( 19 * $a + $b - intdiv( $b, 4 ) - intdiv( $b - intdiv( $b + 8, 25 ) + 1, 3 ) + 15 ) % 30;
	$e = ( 32 + 2 * ( $b % 4 ) + 2 * intdiv( $c, 4 ) - $d - $c % 4 ) % 7;
	$f = $d + $e - 7 * intdiv( $a + 11 * $d + 22 * $e, 451 ) + 114;
	return sprintf( '%04d-%02d-%02d', $year, intdiv( $f, 31 ), $f % 31 + 1 );
}

/** Alle bekannten Feiertage: Name und Tag, entweder "MM-TT" oder Abstand zu Ostern. */
function km_holiday_list() {
	return array(
		'new_year'      => array( __( 'New Year’s Day', 'kiss-miete' ), '01-01' ),
		'jan2'          => array( __( 'January 2', 'kiss-miete' ), '01-02' ),
		'epiphany'      => array( __( 'Epiphany', 'kiss-miete' ), '01-06' ),
		'good_friday'   => array( __( 'Good Friday', 'kiss-miete' ), -2 ),
		'easter'        => array( __( 'Easter Sunday', 'kiss-miete' ), 0 ),
		'easter_monday' => array( __( 'Easter Monday', 'kiss-miete' ), 1 ),
		'may1'          => array( __( 'May 1', 'kiss-miete' ), '05-01' ),
		'ascension'     => array( __( 'Ascension Day', 'kiss-miete' ), 39 ),
		'whit_sunday'   => array( __( 'Whit Sunday', 'kiss-miete' ), 49 ),
		'whit_monday'   => array( __( 'Whit Monday', 'kiss-miete' ), 50 ),
		'corpus'        => array( __( 'Corpus Christi', 'kiss-miete' ), 60 ),
		'aug1'          => array( __( 'August 1 (Switzerland)', 'kiss-miete' ), '08-01' ),
		'assumption'    => array( __( 'Assumption Day', 'kiss-miete' ), '08-15' ),
		'oct3'          => array( __( 'October 3 (Germany)', 'kiss-miete' ), '10-03' ),
		'oct26'         => array( __( 'October 26 (Austria)', 'kiss-miete' ), '10-26' ),
		'all_saints'    => array( __( 'All Saints’ Day', 'kiss-miete' ), '11-01' ),
		'immaculate'    => array( __( 'Immaculate Conception', 'kiss-miete' ), '12-08' ),
		'dec24'         => array( __( 'Christmas Eve', 'kiss-miete' ), '12-24' ),
		'christmas'     => array( __( 'Christmas Day', 'kiss-miete' ), '12-25' ),
		'dec26'         => array( __( 'December 26', 'kiss-miete' ), '12-26' ),
		'dec27_31'      => array( __( 'December 27 to 31', 'kiss-miete' ), '12-27 12-28 12-29 12-30 12-31' ),
	);
}

function km_is_holiday( $day ) {
	static $years = array();
	$year = (int) substr( $day, 0, 4 );
	if ( ! isset( $years[ $year ] ) ) {
		$days   = array();
		$easter = km_easter( $year );
		$list   = km_holiday_list();
		foreach ( (array) km_setting( 'holidays' ) as $key ) {
			if ( ! isset( $list[ $key ] ) ) {
				continue;
			}
			if ( is_int( $list[ $key ][1] ) ) {
				$days[ km_add_days( $easter, $list[ $key ][1] ) ] = true;
			} else {
				foreach ( explode( ' ', $list[ $key ][1] ) as $date ) {
					$days[ "$year-$date" ] = true;
				}
			}
		}
		foreach ( preg_split( '/\s+/', (string) km_setting( 'own_days' ), -1, PREG_SPLIT_NO_EMPTY ) as $date ) {
			$days[ 5 === strlen( $date ) ? "$year-$date" : $date ] = true;
		}
		$years[ $year ] = $days;
	}
	return isset( $years[ $year ][ $day ] );
}

/* ---------- Preise ---------- */

/** Preis eines Tages in Rappen, null = an diesem Tag nicht mietbar. */
function km_day_price( $object_id, $day ) {
	$prices = (array) get_post_meta( $object_id, '_km_prices', true );
	if ( isset( $prices['holiday'] ) && '' !== $prices['holiday'] && km_is_holiday( $day ) ) {
		return (int) $prices['holiday'];
	}
	$weekday = (int) gmdate( 'N', strtotime( $day . ' UTC' ) );
	return isset( $prices[ $weekday ] ) && '' !== $prices[ $weekday ] ? (int) $prices[ $weekday ] : null;
}

/** Summe aller Tage, null = mindestens ein Tag ist nicht mietbar. */
function km_total_price( $object_id, $from, $to, $discount = false ) {
	$total = 0;
	for ( $day = $from; $day <= $to; $day = km_add_days( $day, 1 ) ) {
		$price = km_day_price( $object_id, $day );
		if ( null === $price ) {
			return null;
		}
		$total += $price;
	}
	return $discount ? max( 0, $total - (int) get_post_meta( $object_id, '_km_discount', true ) ) : $total;
}

/** Zahlenfelder eines Objekts mit Vorgaben und Grenzen. */
function km_limit( $object_id, $key ) {
	$limits = array(
		'min_days' => array( 1, 1, 90 ),
		'max_days' => array( 1, 1, 90 ),
		'lead'     => array( 2, 0, 365 ),
		'months'   => array( 12, 1, 24 ),
		'cancel'   => array( 14, 0, 365 ),
	);
	$value  = get_post_meta( $object_id, '_km_' . $key, true );
	return min( $limits[ $key ][2], max( $limits[ $key ][1], '' === $value ? $limits[ $key ][0] : (int) $value ) );
}

function km_first_day( $object_id ) {
	return km_add_days( current_time( 'Y-m-d' ), km_limit( $object_id, 'lead' ) );
}

function km_last_day( $object_id ) {
	return gmdate( 'Y-m-t', strtotime( current_time( 'Y-m-01' ) . ' UTC +' . ( km_limit( $object_id, 'months' ) - 1 ) . ' months' ) );
}

/* ---------- Schlüsselübergabe ---------- */

/** Personen als Kennung => array( name, email, phone ). */
function km_keepers() {
	return (array) get_option( 'km_keepers', array() );
}

function km_week( $day ) {
	return gmdate( 'o-\WW', strtotime( $day . ' UTC' ) );
}

/** Zuständige Person für ein Objekt an einem Tag, oder null. */
function km_keeper( $object_id, $day ) {
	$who = (string) get_post_meta( $object_id, '_km_keeper', true );
	if ( 'plan' === $who ) {
		$plan = (array) get_option( 'km_plan', array() );
		$week = km_week( $day );
		$who  = isset( $plan[ $week ] ) ? $plan[ $week ] : '';
	}
	$keepers = km_keepers();
	return '' !== $who && isset( $keepers[ $who ] ) ? $keepers[ $who ] : null;
}

/* ---------- Vertrag ---------- */

function km_default_contract() {
	return implode( "\n\n", array(
		__( 'Rental agreement', 'kiss-miete' ),
		__( 'Landlord:', 'kiss-miete' ) . "\n{vermieter}",
		__( 'Tenant:', 'kiss-miete' ) . "\n{mieter}\n{adresse}",
		__( 'Object:', 'kiss-miete' ) . " {objekt}\n" . __( 'Rental period:', 'kiss-miete' ) . " {zeitraum}\n" . __( 'Handover and return:', 'kiss-miete' ) . " {zeiten}\n" . __( 'Price:', 'kiss-miete' ) . " {preis}\n" . __( 'Deposit:', 'kiss-miete' ) . ' {kaution}',
		__( '1. The contract is concluded when the landlord confirms the request.', 'kiss-miete' ),
		__( '2. The tenant treats the object with care and returns it complete, clean and on time.', 'kiss-miete' ),
		__( '3. The tenant is liable for damage and loss during the rental period and reports them without delay.', 'kiss-miete' ),
		__( '4. The object may not be passed on to third parties.', 'kiss-miete' ),
	) );
}

/** Platzhalter füllen. Ohne Buchung bleiben Lücken. Ergebnis ist reiner Text. */
function km_fill_contract( $text, $object_id, $booking = null ) {
	$deposit = (int) get_post_meta( $object_id, '_km_deposit', true );
	$blank   = '…………';
	return strtr( $text, array(
		'{vermieter}' => km_setting( 'landlord' ),
		'{objekt}'    => get_post_field( 'post_title', $object_id, 'raw' ),
		'{zeiten}'    => get_post_meta( $object_id, '_km_times', true ) ?: '–',
		'{kaution}'   => $deposit ? km_money( $deposit ) : '–',
		'{mieter}'    => $booking ? $booking['name'] : $blank,
		'{adresse}'   => $booking ? $booking['address'] : $blank,
		'{zeitraum}'  => $booking ? km_period( $booking['from'], $booking['to'] ) : $blank,
		'{preis}'     => $booking ? km_money( $booking['price'] ) : $blank,
	) );
}
