<?php
/** Inspect PSR-4 references without loading any plugin code. */

/** Recognise direct wpdb calls and the landing endpoint's local table variable. */
function landing_inserts( array $tokens ): int {
	$code = '';
	foreach ( $tokens as $token ) {
		if ( ! is_array( $token ) ) {
			$code .= $token;
		} elseif ( T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
			$code .= 'linker_lp_inquiries' === substr( $token[1], 1, -1 ) ? '@landing' : '@literal';
		} elseif ( ! in_array( $token[0], array( T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) {
			$code .= $token[1];
		}
	}
	$table = '(?:\$wpdb->prefix\.)?@landing';
	preg_match_all( '/(\$\w+)=' . $table . ';/', $code, $assignments );
	foreach ( array_unique( $assignments[1] ) as $name ) {
		$table .= '|' . preg_quote( $name, '/' );
	}
	return preg_match_all( '/\$wpdb->(?:insert|replace)\((?:' . $table . '),/i', $code );
}

function imports( string $text ): array {
	$tokens = array_values(
		array_filter(
			token_get_all( $text ),
			static fn( $item ) => ! is_array( $item ) || ! in_array( $item[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
		)
	);
	$namespace = '';
	$targets   = array();
	foreach ( $tokens as $i => $token ) {
		if ( ! is_array( $token ) ) {
			continue;
		}
		[ $kind, $name ] = $token;
		$before          = $tokens[ $i - 1 ][0] ?? '';
		$after           = $tokens[ $i + 1 ][0] ?? '';
		if ( T_NAMESPACE === $before ) {
			$namespace = $name . '\\';
		} elseif ( T_NAME_FULLY_QUALIFIED === $kind || ( T_USE === $before && T_NAME_QUALIFIED === $kind ) ) {
			$targets[] = ltrim( $name, '\\' );
		} elseif ( in_array( $kind, array( T_STRING, T_NAME_QUALIFIED ), true )
			&& ( T_DOUBLE_COLON === $after || in_array( $before, array( T_NEW, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF ), true ) ) ) {
			$targets[] = $namespace . $name;
		}
	}
	return array(
		'targets' => array_values( array_unique( $targets ) ),
		'inserts' => str_contains( $text, 'linker_lp_inquiries' ) ? landing_inserts( $tokens ) : 0,
	);
}

$files = json_decode( stream_get_contents( STDIN ), true, 512, JSON_THROW_ON_ERROR );
foreach ( $files as $path => $text ) {
	$files[ $path ] = imports( $text );
}
echo json_encode( $files, JSON_THROW_ON_ERROR );
