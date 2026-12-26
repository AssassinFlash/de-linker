<?php
/**
 * Layout for one turn of a Genie conversation email.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Genie;

/**
 * Keep the original transcript intact for the delivery check. Only the
 * catalogue supplies links. A matching reference in the answer needs no URL.
 */
final class ConversationDisplay {
	/**
	 * Group a card's display line with its link only when both are unique.
	 *
	 * @param string                                            $role     Author of this turn.
	 * @param string                                            $content  Original message.
	 * @param list<array{title:string,model:string,url:string}> $products Published cards for this turn.
	 * @return array{content:string,products:list<array{title:string,model:string,url:string,detail?:string}>}
	 */
	public static function turn( string $role, string $content, array $products ): array {
		if ( 'assistant' !== $role || array() === $products ) {
			return array(
				'content'  => $content,
				'products' => $products,
			);
		}

		$references = array();
		$models     = array();
		foreach ( $products as $product ) {
			$model = $product['model'];
			if ( '' === $model || '' === $product['url'] ) {
				continue;
			}
			$references[ '[' . $model . '](' . $product['url'] . ')' ] = $model;
			$models[ $model ] = ( $models[ $model ] ?? 0 ) + 1;
		}

		$lines   = explode( "\n", strtr( $content, $references ) );
		$details = array();
		foreach ( $lines as $number => $line ) {
			// ChatMessages::mail appends model, SKU and any visible specifications.
			$pair = explode( ' · ', $line, 2 );
			if ( isset( $pair[1], $models[ $pair[0] ] ) && str_starts_with( $pair[1], 'DLK-' ) ) {
				$details[ $pair[0] ][ $number ] = $pair[1];
			}
		}
		foreach ( $products as $index => $product ) {
			$model = $product['model'];
			$rows  = $details[ $model ] ?? array();
			if ( 1 === count( $rows ) && 1 === $models[ $model ] ) {
				$number                       = array_key_first( $rows );
				$products[ $index ]['detail'] = $rows[ $number ];
				unset( $lines[ $number ] );
			}
		}

		return array(
			'content'  => implode( "\n", $lines ),
			'products' => $products,
		);
	}
}
