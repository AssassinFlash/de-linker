<?php
/**
 * Customer entity persistence and channel association boundary.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\CustomerDomain;

use Linker\Commerce\Registration\VatVerdict;
use WC_Order;
use WP_User;

/**
 * Stores entity relationships without replacing Woo authentication or order ownership.
 */
final class EntityStore {
	public const ENTITY_META  = '_linker_customer_entity_id';
	public const ORDER_META   = self::ENTITY_META;
	public const PROJECT_META = self::ENTITY_META;

	/** Attach native account, project and inquiry events to the customer-domain ledger. */
	public function register(): void {
		add_action( 'woocommerce_created_customer', array( $this, 'queue_user' ), 30, 1 );
		add_action( 'wp_login', array( $this, 'queue_login' ), 20, 2 );
		add_action( 'woocommerce_order_status_inquiry-received', array( $this, 'queue_order_received' ), 20, 1 );
		add_action( 'linker_commerce_landing_inquiry_persisted', array( $this, 'queue_landing_inquiry' ), 20, 2 );
		add_action( 'linker_commerce_saved_solution_persisted', array( $this, 'queue_project_persisted' ), 20, 2 );
		add_action( 'linker_customer_domain_process_user', array( $this, 'process_user' ), 10, 1 );
		add_action( 'linker_customer_domain_process_order', array( $this, 'order_received' ), 10, 1 );
		add_action( 'linker_customer_domain_process_landing', array( $this, 'landing_inquiry' ), 10, 2 );
		add_action( 'linker_customer_domain_process_project', array( $this, 'project_persisted' ), 10, 2 );
	}

	/** Queue account enrichment without delaying the registration response.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public function queue_user( int $user_id ): void {
		$this->queue( 'linker_customer_domain_process_user', array( $user_id ) );
	}

	/** Queue enrichment after a real account login has succeeded.
	 *
	 * @param string  $user_login Login name.
	 * @param WP_User $user        Authenticated user.
	 */
	public function queue_login( string $user_login, WP_User $user ): void {
		unset( $user_login );
		$this->queue_user( (int) $user->ID );
	}

	/** Queue order association after Woo has accepted the inquiry.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public function queue_order_received( int $order_id ): void {
		$this->queue( 'linker_customer_domain_process_order', array( $order_id ) );
	}

	/** Queue landing association after the native transaction commits.
	 *
	 * @param int                 $inquiry_id Landing inquiry ID.
	 * @param array<string,mixed> $row Validated landing row.
	 */
	public function queue_landing_inquiry( int $inquiry_id, array $row ): void {
		$this->queue( 'linker_customer_domain_process_landing', array( $inquiry_id, $row ) );
	}

	/** Queue project ownership after a saved project has been written.
	 *
	 * @param int $project_id Saved solution post ID.
	 * @param int $user_id    WordPress user ID.
	 */
	public function queue_project_persisted( int $project_id, int $user_id ): void {
		$this->queue( 'linker_customer_domain_process_project', array( $project_id, $user_id ) );
	}

	/** Run account enrichment from the asynchronous worker.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public function process_user( int $user_id ): void {
		$this->ensure_user_entity( $user_id );
	}

	/**
	 * Create or reuse the entity relation for an authenticated user.
	 *
	 * @param int $user_id Native WordPress user ID.
	 */
	public function ensure_user_entity( int $user_id ): int {
		if ( $user_id < 1 ) {
			return 0;
		}
		$existing_value = get_user_meta( $user_id, self::ENTITY_META, true );
		$existing       = is_numeric( $existing_value ) ? (int) $existing_value : 0;
		if ( $existing > 0 ) {
			return $existing;
		}
		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return 0;
		}
		$company_value = get_user_meta( $user_id, 'billing_company', true );
		$country_value = get_user_meta( $user_id, 'billing_country', true );
		$vat_value     = get_user_meta( $user_id, VatVerdict::VAT_META, true );
		$group_value   = get_user_meta( $user_id, 'linker_customer_group', true );
		$company       = is_string( $company_value ) ? $company_value : '';
		$country       = strtoupper( is_string( $country_value ) ? $country_value : '' );
		$vat           = is_string( $vat_value ) ? $vat_value : '';
		$group         = is_string( $group_value ) ? $group_value : '';
		$email         = Normalizer::email_key( $user->user_email );
		$entity        = $this->entity_for_evidence(
			array(
				'user_id'     => $user_id,
				'email_key'   => $email,
				'vat_key'     => Normalizer::vat_key( $vat ),
				'company_key' => Normalizer::company_key( $company ),
				'country'     => $country,
			)
		);
		if ( $entity < 1 ) {
			$entity = $this->create_entity( '' !== $company ? $company : $user->display_name, Normalizer::company_key( $company ), $country, Normalizer::vat_key( $vat ) );
		}
		if ( $entity > 0 ) {
			$this->attach_group( $entity, $group );
			$this->member(
				$entity,
				$user_id,
				$email,
				array(
					'source' => 'authenticated_account',
					'reason' => 'native_user_relation',
				)
			);
			update_user_meta( $user_id, self::ENTITY_META, $entity );
		}
		return $entity;
	}

	/**
	 * Persist a native order association after Woo has accepted the inquiry.
	 *
	 * @param int $order_id Native Woo order ID.
	 */
	public function order_received( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$user_id = (int) $order->get_customer_id();
		if ( $user_id > 0 ) {
			$entity = $this->ensure_user_entity( $user_id );
			if ( $entity > 0 ) {
				$order->update_meta_data( self::ORDER_META, (string) $entity );
				$order->save();
			}
			return;
		}
		$email   = $order->get_billing_email();
		$vat     = $order->get_meta( '_' . VatVerdict::VAT_META );
		$company = $order->get_billing_company();
		$country = $order->get_billing_country();
		$vat     = is_string( $vat ) ? $vat : '';
		$email   = (string) $email;
		$company = (string) $company;
		$country = (string) $country;
		$result  = $this->record_inquiry(
			'woocommerce_order',
			(string) $order_id,
			array(
				'email_key'   => Normalizer::email_key( $email ),
				'vat_key'     => Normalizer::vat_key( $vat ),
				'company_key' => Normalizer::company_key( $company ),
				'country'     => strtoupper( $country ),
				'legal_name'  => $company,
			)
		);
		if ( $result['entity_id'] > 0 ) {
			$order->update_meta_data( self::ORDER_META, (string) $result['entity_id'] );
			$order->save();
		}
	}

	/**
	 * Persist a landing-page channel association after the native transaction commits.
	 *
	 * @param int                 $inquiry_id Landing inquiry ID.
	 * @param array<string,mixed> $row Validated landing row.
	 */
	public function landing_inquiry( int $inquiry_id, array $row ): void {
		$email      = isset( $row['work_email'] ) && is_string( $row['work_email'] ) ? $row['work_email'] : '';
		$vat        = isset( $row['vat_id'] ) && is_string( $row['vat_id'] ) ? $row['vat_id'] : '';
		$company    = isset( $row['name_company'] ) && is_string( $row['name_company'] ) ? $row['name_company'] : '';
		$country    = isset( $row['country'] ) && is_string( $row['country'] ) ? $row['country'] : '';
		$user_value = $row['user_id'] ?? get_current_user_id();
		$user_id    = is_numeric( $user_value ) ? (int) $user_value : 0;
		$this->record_inquiry(
			'landing_inquiry',
			(string) $inquiry_id,
			array(
				'user_id'     => $user_id > 0 ? $user_id : 0,
				'email_key'   => Normalizer::email_key( $email ),
				'vat_key'     => Normalizer::vat_key( $vat ),
				'company_key' => Normalizer::company_key( $company ),
				'country'     => strtoupper( $country ),
				'legal_name'  => $company,
				'group_name'  => isset( $row['group_name'] ) && is_string( $row['group_name'] ) ? $row['group_name'] : '',
			)
		);
	}

	/** Attach a saved project to the entity that owns the authenticated account.
	 *
	 * @param int $project_id Saved solution post ID.
	 * @param int $user_id    WordPress user ID.
	 */
	public function project_persisted( int $project_id, int $user_id ): void {
		if ( $project_id < 1 || $user_id < 1 ) {
			return;
		}
		$entity = $this->ensure_user_entity( $user_id );
		if ( $entity > 0 ) {
			update_post_meta( $project_id, self::PROJECT_META, (string) $entity );
		}
	}

	/**
	 * Match and write one channel association. The operation is idempotent.
	 *
	 * @param string                                                                                                                          $channel Source channel.
	 * @param string                                                                                                                          $source_id Source record ID.
	 * @param array{user_id?:int,email_key?:string,vat_key?:string,company_key?:string,country?:string,legal_name?:string,group_name?:string} $evidence Normalized evidence.
	 * @return array{entity_id:int,match_state:string,confidence:float,reasons:list<string>} Association result.
	 */
	public function record_inquiry( string $channel, string $source_id, array $evidence ): array {
		global $wpdb;
		/** WordPress database adapter.
		 *
		 * @var \wpdb $wpdb
		 */
		$entities   = $this->entities();
		$decision   = AssociationMatcher::decide( $evidence, $entities );
		$entity     = (int) ( $decision['entity_id'] ?? 0 );
		$legal_name = self::text( $evidence['legal_name'] ?? '' );
		if ( 0 === $entity && 'unmatched' === $decision['state'] && '' !== trim( $legal_name ) ) {
			$entity                     = $this->create_entity(
				$legal_name,
				self::text( $evidence['company_key'] ?? '' ),
				strtoupper( self::text( $evidence['country'] ?? '' ) ),
				self::text( $evidence['vat_key'] ?? '' )
			);
				$decision['state']      = 'confirmed';
				$decision['confidence'] = 0.80;
			$decision['reasons'][]      = 'new_entity_created';
		}
		$group_name = self::text( $evidence['group_name'] ?? '' );
		if ( $entity > 0 && '' !== trim( $group_name ) ) {
			$this->attach_group( $entity, $group_name );
		}
		$now      = gmdate( 'Y-m-d H:i:s' );
		$payload  = (string) wp_json_encode( $evidence + array( 'reasons' => $decision['reasons'] ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$table    = $wpdb->prefix . 'linker_customer_inquiries';
		$prepared = $wpdb->prepare(
			'INSERT INTO %i (entity_id,channel,source_id,match_state,confidence,evidence_json,created_at_gmt,updated_at_gmt) VALUES (%d,%s,%s,%s,%f,%s,%s,%s) ON DUPLICATE KEY UPDATE entity_id=VALUES(entity_id),match_state=VALUES(match_state),confidence=VALUES(confidence),evidence_json=VALUES(evidence_json),updated_at_gmt=VALUES(updated_at_gmt)',
			$table,
			$entity > 0 ? $entity : 0,
			$channel,
			$source_id,
			$decision['state'],
			$decision['confidence'],
			$payload,
			$now,
			$now
		);
		if ( is_string( $prepared ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This value is the result of wpdb::prepare above.
			$wpdb->query( $prepared );
		}
		return array(
			'entity_id'   => $entity,
			'match_state' => $decision['state'],
			'confidence'  => $decision['confidence'],
			'reasons'     => $decision['reasons'],
		);
	}


	/**
	 * Read all unresolved association candidates for staff review.
	 *
	 * @return list<array<string,mixed>> Review candidates.
	 */
	public function review_queue(): array {
		global $wpdb;
		/** WordPress database adapter.
		 *
		 * @var \wpdb $wpdb
		 */
		/** Query rows.
		 *
		 * @var list<array<string,mixed>>|null $rows
		 */
		$rows = $wpdb->get_results( "SELECT id,entity_id,channel,source_id,match_state,confidence,evidence_json,created_at_gmt FROM {$wpdb->prefix}linker_customer_inquiries WHERE match_state = 'needs_review' ORDER BY id ASC", ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_map(
			static function ( array $row ): array {
				$row['id']         = isset( $row['id'] ) && is_numeric( $row['id'] ) ? (int) $row['id'] : 0;
				$row['entity_id']  = null === ( $row['entity_id'] ?? null ) ? null : ( is_numeric( $row['entity_id'] ) ? (int) $row['entity_id'] : null );
				$row['confidence'] = is_numeric( $row['confidence'] ?? null ) ? (float) $row['confidence'] : 0.0;
				$decoded           = json_decode( isset( $row['evidence_json'] ) && is_string( $row['evidence_json'] ) ? $row['evidence_json'] : '', true );
				$row['evidence']   = is_array( $decoded ) ? $decoded : array();
				unset( $row['evidence_json'] );
				return $row;
			},
			$rows
		);
	}

	/**
	 * Resolve one review item through the staff confirmation boundary.
	 *
	 * @param int $inquiry_id Association record ID.
	 * @param int $entity_id Confirmed entity ID.
	 * @param int $reviewer_id Staff user ID.
	 */
	public function resolve_inquiry( int $inquiry_id, int $entity_id, int $reviewer_id ): bool {
		global $wpdb;
		/** WordPress database adapter.
		 *
		 * @var \wpdb $wpdb
		 */
		if ( $inquiry_id < 1 || $entity_id < 1 || $reviewer_id < 1 ) {
			return false;
		}
		$now           = gmdate( 'Y-m-d H:i:s' );
		$table         = $wpdb->prefix . 'linker_customer_inquiries';
		$entity_lookup = $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d', $wpdb->prefix . 'linker_customer_entities', $entity_id );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This value is the result of wpdb::prepare above.
		if ( ! is_string( $entity_lookup ) || ! $wpdb->get_var( $entity_lookup ) ) {
			return false;
		}
		$lookup = $wpdb->prepare( 'SELECT evidence_json FROM %i WHERE id=%d AND match_state=\'needs_review\'', $table, $inquiry_id );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This value is the result of wpdb::prepare above.
		$existing = is_string( $lookup ) ? $wpdb->get_var( $lookup ) : null;
		if ( ! is_string( $existing ) ) {
			return false;
		}
		$evidence                     = json_decode( $existing, true );
		$evidence                     = is_array( $evidence ) ? $evidence : array();
		$evidence['staff_resolution'] = array(
			'reviewer_id'     => $reviewer_id,
			'resolved_at_gmt' => $now,
			'entity_id'       => $entity_id,
		);
		return 1 === $wpdb->update(
			$table,
			array(
				'entity_id'      => $entity_id,
				'match_state'    => 'confirmed',
				'confidence'     => 1.000,
				'evidence_json'  => wp_json_encode( $evidence, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'updated_at_gmt' => $now,
			),
			array( 'id' => $inquiry_id ),
			array( '%d', '%s', '%f', '%s', '%s' ),
			array( '%d' )
		);
	}

	/** Dispatch work to Action Scheduler or the native cron fallback.
	 *
	 * @param string $hook Worker hook.
	 * @param array  $args Worker arguments.
	 * @phpstan-param list<mixed> $args
	 */
	private function queue( string $hook, array $args ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( $hook, $args, 'linker-customer-domain' );
			return;
		}
		if ( function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( $hook, $args ) ) {
			wp_schedule_single_event( time() + 1, $hook, $args );
		}
	}

	/** Read all known entities and their indexed member keys.
	 *
	 * @return list<array{id:int,user_ids:list<int>,email_keys:list<string>,vat_key:string,company_key:string,country:string}> Entity candidates.
	 */
	private function entities(): array {
		global $wpdb;
		/** WordPress database adapter.
		 *
		 * @var \wpdb $wpdb
		 */
		/** Query rows.
		 *
		 * @var list<array<string,mixed>>|null $rows
		 */
		$rows = $wpdb->get_results( "SELECT id,legal_name,company_key,country,vat_key FROM {$wpdb->prefix}linker_customer_entities", ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		/**
		 * Resolve member rows in one batch. The entity rows remain the source of
		 * output order, while this index preserves each member row's database order
		 * for the entity that owns it.
		 *
		 * @var array<int,list<array<string,mixed>>> $members_by_entity
		 */
		$members_by_entity = array();
		$entity_ids        = array();
		foreach ( $rows as $row ) {
			$id                = isset( $row['id'] ) && is_numeric( $row['id'] ) ? (int) $row['id'] : 0;
			$entity_ids[ $id ] = $id;
		}
		if ( array() !== $entity_ids ) {
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- The placeholder count is derived from integer entity IDs, and every value is passed to wpdb::prepare below.
			$member_query = $wpdb->prepare(
				'SELECT entity_id,user_id,email_key FROM %i WHERE entity_id IN (' . implode( ',', array_fill( 0, count( $entity_ids ), '%d' ) ) . ')',
				array_merge( array( $wpdb->prefix . 'linker_customer_members' ), array_values( $entity_ids ) )
			);
			$members      = is_string( $member_query ) ? $wpdb->get_results( $member_query, ARRAY_A ) : null;
			// phpcs:enable
			if ( is_array( $members ) ) {
				foreach ( $members as $member ) {
					$member_entity_id                         = isset( $member['entity_id'] ) && is_numeric( $member['entity_id'] ) ? (int) $member['entity_id'] : 0;
					$members_by_entity[ $member_entity_id ][] = $member;
				}
			}
		}
		$out = array();
		foreach ( $rows as $row ) {
			$id      = isset( $row['id'] ) && is_numeric( $row['id'] ) ? (int) $row['id'] : 0;
			$members = $members_by_entity[ $id ] ?? null;
			/** Indexed user IDs.
			 *
			 * @var list<int> $user_ids
			 */
			$user_ids = array();
			/** Indexed email keys.
			 *
			 * @var list<string> $email_keys
			 */
			$email_keys = array();
			if ( is_array( $members ) ) {
				foreach ( $members as $member ) {
					if ( isset( $member['user_id'] ) && is_numeric( $member['user_id'] ) ) {
						$user_ids[] = (int) $member['user_id'];
					}
					if ( isset( $member['email_key'] ) && is_string( $member['email_key'] ) && '' !== $member['email_key'] ) {
						$email_keys[] = $member['email_key'];
					}
				}
			}
			$out[] = array(
				'id'          => $id,
				'user_ids'    => $user_ids,
				'email_keys'  => $email_keys,
				'vat_key'     => self::text( $row['vat_key'] ?? '' ),
				'company_key' => self::text( $row['company_key'] ?? '' ),
				'country'     => self::text( $row['country'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * Find a confirmed existing entity for normalized evidence.
	 *
	 * @param array{user_id?:int,email_key?:string,vat_key?:string,company_key?:string,country?:string} $evidence Normalized evidence.
	 */
	private function entity_for_evidence( array $evidence ): int {
		$decision = AssociationMatcher::decide( $evidence, $this->entities() );
		return 'confirmed' === $decision['state'] ? (int) $decision['entity_id'] : 0;
	}

	/** Create one new entity record.
	 *
	 * @param string $name Legal name.
	 * @param string $company_key Comparison key.
	 * @param string $country ISO country code.
	 * @param string $vat_key Pseudonymous VAT key.
	 */
	private function create_entity( string $name, string $company_key, string $country, string $vat_key ): int {
		global $wpdb;
		/** WordPress database adapter.
		 *
		 * @var \wpdb $wpdb
		 */
		$now   = gmdate( 'Y-m-d H:i:s' );
		$key   = str_replace( '-', '', wp_generate_uuid4() );
		$table = $wpdb->prefix . 'linker_customer_entities';
		$ok    = $wpdb->insert(
			$table,
			array(
				'entity_key'     => $key,
				'legal_name'     => sanitize_text_field( $name ),
				'company_key'    => $company_key,
				'country'        => $country,
				'vat_key'        => $vat_key,
				'created_at_gmt' => $now,
				'updated_at_gmt' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/** Attach an authenticated user to an entity.
	 *
	 * @param int                  $entity_id Entity ID.
	 * @param int                  $user_id User ID.
	 * @param string               $email_key Pseudonymous email key.
	 * @param array<string,string> $evidence Evidence summary.
	 */
	private function member( int $entity_id, int $user_id, string $email_key, array $evidence ): void {
		global $wpdb;
		/** WordPress database adapter.
		 *
		 * @var \wpdb $wpdb
		 */
		$now      = gmdate( 'Y-m-d H:i:s' );
		$prepared = $wpdb->prepare( 'INSERT INTO %i (entity_id,user_id,email_key,role,confidence,match_state,evidence_json,created_at_gmt,updated_at_gmt) VALUES (%d,%d,%s,\'buyer\',1.000,\'confirmed\',%s,%s,%s) ON DUPLICATE KEY UPDATE email_key=VALUES(email_key),updated_at_gmt=VALUES(updated_at_gmt)', $wpdb->prefix . 'linker_customer_members', $entity_id, $user_id, $email_key, (string) wp_json_encode( $evidence ), $now, $now );
		if ( is_string( $prepared ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This value is the result of wpdb::prepare above.
			$wpdb->query( $prepared );
		}
	}

	/** Retain a voluntary corporate-group relationship without merging entities.
	 *
	 * @param int    $entity_id Entity ID.
	 * @param string $group_name Human-readable group name.
	 */
	private function attach_group( int $entity_id, string $group_name ): void {
		if ( $entity_id < 1 || '' === trim( $group_name ) ) {
			return;
		}
		global $wpdb;
		/** WordPress database adapter.
		 *
		 * @var \wpdb $wpdb
		 */
		$key      = substr( hash( 'sha256', 'customer-group|' . Normalizer::company_key( $group_name ) ), 0, 32 );
		$name     = sanitize_text_field( $group_name );
		$now      = gmdate( 'Y-m-d H:i:s' );
		$groups   = $wpdb->prefix . 'linker_customer_groups';
		$entities = $wpdb->prefix . 'linker_customer_entities';
		$lookup   = $wpdb->prepare( 'SELECT id FROM %i WHERE group_key=%s', $groups, $key );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This value is the result of wpdb::prepare above.
		$group_id = is_string( $lookup ) ? (int) $wpdb->get_var( $lookup ) : 0;
		if ( $group_id < 1 ) {
			$inserted = $wpdb->insert(
				$groups,
				array(
					'group_key'      => $key,
					'name'           => $name,
					'created_at_gmt' => $now,
					'updated_at_gmt' => $now,
				),
				array( '%s', '%s', '%s', '%s' )
			);
			$group_id = false === $inserted ? 0 : (int) $wpdb->insert_id;
		}
		if ( $group_id > 0 ) {
			$wpdb->update(
				$entities,
				array(
					'group_id'       => $group_id,
					'updated_at_gmt' => $now,
				),
				array( 'id' => $entity_id ),
				array( '%d', '%s' ),
				array( '%d' )
			);
		}
	}
	/** Convert optional row values to strings without leaking mixed data into the model.
	 *
	 * @param mixed $value Optional value.
	 */
	private static function text( mixed $value ): string {
		return is_string( $value ) ? $value : '';
	}
}
