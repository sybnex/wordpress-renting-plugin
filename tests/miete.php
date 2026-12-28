<?php
/** Prüft Feiertage, Preise und Beträge, ohne WordPress: php tests/miete.php */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
$meta = array();
function add_action() {}
function add_filter() {}
function __( $text ) {
	return $text;
}
function get_option( $name, $default = '' ) {
	return 'km_settings' === $name ? array( 'holidays' => array( 'new_year', 'jan2', 'good_friday', 'easter', 'easter_monday', 'ascension', 'whit_sunday', 'whit_monday', 'aug1', 'christmas', 'dec26', 'dec27_31' ), 'own_days' => "12-06\n2027-05-08" ) : $default;
}
function is_email( $email ) {
	return filter_var( $email, FILTER_VALIDATE_EMAIL );
}
function get_bloginfo() {
	return '';
}
function get_post_meta( $id, $key ) {
	global $meta;
	return isset( $meta[ $key ] ) ? $meta[ $key ] : '';
}
require __DIR__ . '/../inc/data.php';

$count  = 0;
$errors = 0;
function check( $name, $got, $expected ) {
	global $count, $errors;
	$count++;
	if ( $got !== $expected ) {
		$errors++;
		echo "FEHLER: $name\n  erwartet: ", var_export( $expected, true ), "\n  erhalten: ", var_export( $got, true ), "\n";
	}
}

foreach ( array( '2024-03-31', '2025-04-20', '2026-04-05', '2027-03-28', '2028-04-16', '2038-04-25', '2049-04-18' ) as $easter ) {
	check( "Ostern $easter", km_easter( (int) $easter ), $easter );
}
foreach ( array( '2027-01-01', '2027-01-02', '2027-03-26', '2027-03-29', '2027-05-06', '2027-05-17', '2027-08-01', '2027-12-29', '2028-12-06', '2027-05-08' ) as $day ) {
	check( "Feiertag $day", km_is_holiday( $day ), true );
}
foreach ( array( '2027-01-03', '2027-05-01', '2027-12-24', '2028-05-08', '2027-05-27' ) as $day ) {
	check( "kein Feiertag $day", km_is_holiday( $day ), false );
}

$meta = array( '_km_prices' => array( 1 => 12000, 2 => 12000, 3 => 12000, 4 => 12000, 5 => 20000, 6 => 20000, 7 => 20000, 'holiday' => 22000 ), '_km_discount' => 3000 );
check( 'Donnerstag', km_day_price( 1, '2027-01-14' ), 12000 );
check( 'Freitag', km_day_price( 1, '2027-01-15' ), 20000 );
check( 'Feiertag', km_day_price( 1, '2027-03-29' ), 22000 );
check( 'Do bis Sa', km_total_price( 1, '2027-01-14', '2027-01-16' ), 52000 );
check( 'mit Rabatt', km_total_price( 1, '2027-01-14', '2027-01-14', true ), 9000 );
$meta['_km_discount'] = 99900;
check( 'Rabatt nie unter 0', km_total_price( 1, '2027-01-14', '2027-01-14', true ), 0 );
$meta = array( '_km_prices' => array( 1 => 0, 2 => 1500, 7 => '', 'holiday' => '' ) );
check( 'kostenlos', km_day_price( 1, '2027-01-11' ), 0 );
check( 'nicht mietbar', km_day_price( 1, '2027-01-10' ), null );
check( 'Zeitraum mit gesperrtem Tag', km_total_price( 1, '2027-01-11', '2027-01-13' ), null );
check( 'Feiertag ohne eigenen Preis', km_day_price( 1, '2027-03-29' ), 0 );

foreach ( array( "1'200.50" => 120050, '120' => 12000, '0' => 0, '12,5' => 1250, '' => '', '-5' => '', 'abc' => '', '1.234' => '', '19.99' => 1999, "CHF 1'200.-" => 120000, '120.–' => 12000, "\u{A0}85 " => 8500, '   ' => '', 'CHF' => '' ) as $text => $cents ) {
	check( "Betrag \"$text\"", km_parse_money( $text ), $cents );
}
check( 'nur Leerzeichen', km_tidy( " \t\u{A0}\u{3000}\u{200B}\u{2800} " ), '' );
check( 'Ränder und doppelte', km_tidy( "\u{A0} Anna \u{2009}  Meier\n" ), 'Anna Meier' );
check( 'mehrzeilig', km_tidy( " a\r\n\r\nb\u{A0}c  \n ", true ), "a\n\nb c" );
check( 'gedrehte Schrift', km_tidy( "ab\u{202E}cd" ), 'abcd' );
check( 'Mail mit Leerzeichen', km_clean_email( " anna @example.org\u{A0}" ), 'anna@example.org' );
check( 'Mail mit Zeilenumbruch', km_clean_email( "a@b.ch\nBcc: x@y.ch" ), '' );
check( 'Anzahl Tage', km_count_days( '2027-03-27', '2027-03-29' ), 3 );
check( 'Woche über den Jahreswechsel', km_week( '2027-01-01' ), '2026-W53' );
echo "$count Prüfungen, $errors Fehler\n";
exit( $errors ? 1 : 0 );
