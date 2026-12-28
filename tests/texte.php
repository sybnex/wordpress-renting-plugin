<?php
/** Prüft, ob jeder Text in jeder Sprache übersetzt ist: php tests/texte.php */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
$used = array();
foreach ( array_merge( glob( __DIR__ . '/../inc/*.php' ), array( __DIR__ . '/../kiss-miete.php' ) ) as $file ) {
	$code = file_get_contents( $file );
	preg_match_all( "/\\b(?:__|esc_html__|esc_attr__|esc_html_e|esc_attr_e)\\( '((?:[^'\\\\]|\\\\.)*)', 'kiss-miete' \\)/", $code, $plain );
	preg_match_all( "/\\b_x\\( '([^']*)', '([^']*)', 'kiss-miete' \\)/", $code, $context, PREG_SET_ORDER );
	foreach ( $plain[1] as $text ) {
		$used[] = stripslashes( $text );
	}
	foreach ( $context as $match ) {
		$used[] = $match[2] . "\4" . $match[1];
	}
	if ( preg_match( '/^ \* Description: +(.+)$/m', $code, $match ) ) {
		$used[] = $match[1];
	}
	if ( substr_count( $code, "'kiss-miete' )" ) !== count( $plain[1] ) + count( $context ) ) {
		exit( basename( $file ) . ": Ein Text ist anders geschrieben als erwartet und wird nicht geprüft.\n" );
	}
}
$used   = array_unique( $used );
$errors = 0;
foreach ( glob( __DIR__ . '/../languages/*.l10n.php' ) as $file ) {
	$messages = ( require $file )['messages'];
	$problems = array();
	foreach ( array_diff( $used, array_keys( $messages ) ) as $text ) {
		$problems[] = "fehlt: $text";
	}
	foreach ( array_diff( array_keys( $messages ), $used ) as $text ) {
		$problems[] = "nicht mehr gebraucht: $text";
	}
	foreach ( $messages as $text => $translation ) {
		if ( '' === $translation || preg_match_all( '/%(\d\$)?[sd]/', $text ) !== preg_match_all( '/%(\d\$)?[sd]/', $translation ) ) {
			$problems[] = "leer oder %s falsch: $text";
		}
	}
	echo basename( $file ), ': ', count( $messages ), ' Texte, ', count( $problems ), " Fehler\n";
	foreach ( $problems as $problem ) {
		echo '  ', str_replace( "\4", ' | ', $problem ), "\n";
	}
	$errors += count( $problems );
}
exit( $errors || ! $used ? 1 : 0 );
