<?php
/**
 * The product archive's filter rail.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Products\ProductSearch;
use Linker\Commerce\Products\SelectionFactSet;
use Linker\Commerce\Products\SelectionFacts;

/**
 * The facets of the product category pages and the shop page, and the
 * filtering and sorting they ask for (docs/specs/12-site-chrome.md item 5).
 * Both the counts and the filtering derive from the selection facts — the
 * one reader of what a product is (#7) — so the configurator and Genie
 * select by the same numbers the visitor filters by.
 *
 * The visitor's request states the facets as the old filter's addresses
 * did (application, brand, phase, power, kw_min, kw_max, kwh_min, kwh_max,
 * sort), so an indexed link keeps working.
 *
 * The query names are a routing contract, not page copy: the rail prints the
 * German labels (Anwendung, Marke, Leistung) on a German page and the same
 * contract keys in every language, which is what WordPress and Polylang do
 * with query arguments (they translate paths, never argument names) and what
 * the addresses this archive inherited already say. A German visitor can
 * still arrive with the German name for Application written into a link, a
 * bookmark or a share; that name is accepted and the address is corrected to
 * the contract key, so a facet is never silently dropped
 * (docs/acceptance/2026-10-22/full-site/product-archive-states-20261111.json,
 * followups.i18n_query_param_mismatch: `?anwendung=home` yielded applied 0
 * and the unfiltered list).
 */
final class ProductFilters {

	/**
	 * Ordered IDs for each archive query.
	 *
	 * @var array<string,int[]>
	 */
	private array $archives = array();

	/**
	 * Models in the current family index.
	 *
	 * @var int[]
	 */
	private array $family_ids = array();

	/**
	 * The complete archive family index.
	 *
	 * @var ProductFamilies|null
	 */
	private ?ProductFamilies $families = null;

	/**
	 * Language and source revision of the family index.
	 *
	 * @var string
	 */
	private string $family_context = '';

	/**
	 * Share Woo's price rule when sorting recommended products.
	 *
	 * @param CommerceState $state Visitor price visibility.
	 */
	public function __construct( private readonly CommerceState $state = new CommerceState() ) {}

	/**
	 * Reuse the complete family index for counts and filtered grid rows.
	 *
	 * @param int[] $ids All models in the archive.
	 */
	public function families( array $ids ): ProductFamilies {
		$context = Materials::cache_revision() . ':' . ProductLanguage::locale();
		if ( null === $this->families || $this->family_ids !== $ids || $this->family_context !== $context ) {
			$this->families       = new ProductFamilies( $ids );
			$this->family_ids     = $ids;
			$this->family_context = $context;
		}
		return $this->families;
	}

	/**
	 * Request names accepted beside the contract keys, mapped to the key the
	 * rail prints. Only the names attested in a customer-visible address are
	 * here; a facet the map does not name is not a facet.
	 */
	private const QUERY_ALIASES = array( 'anwendung' => 'application' );

	/**
	 * The power buckets, as the old filter's addresses named them: low up
	 * to 6 kW, mid 6 to 15, high 15 to 30, top over 30.
	 */
	private const POWER_BUCKETS = array(
		'low'  => array( null, 6.0 ),
		'mid'  => array( 6.0, 15.0 ),
		'high' => array( 15.0, 30.0 ),
		'top'  => array( 30.0, null ),
	);

	/**
	 * The sorts the old results strip offered, minus the one that has no
	 * source anymore: `efficiency` read the old registry; the selection
	 * facts carry no efficiency (#7), so the option waits for a fact that
	 * states one.
	 */
	private const SORTS = array( 'recommended', 'newest', 'name', 'power-desc', 'power-asc' );

	/**
	 * Adds the plugin's hooks.
	 */
	public function register(): void {
		// Before the family paging normalization, so the corrected address is
		// the one that rule sees (and only one redirect answers a request).
		add_action( 'template_redirect', array( $this, 'normalize_query' ), 0 );
		add_action( 'pre_get_posts', array( $this, 'filter' ), 99 );
	}

	/**
	 * The request's query with the accepted German names folded into the
	 * contract keys the rail prints. A contract key already in the request
	 * wins; a name whose value is not a scalar carries no facet and is
	 * dropped; every other parameter keeps its value.
	 *
	 * @param array<string, mixed> $query Unslashed request query.
	 * @return array<string, mixed>
	 */
	public static function canonical_query( array $query ): array {
		$canonical = array();
		foreach ( $query as $name => $value ) {
			$key = self::QUERY_ALIASES[ $name ] ?? $name;
			if ( $key !== $name && ! \is_scalar( $value ) ) {
				continue;
			}
			if ( $key !== $name && \array_key_exists( $key, $query ) ) {
				continue;
			}
			$canonical[ $key ] = $value;
		}
		return $canonical;
	}

	/**
	 * Sends a product archive request that names a facet in German to the
	 * address the rail prints, keeping every other parameter, so the
	 * visitor's address, its hreflang alternates and any share of it carry
	 * the contract key only.
	 */
	public function normalize_query(): void {
		if ( ! $this->is_product_archive_request() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the filter rail is a plain GET navigation, like the addresses it keeps.
		$query     = wp_unslash( $_GET );
		$requested = \function_exists( 'pll_get_requested_url' ) ? (string) pll_get_requested_url() : '';
		$target    = $this->normalized_target( $requested, $query );
		if ( '' !== $target && wp_safe_redirect( $target, 301 ) ) {
			exit;
		}
	}

	/**
	 * The request's own address with every German facet name replaced by its
	 * contract key, or '' when the request names none of them.
	 *
	 * An alias is always dropped, so the visible address carries the contract
	 * vocabulary only; its value is re-added under the contract key when the
	 * request does not carry that key itself (an address with both keeps the
	 * key's value, which is the one the rail applied). An alias whose value is
	 * not a facet (`?anwendung[]=home`, `?anwendung=`) is dropped without a
	 * replacement.
	 *
	 * @param string               $requested The requested URL.
	 * @param array<string, mixed> $query     Unslashed request query.
	 */
	public function normalized_target( string $requested, array $query ): string {
		if ( '' === $requested ) {
			return '';
		}
		$aliased = array_intersect_key( self::QUERY_ALIASES, $query );
		if ( array() === $aliased ) {
			return '';
		}
		$canonical = self::canonical_query( $query );
		$folded    = array();
		foreach ( $aliased as $key ) {
			$value = $canonical[ $key ] ?? null;
			if ( \array_key_exists( $key, $query ) || ! \is_scalar( $value ) ) {
				continue;
			}
			$value = self::facet_value( (string) $value );
			if ( '' !== $value ) {
				$folded[ $key ] = $value;
			}
		}
		$target = (string) remove_query_arg( array_keys( self::QUERY_ALIASES ), $requested );
		foreach ( $folded as $key => $value ) {
			$target = (string) add_query_arg( $key, rawurlencode( $value ), $target );
		}
		return $target;
	}

	/**
	 * Keep each distinct selection when normalizing a comma-separated facet.
	 *
	 * @param string $value Incoming facet value.
	 */
	private static function facet_value( string $value ): string {
		$values = array_map( 'sanitize_key', explode( ',', $value ) );
		return implode( ',', array_unique( array_diff( $values, array( '' ) ) ) );
	}

	/**
	 * Whether this request is the shop or a product taxonomy's main page —
	 * the surfaces the rail belongs to.
	 */
	private function is_product_archive_request(): bool {
		$method = (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared only to fixed method names.
		if ( is_admin() || wp_doing_ajax() || ( \defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! \in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return false;
		}
		return \function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) && is_main_query() && ! is_search() && ! is_404();
	}

	/**
	 * Narrows and orders the product archive's query to the products the
	 * request's facets select.
	 *
	 * @param \WP_Query $query The running query.
	 */
	public function filter( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( ! $query->is_post_type_archive( 'product' ) && ! $query->is_tax( get_object_taxonomies( 'product', 'names' ) ) ) {
			return;
		}
		if ( (int) $query->get( 'paged' ) > 1 && ! $query->is_feed() ) {
			// The LC grid pages families independently. Keep a first-page native
			// query for the archive identity, including Polylang's head links.
			$query->set( 'offset', 0 );
			$query->is_paged = false;
		}
		if ( $query->is_tax( 'product_brand' ) ) {
			// Keep the native queried term for the route, LC and canonical URL.
			// Product membership follows Woo's pa_brand, as the shop facet does;
			// the independent product_brand relation can omit current models.
			$brand = $query->get_queried_object();
			if ( $brand instanceof \WP_Term ) {
				$query->set( 'product_brand', '' );
				if ( 'product_brand' === $query->get( 'taxonomy' ) ) {
					$query->set( 'taxonomy', '' );
					$query->set( 'term', '' );
				}
				$query->set( 'pa_brand', $brand->slug );
			}
		}
		$selected = $this->requested();
		$sort     = $this->requested_sort();
		if ( array() === $selected && 'recommended' === $sort ) {
			return;
		}
		$matching = $this->matching( $this->archive_product_ids( $query ), $selected );
		// The empty set is a real answer ("no product matches"): an empty
		// result, not the unfiltered archive, must show.
		$query->set( 'post__in', array() === $matching ? array( 0 ) : $this->ordered( $matching, $sort ) );
		$query->set( 'posts_per_page', -1 );
		if ( 'power-desc' === $sort || 'power-asc' === $sort ) {
			$query->set( 'orderby', 'post__in' );
		}
	}

	/**
	 * The facets the request states, and the search box's `q`.
	 *
	 * The request is read through {@see canonical_query()}: a facet named in
	 * German answers the same as its contract key, so the count, the chips,
	 * the rail's active states, the sort form's hidden inputs and the paging
	 * all describe one selection.
	 *
	 * @return array{application?: string, brand?: string, phase?: string, power?: string, kw_min?: float, kw_max?: float, kwh_min?: float, kwh_max?: float, q?: string} The selected facet values.
	 */
	public function requested(): array {
		$selected = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the filter rail is a plain GET navigation, like the addresses it keeps.
		$get = self::canonical_query( wp_unslash( $_GET ) );
		foreach ( array( 'application', 'brand', 'phase', 'power' ) as $facet ) {
			$value = isset( $get[ $facet ] ) && \is_scalar( $get[ $facet ] ) ? self::facet_value( (string) $get[ $facet ] ) : '';
			if ( '' !== $value ) {
				$selected[ $facet ] = $value;
			}
		}
		foreach ( array( 'kw_min', 'kw_max', 'kwh_min', 'kwh_max' ) as $bound ) {
			$value = isset( $get[ $bound ] ) && \is_scalar( $get[ $bound ] ) ? (float) str_replace( ',', '.', (string) $get[ $bound ] ) : 0.0;
			if ( \is_finite( $value ) && $value > 0.0 ) {
				$selected[ $bound ] = $value;
			}
		}
		$q = isset( $get['q'] ) && \is_scalar( $get['q'] ) ? sanitize_text_field( (string) $get['q'] ) : '';
		if ( '' !== $q ) {
			$selected['q'] = $q;
		}
		return $selected;
	}

	/**
	 * The sort the request asks for, `recommended` when it names none.
	 *
	 * @return value-of<self::SORTS>
	 */
	public function requested_sort(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the sort select is a plain GET navigation.
		$sort = isset( $_GET['sort'] ) && \is_scalar( $_GET['sort'] ) ? sanitize_key( (string) wp_unslash( $_GET['sort'] ) ) : 'recommended';
		return \in_array( $sort, self::SORTS, true ) ? $sort : 'recommended';
	}

	/**
	 * Which of the archive's products a facet selection keeps.
	 *
	 * @param int[]                       $product_ids The archive's products, before the facets.
	 * @param array<string, string|float> $selected    The selected facet values.
	 * @return int[] The product IDs that match every selected facet.
	 */
	public function matching( array $product_ids, array $selected ): array {
		$matching = array();
		foreach ( $product_ids as $product_id ) {
			$facts = SelectionFacts::for_product( (int) $product_id );
			if ( $this->matches( (int) $product_id, $facts, $selected ) ) {
				$matching[] = (int) $product_id;
			}
		}
		return $matching;
	}

	/**
	 * Whether one product's facts answer a facet selection.
	 *
	 * @param int                         $product_id The product.
	 * @param SelectionFactSet            $facts      The product's facts.
	 * @param array<string, string|float> $selected   The selected facet values.
	 * @param array<string,true>|null     $brands     Preloaded brand slugs and names.
	 */
	private function matches( int $product_id, SelectionFactSet $facts, array $selected, ?array $brands = null ): bool {
		if ( isset( $selected['q'] ) ) {
			$product = wc_get_product( $product_id );
			// The search box's rule, one implementation for the archive and
			// the instant lookup (ProductSearch, ticket #68).
			if ( ! $product instanceof \WC_Product || ! ProductSearch::matches( $product, (string) $selected['q'], $facts ) ) {
				return false;
			}
		}
		if ( isset( $selected['application'] ) && ! in_array( $facts->application, explode( ',', (string) $selected['application'] ), true ) ) {
			return false;
		}
		if ( isset( $selected['brand'] ) ) {
			$values = explode( ',', (string) $selected['brand'] );
			$found  = null === $brands ? has_term( $values, 'pa_brand', $product_id ) : array_intersect_key( $brands, array_flip( $values ) );
			if ( ! $found ) {
				return false;
			}
		}
		if ( isset( $selected['phase'] ) && ! in_array( (string) $facts->phase, explode( ',', (string) $selected['phase'] ), true ) ) {
			return false;
		}
		if ( isset( $selected['power'] ) ) {
			$buckets = array_intersect_key( self::POWER_BUCKETS, array_flip( explode( ',', (string) $selected['power'] ) ) );
			if ( ! \is_float( $facts->ac_power_kw ) || ! array_filter( $buckets, fn( array $range ): bool => $this->in_bucket( $facts->ac_power_kw, $range ) ) ) {
				return false;
			}
		}
		if ( isset( $selected['kw_min'], $selected['kw_max'] ) && $selected['kw_min'] > $selected['kw_max'] ) {
			return false;
		}
		foreach ( array( 'kw_min', 'kw_max' ) as $bound ) {
			if ( isset( $selected[ $bound ] ) ) {
				if ( ! \is_float( $facts->ac_power_kw ) ) {
					return false;
				}
				if ( 'kw_min' === $bound && $facts->ac_power_kw < (float) $selected[ $bound ] ) {
					return false;
				}
				if ( 'kw_max' === $bound && $facts->ac_power_kw > (float) $selected[ $bound ] ) {
					return false;
				}
			}
		}
		if ( isset( $selected['kwh_min'], $selected['kwh_max'] ) && $selected['kwh_min'] > $selected['kwh_max'] ) {
			return false;
		}
		foreach ( array( 'kwh_min', 'kwh_max' ) as $bound ) {
			if ( isset( $selected[ $bound ] ) ) {
				$energy = \is_float( $facts->usable_kwh ) ? $facts->usable_kwh : $facts->nominal_kwh;
				if ( ! \is_float( $energy ) ) {
					return false;
				}
				if ( 'kwh_min' === $bound && $energy < (float) $selected[ $bound ] ) {
					return false;
				}
				if ( 'kwh_max' === $bound && $energy > (float) $selected[ $bound ] ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Whether a power sits in a bucket. A range holds the values from its
	 * floor (exclusive) to its ceiling (inclusive): 6 kW is mid, not low.
	 *
	 * @param float                 $power The power in kW.
	 * @param array<int,float|null> $bucket The bucket's floor and ceiling, null for open.
	 */
	private function in_bucket( float $power, array $bucket ): bool {
		$floor   = $bucket[0];
		$ceiling = $bucket[1];
		if ( null !== $floor && $power <= $floor ) {
			return false;
		}
		if ( null !== $ceiling && $power > $ceiling ) {
			return false;
		}
		return true;
	}

	/**
	 * The product IDs in the order a sort asks for. The power sorts order
	 * by the facts' AC power; "Name A-Z" orders by the product's title,
	 * case-insensitively (the live shop's own order under sort=name reads
	 * GW10K-EHA…, GW10K-ETA…, GW125/261…, GW20K-ETA… — plain character
	 * order, not natural-number order: 2026-10-12 capture of
	 * /products/?brand=goodwe&sort=name); the rest keep the archive's own
	 * order (menu order, then title), which WordPress applies when no facet
	 * has narrowed the query.
	 *
	 * @param int[]  $product_ids The matching products.
	 * @param string $sort        One of self::SORTS.
	 * @return int[] The ordered IDs.
	 */
	public function ordered( array $product_ids, string $sort ): array {
		if ( 'name' === $sort ) {
			$titles = array();
			foreach ( $product_ids as $product_id ) {
				$titles[ (int) $product_id ] = (string) get_the_title( (int) $product_id );
			}
			uksort(
				$titles,
				static fn( int $a, int $b ): int => strcasecmp( $titles[ $a ], $titles[ $b ] )
			);
			return array_map( 'intval', array_keys( $titles ) );
		}
		if ( 'power-desc' !== $sort && 'power-asc' !== $sort ) {
			return $product_ids;
		}
		$powers = array();
		foreach ( $product_ids as $product_id ) {
			$facts                 = SelectionFacts::for_product( (int) $product_id );
			$powers[ $product_id ] = \is_float( $facts->ac_power_kw ) ? $facts->ac_power_kw : -1.0;
		}
		if ( 'power-asc' === $sort ) {
			asort( $powers );
		} else {
			arsort( $powers );
		}
		return array_map( 'intval', array_keys( $powers ) );
	}

	/**
	 * The catalogue's default ("Recommended") order, the live page's own:
	 * articles the visitor can act on first, newest within each group, name as
	 * the stable tail (measured on the live shop 2026-10-12: the first card
	 * is the newest invoicable model).
	 *
	 * @param int[] $ids The catalogue's product ids.
	 * @param bool  $sees_prices Whether the filtered Woo price can be nonempty.
	 * @return int[]
	 */
	private function recommended_order( array $ids, bool $sees_prices ): array {
		$rows = array();
		foreach ( $ids as $id ) {
			$product = $sees_prices ? wc_get_product( $id ) : false;
			$rows[]  = array(
				'id'        => (int) $id,
				'can_order' => $product instanceof \WC_Product && $product->is_purchasable() && '' !== (string) $product->get_price() ? 1 : 0,
				'ts'        => (int) get_post_time( 'U', true, (int) $id ),
				'name'      => (string) get_the_title( (int) $id ),
			);
		}
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				if ( $a['can_order'] !== $b['can_order'] ) {
					return $b['can_order'] <=> $a['can_order'];
				}
				if ( $a['ts'] !== $b['ts'] ) {
					return $b['ts'] <=> $a['ts'];
				}
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		return array_map( static fn( array $row ): int => (int) $row['id'], $rows );
	}

	/**
	 * The facets with the counts and labels the rail shows, for the
	 * archive's products.
	 *
	 * A facet section lists when two of the view's own values answer. That is
	 * the composition of all nine category shelves as the live design
	 * reference renders it (the 2026-10-14 shelf captures): the shelves whose
	 * products sit in one Application value print no Application fold and
	 * those in one Phase value print no Phase fold, while the shelves that
	 * answer both values (inverters, EV chargers) print it. The rail the site
	 * serves now prints the one-value sections as well; whether that is the
	 * wanted composition is the recheck's family-2 open point — its added
	 * Application/Phase facets are sent to the owner for item-by-item
	 * adjudication — so this reader keeps the reference's composition.
	 *
	 * Power carries a gate of its own: it lists when at least one product of
	 * the view has a bucketed AC power figure, and a shelf whose products
	 * carry none prints no Power fold at all — the live meters and EMS rails
	 * read Category → Brand → the tool card and stop, and the 2026-10-14
	 * recheck found the deployed rail listing four empty Power rows there.
	 * Every shelf that does carry a figure prints the fold and keeps the
	 * tiers nothing answers in it, disabled (the live accessories rail lists
	 * "15 to 30 kW" and "Over 30 kW" and leaves "Up to 6 kW" and
	 * "6 to 15 kW" greyed). The boundary between the two states — one product
	 * or three — is not discriminated by the shelf captures (no shelf carries
	 * one or two power figures), so the gate stays at the smallest value the
	 * evidence states; the AC power and Usable energy forms keep their own,
	 * separately measured three-row threshold (range_folds()).
	 *
	 * Under an active filter the counts converge: each facet is counted over
	 * the products the OTHER facets select (the live rail's own behaviour —
	 * under brand=goodwe the Phase rows read the goodwe subset, a value
	 * nothing answers stays listed, disabled, at 0), while the sections
	 * themselves stay those of the unfiltered view.
	 *
	 * @param int[]                       $product_ids The archive's products.
	 * @param array<string, string|float> $selected    The request's facet selections.
	 * @return array<string, array<string, array{label: string, count: int}>> The facets with their labels
	 *                                                                        and counts, the thin sections
	 *                                                                        gone. The range folds' presence
	 *                                                                        is range_folds(), not a facet.
	 */
	public function facet_counts( array $product_ids, array $selected = array() ): array {
		$by_id    = array();
		$brands   = array();
		$families = $this->families( $product_ids );

		$counts = array(
			'application' => array(),
			'brand'       => array(),
			'phase'       => array(),
			'power'       => array(),
		);
		foreach ( array(
			'home'       => 'Home',
			'commercial' => 'Commercial',
		) as $value => $label ) {
			$counts['application'][ $value ] = array(
				'label' => __( $label, 'linker-commerce' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
				'count' => 0,
			);
		}
		foreach ( $product_ids as $product_id ) {
			$fact                 = SelectionFacts::for_product( $product_id );
			$by_id[ $product_id ] = $fact;
			if ( SelectionFactSet::UNKNOWN !== $fact->application ) {
				++$counts['application'][ $fact->application ]['count'];
			}
			if ( \is_int( $fact->phase ) ) {
				$key                     = (string) $fact->phase;
				$counts['phase'][ $key ] = $counts['phase'][ $key ] ?? array(
					'label' => sprintf( /* translators: %d: number of grid phases. */ _n( '%d-phase', '%d-phase', $fact->phase, 'linker-commerce' ), $fact->phase ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
					'count' => 0,
				);
				++$counts['phase'][ $key ]['count'];
			}
			if ( \is_float( $fact->ac_power_kw ) ) {
				foreach ( self::POWER_BUCKETS as $bucket => $range ) {
					if ( $this->in_bucket( $fact->ac_power_kw, $range ) ) {
						$counts['power'][ $bucket ] = $counts['power'][ $bucket ] ?? array(
							'label' => $this->power_labels()[ $bucket ],
							'count' => 0,
						);
						++$counts['power'][ $bucket ]['count'];
					}
				}
			}
			$brands[ $product_id ] = array();
			$terms                 = get_the_terms( $product_id, 'pa_brand' );
			foreach ( \is_array( $terms ) ? $terms : array() as $term ) {
				$brands[ $product_id ][ $term->slug ] = true;
				$brands[ $product_id ][ $term->name ] = true;
				$counts['brand'][ $term->slug ]       = $counts['brand'][ $term->slug ] ?? array(
					'label' => $term->name,
					'count' => 0,
				);
				++$counts['brand'][ $term->slug ]['count'];
			}
		}
		foreach ( $this->power_labels() as $bucket => $label ) {
			$counts['power'][ $bucket ] = $counts['power'][ $bucket ] ?? array(
				'label' => $label,
				'count' => 0,
			);
		}
		// The rail's own order, not the order the products arrived in: the live
		// rail prints Phase as 3-phase then 1-phase and Power from "Up to 6 kW"
		// down to "Over 30 kW" (its $phase_labels / $power_labels arrays,
		// catalogue-archive.php; measured on the live rail 2026-10-12 — t16
		// listed 1-phase first and the power buckets descending, which is the
		// first-encountered order of the archive list).
		$counts['phase'] = $this->in_value_order( $counts['phase'], array( '3', '1' ) );
		$counts['power'] = $this->in_value_order( $counts['power'], array_keys( self::POWER_BUCKETS ) );
		// The brands read A-Z, as the live rail lists them (Chint / EcoFlow /
		// GoodWe / Pylontech / SAJ — measured 2026-10-12).
		uasort(
			$counts['brand'],
			static fn( array $a, array $b ): int => strcasecmp( (string) $a['label'], (string) $b['label'] )
		);
		// The sections themselves come from the view's own data: a section
		// lists when two of the view's values answer on the UNFILTERED set
		// (the live rail's filtered sections are those of the unfiltered
		// page — a value its subset answers zero times stays listed,
		// disabled). Snapshot the full counts before they converge.
		$full_counts = array();
		foreach ( array( 'application', 'brand', 'phase', 'power' ) as $facet ) {
			$full_counts[ $facet ] = $counts[ $facet ];
		}
		// The converged counts: each facet counted over the products every
		// OTHER selected facet keeps.
		foreach ( array( 'application', 'brand', 'phase', 'power' ) as $facet ) {
			$others  = \array_diff_key( $selected, array( $facet => '' ) );
			$context = $product_ids;
			if ( array() !== $others ) {
				$context = array_filter( $product_ids, fn( int $id ): bool => $this->matches( $id, $by_id[ $id ], $others, $brands[ $id ] ) );
			}
			foreach ( $counts[ $facet ] as $value => $option ) {
				$matching                            = array_filter( $context, fn( int $id ): bool => $this->matches( $id, $by_id[ $id ], array( $facet => (string) $value ), $brands[ $id ] ) );
				$counts[ $facet ][ $value ]['count'] = count( $families->rows( $matching ) );
			}
		}
		// A facet section lists when two of the view's own values answer; the
		// Power buckets carry the all-zero gate instead — a shelf whose
		// products hold no AC power figure shows no Power section at all (the
		// live meters and EMS rails, cat-meters-en-1440-live.png and
		// cat-ems-en-1440-live.png) — and the empty tiers of a listed section
		// stay, disabled (the live accessories rail keeps "Up to 6 kW" and
		// "6 to 15 kW" greyed beside the two tiers it answers,
		// cat-acc-en-1440-live.png). With a filter active the listed sections
		// keep their zero rows, disabled.
		$keep_empty = array() !== $selected;
		$visible    = $counts;
		foreach ( array( 'application', 'brand', 'phase' ) as $facet ) {
			$answered = \array_filter(
				$full_counts[ $facet ],
				static fn( array $value ): bool => $value['count'] > 0
			);
			if ( \count( $answered ) < 2 ) {
				unset( $visible[ $facet ] );
				continue;
			}
			if ( ! $keep_empty ) {
				$visible[ $facet ] = array_intersect_key( $counts[ $facet ], $answered );
			}
		}
		$power_answered = \array_filter(
			$full_counts['power'],
			static fn( array $value ): bool => $value['count'] > 0
		);
		if ( array() === $power_answered ) {
			unset( $visible['power'] );
		}
		/** The facets with their labels and counts, the thin sections gone.
		 *
		 * @var array<string, array<string, array{label: string, count: int}>> $facets
		 */
		$facets = $visible;
		return $facets;
	}

	/**
	 * How many of the view's products carry a scalar energy and AC power
	 * value: a shelf offers each range with measured values.
	 *
	 * @param int[] $product_ids The archive's products.
	 * @return array{has_energy: int, has_power: int} The folds' row counts.
	 */
	public function range_folds( array $product_ids ): array {
		$has_energy = 0;
		$has_power  = 0;
		foreach ( $product_ids as $product_id ) {
			$fact = SelectionFacts::for_product( (int) $product_id );
			if ( \is_float( $fact->usable_kwh ) || \is_float( $fact->nominal_kwh ) ) {
				++$has_energy;
			}
			if ( \is_float( $fact->ac_power_kw ) ) {
				++$has_power;
			}
		}
		return array(
			'has_energy' => $has_energy,
			'has_power'  => $has_power,
		);
	}

	/**
	 * How many filters the rail reports as applied: the category the visitor
	 * is on counts as one, every selected facet adds one (the live badge and
	 * summary's own arithmetic — measured 2026-10-12: "Filters · 0" on the
	 * shop, "Filters · 1" on a category, "· 1" with brand=goodwe on the
	 * shop, "· 2" with brand=goodwe on the Inverters archive; the search
	 * term is the search box's, not a filter). The sort is not a filter.
	 *
	 * @param bool                        $is_term  Whether the view is a category archive.
	 * @param array<string, string|float> $selected The request's facet selections.
	 */
	public function applied_count( bool $is_term, array $selected = array() ): int {
		$count = \count( \array_diff_key( $selected, array( 'q' => '' ) ) );
		return $is_term ? $count + 1 : $count;
	}

	/**
	 * A facet's values in the order the live rail lists them: the values the
	 * live names first, then whatever else was counted, in its own order.
	 *
	 * @param array<int|string, array{label: string, count: int}> $values The counted values.
	 * @param string[]                                            $order  The live rail's value order.
	 * @return array<int|string, array{label: string, count: int}> The values in that order.
	 */
	private function in_value_order( array $values, array $order ): array {
		$ordered = array();
		foreach ( $order as $value ) {
			if ( isset( $values[ $value ] ) ) {
				$ordered[ $value ] = $values[ $value ];
			}
		}

		return $ordered + $values;
	}

	/**
	 * The power buckets' labels, in bucket order.
	 *
	 * @return array<string, string> Bucket key => label.
	 */
	private function power_labels(): array {
		return array(
			'low'  => __( 'Up to 6 kW', 'linker-commerce' ),
			'mid'  => __( '6 to 15 kW', 'linker-commerce' ),
			'high' => __( '15 to 30 kW', 'linker-commerce' ),
			'top'  => __( 'Over 30 kW', 'linker-commerce' ),
		);
	}

	/**
	 * The facet values' printed labels, the rail's own words: the chips that
	 * carry an applied selection print the same words the rail lists
	 * (docs/specs/12-site-chrome.md item 5). The brands are the terms' own
	 * names, read where the chips render.
	 *
	 * @return array<string, array<int|string, string>> Labels by facet and value. The phase values are
	 *                                                   PHP's numeric strings: '3' lives under the int key 3,
	 *                                                   and lookups by either spelling reach it.
	 */
	public function value_labels(): array {
		$phase = array();
		foreach ( array( 3, 1 ) as $phases ) {
			$phase[ (string) $phases ] = sprintf( /* translators: %d: number of grid phases. */ _n( '%d-phase', '%d-phase', $phases, 'linker-commerce' ), $phases );
		}
		return array(
			'application' => array(
				'home'       => __( 'Home', 'linker-commerce' ),
				'commercial' => __( 'Commercial', 'linker-commerce' ),
			),
			'phase'       => $phase,
			'power'       => $this->power_labels(),
		);
	}

	/**
	 * The archive's products before the facets and before pagination: the
	 * list the rail's counts describe, also when the page shows one slice.
	 * Products WooCommerce hides from the shop (out of stock, ticket
	 * #69's "only show in stock") are not in the list, so the rail's counts
	 * and the facet filtering describe what the page can show.
	 *
	 * @param \WP_Query|null $query The main query during pre_get_posts, when its final tax query is not yet parsed.
	 * @return int[] The product IDs.
	 */
	public function archive_product_ids( ?\WP_Query $query = null ): array {
		$tax_query = array();
		if ( null !== $query ) {
			// WordPress parses taxonomy query vars again after pre_get_posts.
			// Parse a copy now so facet matching sees the same conditions without
			// changing the main query or its cached queried object.
			$pending = clone $query;
			$vars    = $pending->query_vars;
			$pending->parse_tax_query( $vars );
			if ( null === $pending->tax_query ) {
				return array();
			}
			$native = $pending->tax_query->queries;
		} else {
			global $wp_the_query;
			// Once the main query has run, use its final, parsed conditions.
			$native = isset( $wp_the_query->tax_query->queries ) ? $wp_the_query->tax_query->queries : null;
		}
		if ( \is_array( $native ) ) {
			if ( array() !== $native ) {
				// The visibility guards below must intersect, not join an OR
				// group that WordPress or another plugin supplied.
				$tax_query = array(
					'relation' => 'AND',
					$native,
				);
			}
		} else {
			// No main query is available, such as an isolated shortcode call.
			$object = get_queried_object();
			if ( $object instanceof \WP_Term ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the queried category's products, one query per archive render.
				$tax_query[] = 'product_brand' === $object->taxonomy
					? array(
						'taxonomy' => 'pa_brand',
						'field'    => 'slug',
						'terms'    => $object->slug,
					)
					: array(
						'taxonomy' => $object->taxonomy,
						'field'    => 'term_id',
						'terms'    => $object->term_id,
					);
			}
		}
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
			$outofstock = wc_get_product_visibility_term_ids()['outofstock'] ?? 0;
			if ( $outofstock ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the same exclusion WooCommerce's own shop query applies.
				$tax_query[] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => array( (int) $outofstock ),
					'operator' => 'NOT IN',
				);
			}
		}
		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'menu_order title',
			'order'          => 'ASC',
		);
		if ( array() !== $tax_query ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one query per archive render.
		}
		// Woo's own catalogue visibility: a product excluded from the
		// catalogue is not part of this set (the live shop omits it too).
		$visibility = function_exists( 'wc_get_product_visibility_term_ids' ) ? wc_get_product_visibility_term_ids() : array();
		$hidden     = (int) ( $visibility['exclude-from-catalog'] ?? 0 );
		if ( $hidden > 0 ) {
			$args['tax_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the catalogue's own visibility filter, one query per archive render.
				'taxonomy' => 'product_visibility',
				'field'    => 'term_taxonomy_id',
				'terms'    => array( $hidden ),
				'operator' => 'NOT IN',
			);
		}
		$sees_prices = $this->state->visitor_sees_prices();
		$key         = (string) wp_json_encode( array( Materials::cache_revision(), ProductLanguage::locale(), $sees_prices ? get_current_user_id() : 0, $args ) );
		if ( isset( $this->archives[ $key ] ) ) {
			return $this->archives[ $key ];
		}
		$ids = array_map( 'intval', get_posts( $args ) );
		if ( array() !== $ids ) {
			_prime_post_caches( $ids, true, true );
			if ( ProductLanguage::is_de() ) {
				$sources = array_diff( array_map( array( Materials::class, 'source_product_id' ), $ids ), $ids );
				if ( array() !== $sources ) {
					_prime_post_caches( array_values( array_unique( $sources ) ), true, true );
				}
			}
		}
		$this->archives[ $key ] = $this->recommended_order( $ids, $sees_prices );
		return $this->archives[ $key ];
	}

	/**
	 * The archive's products with the request's facets applied and in the
	 * request's order — the list the family view renders, so a facet link
	 * narrows the grid the same way the main query is narrowed and the sort
	 * select orders it. The grid reads this list and not the main query (its
	 * rows are grouped from these ids), so the order has to land here:
	 * ordering the main query's post__in moved only the page's own loop and
	 * never the grid (recheck 2026-10-14: /products/?brand=goodwe&sort=name
	 * kept the Recommended lead, GW60K-STS-G10, instead of the ESA card the
	 * live shop opens with).
	 *
	 * No selection is the whole archive; a selection with no match is an
	 * empty list, never the unfiltered archive.
	 *
	 * @return int[] The product IDs, in display order.
	 */
	public function filtered_product_ids(): array {
		$selected = $this->requested();
		$ids      = array() === $selected
			? $this->archive_product_ids()
			: $this->matching( $this->archive_product_ids(), $selected );
		// "Recommended" is the archive's own order, already applied by
		// archive_product_ids(); every other sort lands here, ordered() being
		// the one place that knows them.
		return $this->ordered( $ids, $this->requested_sort() );
	}
}
