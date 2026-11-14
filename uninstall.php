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
function drivdoli_uninstall_site() {
	$option_prefix = 'drivdoli_';

	$pro_file = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/drive-downloads-pro/drive-downloads-pro.php' : '';
	$preserve_legacy_names = '' !== $pro_file && is_file( $pro_file );
	if ( $preserve_legacy_names && get_option( 'drivdoli_client_id', '' ) ) {
		update_option( 'wcgdf_lite_download_history', 1, false );
	}

	$option_keys = array(
		'client_id',
		'api_key',
		'app_id',
		'gsec',
		'redirect_uri',
		'manual_redirect_uri',
		'runtime_version',
		'default_download_name',
		'shop_manager_picker_access',
		'encryption_key',
		'oauth_access_token',
		'oauth_refresh_token',
		'oauth_expires_at',
		'oauth_scope',
		'connection_verified',
		'connected_user',
	);

	foreach ( $option_keys as $key ) {
		$full_key = $option_prefix . $key;

		delete_option( $full_key );
	}

	// Pro still reads names saved by older Lite versions. When Pro is installed,
	// keep this shared product metadata even if Lite is removed separately.
	// Pro can be deactivated or removed without its database settings being
	// deleted. Retain shared names while those settings still exist too.
	if ( ! $preserve_legacy_names ) {
		global $wpdb;
		if ( isset( $wpdb ) ) {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$pro_meta = $wpdb->get_var( $wpdb->prepare(
				"SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s LIMIT 1",
				$wpdb->esc_like( '_wcgdf_' ) . '%'
			) );
			$preserve_legacy_names = null !== $pro_meta || '' !== $wpdb->last_error;
		}
	}
	if ( ! $preserve_legacy_names && function_exists( 'delete_post_meta_by_key' ) ) {
		delete_post_meta_by_key( '_drivdoli_download_name' );
		delete_post_meta_by_key( '_drivdoli_native_drive_downloads' );
	}

	foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
		$role = get_role( $role_name );
		if ( $role && $role->has_cap( 'drivdoli_use_picker' ) ) {
			$role->remove_cap( 'drivdoli_use_picker' );
		}
	}
}

if ( is_multisite() ) {
	// A plugin deletion removes the files for every site in this installation.
	$offset = 0;
	do {
		$site_ids = get_sites( array(
			'fields'                 => 'ids',
			'number'                 => 100,
			'offset'                 => $offset,
			'orderby'                => 'id',
			'order'                  => 'ASC',
			'update_site_meta_cache' => false,
		) );
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			try {
				drivdoli_uninstall_site();
			} finally {
				restore_current_blog();
			}
		}
		$offset += count( $site_ids );
	} while ( 100 === count( $site_ids ) );
} else {
	drivdoli_uninstall_site();
}
