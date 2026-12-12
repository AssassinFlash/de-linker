<?php
/** Private WP-CLI input. Only identifiers, dispositions and message digests leave the host. */

use Linker\Commerce\Inquiry\Assessment\AuthorizationStore;
use Linker\Commerce\Inquiry\Assessment\Reviews;
use Linker\Commerce\Mail\NotificationHold;
use Linker\Commerce\Protection\BusinessDisposition;
use Linker\Commerce\Settings\Options;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'https://de-linker.com' !== rtrim( home_url(), '/' ) ) {
	throw new RuntimeException( 'Invalid host' );
}

global $wpdb;
$before = time() - 15 * MINUTE_IN_SECONDS;
$after  = time() - 7 * DAY_IN_SECONDS;
$orders = wc_get_orders(
	array(
		'type'         => 'shop_order',
		'date_created' => $after . '...' . $before,
		'status'       => array( 'inquiry-received', 'quotation-issued' ),
		'limit'        => 501,
		'return'       => 'ids',
	)
);
if ( $wpdb->last_error || count( $orders ) > 500 ) {
	throw new RuntimeException( 'Inquiry window unavailable' );
}
$report = array(
	'signals'       => \Linker\Tools\Planner\BuyerOutcome::recent(),
	'orders'        => array(),
	'landing'       => array(),
	'wrong_mailbox' => 'chester@de-linker.com' !== strtolower( ( new Options() )->notify_to() ),
);
$stopped = array();
$cursor  = 0;
do {
	$page = \Linker\Commerce\Inquiry\Assessment\PendingNotifications::ids( $cursor, 100 );
	if ( ! is_array( $page ) || count( $page ) + count( $stopped ) > 500 ) {
		throw new RuntimeException( 'Stopped handoffs unavailable' );
	}
	$stopped = array_merge( $stopped, $page );
	$cursor  = $page ? max( $page ) : $cursor;
} while ( 100 === count( $page ) );
foreach ( array_unique( array_merge( $orders, $stopped ) ) as $id ) {
	$order = wc_get_order( $id );
	if ( ! $order ) {
		throw new RuntimeException( 'Order unreadable' );
	}
	if ( $order->get_meta( Reviews::ERASED ) || ( $order->get_meta( BusinessDisposition::META ) && BusinessDisposition::processed( $order ) ) ) {
		continue;
	}
	$state = AuthorizationStore::read( $id );
	if ( ! is_array( $state ) ) {
		throw new RuntimeException( 'Delivery state unreadable' );
	}
	$kind = $state['status'] ?? 'unknown';
	$mid  = trim( (string) ( $state['jobs']['team']['witness']['message_id'] ?? '' ), " <>\r\n\t" );
	if ( 'erased' === $kind ) {
		continue;
	}
	if ( 'invalidated' !== $kind && NotificationHold::held( $order ) ) {
		$kind = 'held';
	}
	$report['orders'][] = array(
		'id'     => (int) $id,
		'team'   => '' !== $mid ? hash( 'sha256', $mid ) : '',
		'status' => in_array( $kind, array( 'normal', 'manual', 'held', 'quarantined', 'invalidated' ), true ) ? $kind : 'other',
	);
}
$rows = $wpdb->get_results(
	$wpdb->prepare(
		'SELECT id,reference_code FROM %i WHERE created_at_gmt BETWEEN %s AND %s ORDER BY id DESC LIMIT 501',
		$wpdb->prefix . 'linker_lp_inquiries',
		gmdate( 'Y-m-d H:i:s', $after ),
		gmdate( 'Y-m-d H:i:s', $before )
	),
	ARRAY_A
);
if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 500 ) {
	throw new RuntimeException( 'Landing window unavailable' );
}
foreach ( $rows as $row ) {
	if ( ! preg_match( '/^DLK-LP-\d{8}-[A-Z0-9]{4}$/D', $row['reference_code'] ) ) {
		throw new RuntimeException( 'Invalid landing reference' );
	}
	$report['landing'][] = array(
		'id'        => (int) $row['id'],
		'reference' => $row['reference_code'],
	);
}
echo 'BUYER-READ ' . wp_json_encode( $report ) . "\n";
