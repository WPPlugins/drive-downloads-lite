<?php
/**
 * Uninstall cleanup for Drive Downloads Lite.
 *
 * @package Drive_Downloads_Lite
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Run uninstall tasks for Drive Downloads Lite.
 *
 * Deletes all plugin options and meta added by this plugin.
 *
 * @return void
 */
function drivdoli_uninstall() {
	$option_prefix = 'drivdoli_';

	$option_keys = array(
		'client_id',
		'api_key',
		'gsec',
		'redirect_uri',
		'manual_redirect_uri',
		'runtime_version',
		'default_download_name',
		'encryption_key',
		'oauth_access_token',
		'oauth_refresh_token',
		'oauth_expires_at',
		'connection_verified',
	);

	foreach ( $option_keys as $key ) {
		$full_key = $option_prefix . $key;

		delete_option( $full_key );
		delete_site_option( $full_key );
	}

	if ( function_exists( 'delete_post_meta_by_key' ) ) {
		delete_post_meta_by_key( '_drivdoli_download_name' );
	}
}

drivdoli_uninstall();
