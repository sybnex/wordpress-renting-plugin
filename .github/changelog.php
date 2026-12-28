<?php
/**
 * Reads CHANGELOG.md. The newest entry has to be the version given.
 *   php changelog.php json <version> <requires> <requires_php>   prints update.json
 *   php changelog.php notes <version>                            prints the text of the release
 */
$changes = array();
foreach ( file( __DIR__ . '/../CHANGELOG.md', FILE_IGNORE_NEW_LINES ) as $line ) {
	if ( preg_match( '/^## (\d+\.\d+\.\d+) – (\d{4}-\d\d-\d\d)$/u', $line, $match ) ) {
		$changes[] = array( 'version' => $match[1], 'date' => $match[2], 'items' => array() );
	} elseif ( $changes && 0 === strpos( $line, '- ' ) ) {
		$changes[ count( $changes ) - 1 ]['items'][] = substr( $line, 2 );
	}
}
if ( ! $changes || $argv[2] !== $changes[0]['version'] || ! $changes[0]['items'] ) {
	echo "::error::CHANGELOG.md needs an entry for $argv[2] at the top\n";
	exit( 1 );
}
if ( 'notes' === $argv[1] ) {
	echo '- ', implode( "\n- ", $changes[0]['items'] ), "\n";
} else {
	echo json_encode(
		array( 'version' => $argv[2], 'requires' => $argv[3], 'requires_php' => $argv[4], 'changes' => array_slice( $changes, 0, 20 ) ),
		JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
	), "\n";
}
