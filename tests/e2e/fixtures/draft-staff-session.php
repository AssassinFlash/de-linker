<?php
/** Local staff accounts used to check WooCommerce's native cart merge on sign-in. */

if ( ! defined( 'LINKER_LOCAL_MAIL_DIR' ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	throw new RuntimeException( 'Local isolated WordPress required.' );
}

if ( 'create' === ( $args[0] ?? '' ) ) {
	$login    = 'e2e-draft-staff-' . wp_generate_uuid4();
	$email    = $login . '@example.test';
	$password = wp_generate_password( 24, false );
	$id       = wp_insert_user(
		array(
			'user_login' => $login,
			'user_email' => $email,
			'user_pass'  => $password,
			'role'       => 'shop_manager',
		)
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	echo wp_json_encode(
		array(
			'id'       => $id,
			'email'    => $email,
			'password' => $password,
		)
	);
	return;
}

$user = get_userdata( absint( $args[1] ?? 0 ) );
if ( 'remove' !== ( $args[0] ?? '' ) || ! $user || ! str_starts_with( $user->user_login, 'e2e-draft-staff-' ) ) {
	throw new RuntimeException( 'Expected the local draft staff fixture.' );
}
( new WC_Session_Handler() )->delete_session( (string) $user->ID );
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( ! wp_delete_user( $user->ID ) ) {
	throw new RuntimeException( 'Could not remove the draft staff fixture.' );
}
