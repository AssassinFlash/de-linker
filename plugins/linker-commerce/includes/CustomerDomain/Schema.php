<?php
/**
 * Indexed storage for customer entities, groups and channel associations.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\CustomerDomain;

/** Owns only the customer-domain tables. Woo users and orders stay native. */
final class Schema {

	/**
	 * Return the four customer-domain DDL statements.
	 *
	 * @param string $prefix WordPress table prefix.
	 * @return array{groups:string,entities:string,members:string,inquiries:string} DDL statements.
	 */
	public static function statements( string $prefix ): array {
		$charset = '';
		return array(
			'groups'    => "CREATE TABLE {$prefix}linker_customer_groups (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				group_key char(32) NOT NULL,
				name varchar(190) NOT NULL,
				created_at_gmt datetime NOT NULL,
				updated_at_gmt datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY group_key (group_key)
			) ENGINE=InnoDB {$charset};",
			'entities'  => "CREATE TABLE {$prefix}linker_customer_entities (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				entity_key char(32) NOT NULL,
				legal_name varchar(190) NOT NULL,
				company_key varchar(190) NOT NULL DEFAULT '',
				country char(2) NOT NULL DEFAULT '',
				vat_key char(64) NOT NULL DEFAULT '',
				group_id bigint unsigned DEFAULT NULL,
				created_at_gmt datetime NOT NULL,
				updated_at_gmt datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY entity_key (entity_key),
				KEY vat_country (vat_key,country),
				KEY group_id (group_id)
			) ENGINE=InnoDB {$charset};",
			'members'   => "CREATE TABLE {$prefix}linker_customer_members (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				entity_id bigint unsigned NOT NULL,
				user_id bigint unsigned NOT NULL,
				email_key char(64) NOT NULL DEFAULT '',
				role varchar(32) NOT NULL DEFAULT 'buyer',
				confidence decimal(4,3) NOT NULL DEFAULT 1.000,
				match_state varchar(16) NOT NULL DEFAULT 'confirmed',
				evidence_json longtext NOT NULL,
				created_at_gmt datetime NOT NULL,
				updated_at_gmt datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY entity_user (entity_id,user_id),
				KEY member_user (user_id),
				KEY member_email (email_key),
				KEY member_state (match_state)
			) ENGINE=InnoDB {$charset};",
			'inquiries' => "CREATE TABLE {$prefix}linker_customer_inquiries (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				entity_id bigint unsigned DEFAULT NULL,
				channel varchar(32) NOT NULL,
				source_id varchar(64) NOT NULL,
				match_state varchar(16) NOT NULL DEFAULT 'unmatched',
				confidence decimal(4,3) NOT NULL DEFAULT 0.000,
				evidence_json longtext NOT NULL,
				created_at_gmt datetime NOT NULL,
				updated_at_gmt datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY channel_source (channel,source_id),
				KEY entity_id (entity_id),
				KEY match_state (match_state),
				KEY channel (channel)
			) ENGINE=InnoDB {$charset};",
		);
	}

	/** Install or upgrade the customer-domain tables for the active site. */
	public static function ensure_tables(): void {
		global $wpdb;
		/** WordPress database adapter.
		 *
		 * @var \wpdb $wpdb
		 */
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		foreach ( self::statements( $wpdb->prefix ) as $sql ) {
			dbDelta( str_replace( 'ENGINE=InnoDB ;', "ENGINE=InnoDB {$charset};", $sql ) );
		}
	}
}
