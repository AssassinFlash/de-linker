<?php
/**
 * Product downloads from one current publication read.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

/** Both the register and the product template consume the same document fields. */
interface DownloadReader {
	/**
	 * List this product's published files in the reader's language order.
	 *
	 * @param int                 $product_id Product ID.
	 * @param array<string,mixed> $manifest Current authority assembly.
	 * @return list<array{title:string,url:string,type:string,role:string,language:string}>
	 */
	public function downloads( int $product_id, array $manifest ): array;
}
