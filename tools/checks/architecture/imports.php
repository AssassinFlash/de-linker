<?php
/** Inspect PSR-4 references without loading any plugin code. */

/** Match a literal table name, optionally prefixed by this installation's wpdb. */
function landing_table( array $parts, int $at, string $end ): bool {
	if ( array_slice( $parts, $at, 4 ) === array( '$wpdb', '->', 'prefix', '.' ) ) {
		$at += 4;
	}
	return in_array( $parts[ $at ] ?? '', array( "'linker_lp_inquiries'", '"linker_lp_inquiries"' ), true )
		&& $end === ( $parts[ $at + 1 ] ?? '' );
}

/** Follow simple assignments in order, with separate function and closure locals. */
function landing_inserts( array $tokens ): int {
	$parts   = array_map( static fn( $t ) => is_string( $t ) ? $t : $t[1], $tokens );
	$tables  = array();
	$parents = array();
	$locals  = null;
	$depth   = 0;
	$writes  = 0;
	foreach ( $tokens as $i => $token ) {
		$kind = is_array( $token ) ? $token[0] : null;
		if ( T_FUNCTION === $kind ) {
			$locals = array();
		} elseif ( T_USE === $kind && null !== $locals ) {
			// The production transaction explicitly captures the outer $table.
			for ( $j = $i + 1; isset( $parts[ $j ] ) && ')' !== $parts[ $j ]; ++$j ) {
				if ( ! empty( $tables[ $parts[ $j ] ] ) ) {
					$locals[ $parts[ $j ] ] = true;
				}
			}
		} elseif ( '{' === $token || T_CURLY_OPEN === $kind || T_DOLLAR_OPEN_CURLY_BRACES === $kind ) {
			++$depth;
			if ( null !== $locals ) {
				$parents[ $depth ] = $tables;
				$tables            = $locals;
				$locals            = null;
			}
		} elseif ( '}' === $token ) {
			if ( isset( $parents[ $depth ] ) ) {
				$tables = $parents[ $depth ];
				unset( $parents[ $depth ] );
			}
			--$depth;
		} elseif ( ';' === $token ) {
			$locals = null;
		} elseif ( T_VARIABLE === $kind && null === $locals ) {
			$var = $parts[ $i ];
			if ( '=' === ( $parts[ $i + 1 ] ?? '' ) ) {
				$tables[ $var ] = landing_table( $parts, $i + 2, ';' );
			}
			if ( '$wpdb' !== $var || '->' !== ( $parts[ $i + 1 ] ?? '' )
				|| ! in_array( strtolower( $parts[ $i + 2 ] ?? '' ), array( 'insert', 'replace' ), true )
				|| '(' !== ( $parts[ $i + 3 ] ?? '' ) ) {
				continue;
			}
			$arg = $parts[ $i + 4 ] ?? '';
			if ( landing_table( $parts, $i + 4, ',' ) || ( ! empty( $tables[ $arg ] ) && ',' === ( $parts[ $i + 5 ] ?? '' ) ) ) {
				++$writes;
			}
		}
	}
	return $writes;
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
			&& ( T_DOUBLE_COLON === $after || T_VARIABLE === $after
				|| in_array( $before, array( T_NEW, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF ), true )
				|| ( in_array( $before, array( ':', '?', '|', '&' ), true )
					&& in_array( $after, array( '{', ';', '|', '&', T_ELLIPSIS ), true ) ) ) ) {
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
