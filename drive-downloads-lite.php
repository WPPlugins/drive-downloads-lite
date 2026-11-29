<?php
/**
 * Plugin Name: Drive Downloads Lite – Google Drive for WordPress & WooCommerce
 * Plugin URI:  https://drivedownloadspro.com/
 * Description: Connect Google Drive to WordPress and WooCommerce. Add files and folders to products or publish public file libraries with a built-in explorer.
 * Version:     3.0.3
 * Author:      DDP
 * Author URI:  https://drivedownloadspro.com/
 * Text Domain: drive-downloads-lite
 * Domain Path: /languages
 * Requires at least: 5.8
 * Tested up to: 7.1
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 11.3
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Validate the distribution before loading its PHP dependencies. Keep this
// check in the main file so it also works when the includes directory is missing.
$drivdoli_required_php = array(
	'includes/trait-ddl-lite-apis.php',
	'includes/trait-ddl-lite-ajax.php',
	'includes/trait-ddl-lite-woo.php',
	'includes/class-ddpw-lite-libraries.php',
);
$drivdoli_required_files = array_merge( $drivdoli_required_php, array(
	'assets/css/ddp-lite-admin.css',
	'assets/css/ddp-lite-drive-explorer.css',
	'assets/js/ddp-lite-admin.js',
	'assets/js/ddp-lite-drive-explorer.js',
	'assets/js/ddp-lite-product-picker.js',
	'assets/wordpress/admin.js',
	'assets/wordpress/block-editor.css',
	'assets/wordpress/block.js',
	'assets/wordpress/file-icons.css',
	'assets/wordpress/libraries.css',
	'assets/wordpress/view.js',
	'blocks/lite/block.json',
) );
$drivdoli_missing_files = static function ( array $files ) {
	return array_values( array_filter( $files, static function ( $file ) {
		$path = __DIR__ . '/' . $file;
		return ! is_file( $path ) || ! is_readable( $path );
	} ) );
};
$drivdoli_package_message = static function ( array $missing ) {
	/* translators: %s: comma-separated list of missing or unreadable plugin files. */
	return sprintf( __( 'Drive Downloads Lite is incomplete. Reinstall the complete plugin package. Missing or unreadable files: %s.', 'drive-downloads-lite' ), implode( ', ', $missing ) );
};

// An incomplete package must not be marked active, including network and CLI activation.
register_activation_hook( __FILE__, static function () use ( $drivdoli_missing_files, $drivdoli_required_files, $drivdoli_package_message ) {
	$missing = $drivdoli_missing_files( $drivdoli_required_files );
	if ( $missing ) {
		wp_die( esc_html( $drivdoli_package_message( $missing ) ) );
	}
} );

// Also diagnose a damaged installation that was already active before an update.
$drivdoli_package_notice = static function () use ( $drivdoli_missing_files, $drivdoli_required_files, $drivdoli_package_message ) {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$missing = $drivdoli_missing_files( $drivdoli_required_files );
	if ( $missing ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $drivdoli_package_message( $missing ) ) . '</p></div>';
	}
};
add_action( 'admin_notices', $drivdoli_package_notice );
add_action( 'network_admin_notices', $drivdoli_package_notice );

// Never require an absent PHP file on normal requests. Do not modify stored data
// or silently deactivate the plugin; an administrator can reinstall the package.
if ( $drivdoli_missing_files( $drivdoli_required_php ) ) {
	return;
}

if ( ! defined( 'DRIVDOLI_PLUGIN_FILE' ) ) {
	define( 'DRIVDOLI_PLUGIN_FILE', __FILE__ );
}

require_once plugin_dir_path( __FILE__ ) . 'includes/trait-ddl-lite-apis.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/trait-ddl-lite-ajax.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/trait-ddl-lite-woo.php';

if ( ! class_exists( 'Drivdoli_Drive_Downloads_Lite' ) ) {

	class Drivdoli_Drive_Downloads_Lite {

		use Drivdoli_Lite_Apis_Trait;
		use Drivdoli_Lite_Ajax_Trait;
		use Drivdoli_Lite_Woo_Trait;

		const VERSION           = '3.0.3';
		const PRO_URL           = 'https://drivedownloadspro.com/';
		const PICKER_CAPABILITY = 'drivdoli_use_picker';
		const OPTION_PREFIX     = 'drivdoli_';
		const ENCRYPTION_METHOD = 'aes-256-gcm';

		/**
		 * @var Drivdoli_Drive_Downloads_Lite|null
		 */
		protected static $instance = null;

		/**
		 * @var string|null
		 */
		protected $encryption_key = null;

		/**
		 * Previous database key used only for an optional, verified migration to a
		 * key kept outside WordPress options. Never expose this through an endpoint.
		 *
		 * @var string|null
		 */
		protected $legacy_encryption_key = null;


		/**
		 * OAuth redirect URI used for the current callback exchange.
		 *
		 * @var string
		 */
		protected $oauth_redirect_uri_override = '';

		/**
		 * Last settings validation error.
		 *
		 * @var string
		 */
		protected $settings_error = '';

		/**
		 * Singleton.
		 *
		 * @return Drivdoli_Drive_Downloads_Lite
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Return an existing Lite instance, without bootstrapping its runtime.
		 * Pro uses this while removing duplicate hooks on older load orders.
		 *
		 * @return Drivdoli_Drive_Downloads_Lite|null
		 */
		public static function active_instance() {
			return self::$instance;
		}

		/**
		 * Check which edition should load the product editor.
		 */
		public static function is_pro_editor_active() {
			if ( ! defined( 'WCGDF_PRO_RUNTIME_ACTIVE' ) || ! WCGDF_PRO_RUNTIME_ACTIVE ) {
				return false;
			}

			return ! method_exists( 'WC_Google_Drive_Folders', 'owns_product_editor' )
				|| WC_Google_Drive_Folders::instance()->owns_product_editor();
		}

		/**
		 * Constructor.
		 */
		private function __construct() {
			// Public product pages need only the WooCommerce download URL filter.
			// Do not read/rotate OAuth keys or run admin migrations on every visit.
			if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
				$this->init_encryption_key();
				$this->migrate_legacy_sensitive_options();
				$this->maybe_upgrade_runtime();
			}
			$this->init_hooks();
		}

		/**
		 * Apply safe runtime migrations without disconnecting existing accounts.
		 *
		 * @return void
		 */
		protected function maybe_upgrade_runtime() {
			$runtime_version = get_option( self::OPTION_PREFIX . 'runtime_version', '' );
			$runtime_version = is_string( $runtime_version ) ? $runtime_version : '';

			if ( self::VERSION === $runtime_version ) {
				return;
			}

			/*
			 * Since 2.2.1 Lite uses the same fixed OAuth callback path as Pro.
			 * Old callback hooks remain accepted, but custom redirect options are
			 * removed because Google requires the authorization and token exchange
			 * redirect URI to match exactly. Existing refresh tokens remain valid.
			 */
			if ( '' === $runtime_version || version_compare( $runtime_version, '2.2.1', '<' ) ) {
				delete_option( self::OPTION_PREFIX . 'redirect_uri' );
				delete_option( self::OPTION_PREFIX . 'manual_redirect_uri' );
			}

			/*
			 * Version 2.2.7 added scoped Google authorizations. Existing credentials
			 * remain intact; 2.3.0 asks for metadata permission on reconnection.
			 */
			if ( '' === $runtime_version || version_compare( $runtime_version, '2.2.7', '<' ) ) {
				if ( $this->is_connected() && '' === (string) get_option( self::OPTION_PREFIX . 'oauth_scope', '' ) ) {
					update_option( self::OPTION_PREFIX . 'oauth_scope', 'https://www.googleapis.com/auth/drive.readonly', false );
				}

				self::install_picker_capabilities();
			}

			update_option( self::OPTION_PREFIX . 'runtime_version', self::VERSION, false );
		}


		/**
		 * Grant the sensitive Picker capability only to administrators by default.
		 * Shop Managers can be enabled explicitly from Drive Lite settings.
		 *
		 * @return void
		 */
		protected static function install_picker_capabilities() {
			$administrator = get_role( 'administrator' );
			if ( $administrator && ! $administrator->has_cap( self::PICKER_CAPABILITY ) ) {
				$administrator->add_cap( self::PICKER_CAPABILITY );
			}

			self::sync_shop_manager_picker_capability( (bool) get_option( self::OPTION_PREFIX . 'shop_manager_picker_access', false ) );
		}

		/**
		 * Synchronize optional Shop Manager access to Drive Lite product tools.
		 *
		 * @param bool $enabled Whether Shop Managers should receive access.
		 * @return void
		 */
		protected static function sync_shop_manager_picker_capability( $enabled ) {
			$shop_manager = get_role( 'shop_manager' );
			if ( ! $shop_manager ) {
				return;
			}

			if ( $enabled ) {
				if ( ! $shop_manager->has_cap( self::PICKER_CAPABILITY ) ) {
					$shop_manager->add_cap( self::PICKER_CAPABILITY );
				}
			} elseif ( $shop_manager->has_cap( self::PICKER_CAPABILITY ) ) {
				$shop_manager->remove_cap( self::PICKER_CAPABILITY );
			}
		}

		/**
		 * Capability used for product-editor Picker access.
		 *
		 * @return string
		 */
		protected function picker_capability() {
			$capability = (string) apply_filters( 'drivdoli_picker_capability', self::PICKER_CAPABILITY );
			return sanitize_key( $capability );
		}

		/**
		 * Whether the user can open the Drive explorer for a product.
		 *
		 * @return bool
		 */
		protected function user_can_use_picker() {
			$capability = $this->picker_capability();
			return '' !== $capability && current_user_can( $capability ) && current_user_can( 'edit_products' );
		}

		/**
		 * Disable cloning.
		 */
		private function __clone() {}

		/**
		 * Disable unserializing.
		 */
		public function __wakeup() {
			_doing_it_wrong(
				__FUNCTION__,
				esc_html__( 'Unserializing this class is not allowed.', 'drive-downloads-lite' ),
				esc_html( self::VERSION )
			);
		}

		/**
		 * Generate a cryptographically strong 32-byte key.
		 *
		 * @return string
		 */
		protected function generate_encryption_key() {
			try {
				return random_bytes( 32 );
			} catch ( Throwable $e ) {
				// Continue with a compatible fallback.
			}

			if ( function_exists( 'openssl_random_pseudo_bytes' ) ) {
				$strong = false;
				$bytes  = openssl_random_pseudo_bytes( 32, $strong );
				if ( false !== $bytes && 32 === strlen( $bytes ) && $strong ) {
					return $bytes;
				}
			}

			return hash(
				'sha256',
				wp_salt( 'auth' ) . '|' . microtime( true ) . '|' . wp_rand(),
				true
			);
		}

		/**
		 * Initialize the default database key, or optionally move to a separate
		 * 32-byte key defined as 64 hexadecimal characters in wp-config.php.
		 * A failed migration keeps the original key available for recovery.
		 *
		 * Defining DRIVDOLI_ENCRYPTION_KEY is optional; existing installations
		 * continue using their current key without any changes.
		 */
		protected function init_encryption_key() {
			$key = get_option( self::OPTION_PREFIX . 'encryption_key' );
			$database_key = false;

			if ( is_string( $key ) && 64 === strlen( $key ) && 1 === preg_match( '/^[a-f0-9]{64}$/iD', $key ) ) {
				$database_key = hex2bin( $key );
			}

			$external_key = defined( 'DRIVDOLI_ENCRYPTION_KEY' ) ? DRIVDOLI_ENCRYPTION_KEY : null;
			$valid_external_key = is_string( $external_key )
				&& 64 === strlen( $external_key )
				&& 1 === preg_match( '/^[a-f0-9]{64}$/iD', $external_key );

			if ( $valid_external_key ) {
				$this->encryption_key = hex2bin( $external_key );
				if ( false !== $database_key && ! hash_equals( $database_key, $this->encryption_key ) ) {
					$this->legacy_encryption_key = $database_key;
				}

				if ( false !== $database_key && ! $this->migrate_encryption_key_to_external() ) {
					$this->settings_error = __( 'The saved Google credentials could not be moved to the external encryption key. Your previous key is still available; check your connection before changing anything.', 'drive-downloads-lite' );
				}
				return;
			}

			if ( null !== $external_key && ! $valid_external_key ) {
				$this->settings_error = __( 'The optional encryption key is invalid. Use a 64-character hexadecimal key in your WordPress configuration.', 'drive-downloads-lite' );
			}

			if ( false === $database_key || 32 !== strlen( $database_key ) ) {
				$database_key = $this->generate_encryption_key();
				update_option( self::OPTION_PREFIX . 'encryption_key', bin2hex( $database_key ), false );
			}

			$this->encryption_key = $database_key;
		}

		/**
		 * Migrate every credential before discarding the old key. Interrupted
		 * requests can retry safely: decrypt accepts either key until all items
		 * have been re-encrypted and verified under the external key.
		 */
		protected function migrate_encryption_key_to_external() {
			foreach ( array( 'gsec', 'oauth_access_token', 'oauth_refresh_token' ) as $suffix ) {
				$option = self::OPTION_PREFIX . $suffix;
				$stored = get_option( $option, '' );
				if ( ! is_string( $stored ) || '' === $stored ) {
					continue;
				}

				// Never replace a value that cannot be authenticated and decrypted.
				$plaintext = $this->decrypt( $stored );
				if ( '' === $plaintext ) {
					return false;
				}

				// Already encrypted under the desired key? Do not rewrite every load.
				$saved_legacy = $this->legacy_encryption_key;
				$this->legacy_encryption_key = null;
				$verified_external = ( 0 === strpos( $stored, 'sodium:' ) || 0 === strpos( $stored, 'openssl:' ) )
					&& hash_equals( $plaintext, $this->decrypt( $stored ) );
				$this->legacy_encryption_key = $saved_legacy;
				if ( $verified_external ) {
					continue;
				}

				$encrypted = $this->encrypt( $plaintext );
				if ( '' === $encrypted ) {
					return false;
				}
				update_option( $option, $encrypted, false );
				$this->legacy_encryption_key = null;
				$verified = hash_equals( $plaintext, $this->decrypt( (string) get_option( $option, '' ) ) );
				$this->legacy_encryption_key = $saved_legacy;
				if ( ! $verified ) {
					return false;
				}
			}

			delete_option( self::OPTION_PREFIX . 'encryption_key' );
			$this->legacy_encryption_key = null;
			return true;
		}

		/**
		 * Register hooks.
		 */
		protected function init_hooks() {
			add_action( 'init', array( $this, 'load_textdomain' ) );
			add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

			add_action( 'admin_post_drivdoli_connect', array( $this, 'handle_connect_request' ) );
			if ( ! defined( 'WCGDF_PRO_RUNTIME_ACTIVE' ) || ! WCGDF_PRO_RUNTIME_ACTIVE ) {
				add_action( 'admin_post_wcgdf_oauth_callback', array( $this, 'handle_oauth_callback' ) );
				add_action( 'admin_post_drivdoli_oauth_callback', array( $this, 'handle_oauth_callback' ) );
			}

			add_action( 'wp_ajax_drivdoli_get_connection_status', array( $this, 'ajax_get_connection_status' ) );
			add_action( 'wp_ajax_drivdoli_test_connection', array( $this, 'ajax_test_connection' ) );
			add_action( 'wp_ajax_drivdoli_disconnect', array( $this, 'ajax_disconnect' ) );
			add_action( 'wp_ajax_drivdoli_get_picker_config', array( $this, 'ajax_get_picker_config' ) );
			add_action( 'wp_ajax_drivdoli_check_download_locations', array( $this, 'ajax_check_download_locations' ) );

			if ( class_exists( 'WooCommerce' ) ) {
				add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ), 20 );
				add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_picker_panel' ) );
				add_filter( 'woocommerce_file_download_method', array( $this, 'force_redirect_for_drive_downloads' ), 10, 3 );
				add_action( 'woocommerce_before_product_object_save', array( $this, 'remember_native_drive_downloads' ) );
				if ( ! defined( 'WCGDF_PLUGIN_FILE' ) ) {
					add_action( 'woocommerce_process_shop_order_meta', array( $this, 'validate_order_download_permissions_before_save' ), 20, 1 );
				}
			}
		}

		/**
		 * Load plugin translations bundled with the plugin.
		 */
		public function load_textdomain() {
			load_plugin_textdomain(
				'drive-downloads-lite',
				false,
				dirname( plugin_basename( DRIVDOLI_PLUGIN_FILE ) ) . '/languages'
			);
		}

		/**
		 * WooCommerce missing notice.
		 */
		public function woocommerce_missing_notice() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			echo '<div class="notice notice-warning"><p>';
			echo '<strong>' . esc_html__( 'Drive Downloads Lite', 'drive-downloads-lite' ) . '</strong> ';
			echo esc_html__( 'requires WooCommerce to be active to manage product downloads from Google Drive.', 'drive-downloads-lite' );
			echo '</p></div>';
		}

		/**
		 * Check if a Google account is connected.
		 *
		 * @return bool
		 */
		public function ddpw_accounts( $resolve_profile = false ) {
			if ( ! current_user_can( 'manage_options' ) || ! $this->is_google_picker_ready() ) {
				return [];
			}

			$profile = $this->get_cached_drive_user_info();
			// Resolve older connections without a cached profile only when opening the editor.
			// Saving or browsing files must not trigger additional profile requests.
			if ( $resolve_profile && empty( $profile['name'] ) && empty( $profile['email'] ) ) {
				$user = $this->get_drive_user_info();
				if ( ! is_wp_error( $user ) && is_array( $user ) ) {
					$profile = $this->cache_verified_drive_user( $user );
				}
				// A failed OAuth refresh may have invalidated the connection.
				if ( ! $this->is_google_picker_ready() ) {
					return [];
				}
			}

			$name = trim( $profile['name'] ?? '' );
			// Do not display an email address in place of an unavailable account name.
			$label = '' !== $name && false === strpos( $name, '@' ) ? $name : __( 'Google Drive', 'drive-downloads-lite' );
			// The label is display-only: existing libraries keep their original account ID.
			return [ 'default' => $label ];
		}
		public function ddpw_token( $id ) {
			if ( 'default' !== $id || ! current_user_can( 'manage_options' ) || ! $this->is_google_picker_ready() ) { return new WP_Error( 'ddpw_connection', __( 'Google Drive account unavailable.', 'drive-downloads-lite' ) ); }
			return $this->get_access_token();
		}

		protected function is_connected() {
			return '' !== $this->get_refresh_token();
		}

		/**
		 * Check whether the built-in Drive explorer can list items with authorized OAuth scopes.
		 *
		 * Legacy read-only authorizations remain valid for browsing.
		 *
		 * @return bool
		 */
		protected function is_google_picker_ready() {
			if ( ! $this->has_oauth_credentials() || ! $this->is_connected() ) {
				return false;
			}
			return $this->has_drive_metadata_scope( get_option( self::OPTION_PREFIX . 'oauth_scope', '' ) );
		}

		protected function has_drive_metadata_scope( $scope ) {
			$scopes = is_string( $scope ) ? preg_split( '/\s+/', trim( $scope ), -1, PREG_SPLIT_NO_EMPTY ) : array();
			return (bool) array_intersect( array(
				'https://www.googleapis.com/auth/drive.metadata.readonly',
				'https://www.googleapis.com/auth/drive.readonly',
				'https://www.googleapis.com/auth/drive',
			), $scopes );
		}

		/**
		 * Whether the current Google authorization permits uploading files.
		 * Legacy Drive read-only connections must be reauthorized; keep their
		 * existing file selection and product links working unchanged.
		 *
		 * @return bool
		 */
		protected function can_upload_to_google_drive() {
			return $this->has_drive_write_scope( get_option( self::OPTION_PREFIX . 'oauth_scope', '' ) );
		}

		protected function has_drive_write_scope( $scope ) {
			$scopes = is_string( $scope ) ? preg_split( '/\s+/', trim( $scope ), -1, PREG_SPLIT_NO_EMPTY ) : array();
			return in_array( 'https://www.googleapis.com/auth/drive.file', $scopes, true )
				|| in_array( 'https://www.googleapis.com/auth/drive', $scopes, true );
		}

		/**
		 * Add admin menu.
		 */
		public function add_admin_menu() {
			add_menu_page(
				esc_html__( 'Drive Downloads Lite', 'drive-downloads-lite' ),
				esc_html__( 'Downloads Lite', 'drive-downloads-lite' ),
				'manage_options',
				'drive-downloads-lite',
				array( $this, 'render_admin_page' ),
				'dashicons-cloud',
				56
			);
		}

		/**
		 * Enqueue admin assets.
		 *
		 * @param string $hook Current admin page hook.
		 */
		public function enqueue_admin_assets( $hook ) {
			if ( ! is_admin() ) {
				return;
			}

			global $post;

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$is_product_screen = ( $screen instanceof WP_Screen && 'product' === $screen->post_type )
				|| ( $post instanceof WP_Post && 'product' === $post->post_type );

			$post_id_for_js = 0;
			if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
				$post_id_for_js = (int) $post->ID;
			}

			$base_url  = plugin_dir_url( DRIVDOLI_PLUGIN_FILE );

			$css_rel = 'assets/css/ddp-lite-admin.css';

			if ( 'toplevel_page_drive-downloads-lite' === $hook || $is_product_screen ) {
				wp_enqueue_style(
					'drivdoli-admin',
					$base_url . $css_rel,
					array(),
					self::VERSION
				);
			}

			if ( 'toplevel_page_drive-downloads-lite' === $hook ) {
				$js_admin_rel = 'assets/js/ddp-lite-admin.js';

				wp_enqueue_script(
					'drivdoli-admin',
					$base_url . $js_admin_rel,
					array( 'jquery' ),
					self::VERSION,
					true
				);

				wp_localize_script(
					'drivdoli-admin',
					'ddll_admin',
					array(
						'ajax_url'  => admin_url( 'admin-ajax.php' ),
						'nonce'     => wp_create_nonce( 'drivdoli_admin_nonce' ),
						'connected' => $this->is_connected(),
						'i18n'      => array(
							'badge_connected'     => esc_html__( 'Connected', 'drive-downloads-lite' ),
							'badge_disconnected'  => esc_html__( 'Not connected', 'drive-downloads-lite' ),
							'badge_reconnect'     => esc_html__( 'Reconnect required', 'drive-downloads-lite' ),
							'button_reconnect'    => esc_html__( 'Reconnect Google Drive', 'drive-downloads-lite' ),
							'button_connect'      => esc_html__( 'Connect with Google', 'drive-downloads-lite' ),
							'test_read_only'      => esc_html__( 'Browsing works. Reconnect with permission to upload files and create folders.', 'drive-downloads-lite' ),
							'user_no_account'     => esc_html__( 'No Google account is connected.', 'drive-downloads-lite' ),
							'token_none'          => esc_html__( 'No tokens available.', 'drive-downloads-lite' ),
							'label_refresh_token' => esc_html__( 'Refresh token:', 'drive-downloads-lite' ),
							'label_access_token'  => esc_html__( 'Access token:', 'drive-downloads-lite' ),
							'yes_label'           => esc_html__( 'Yes', 'drive-downloads-lite' ),
							'no_label'            => esc_html__( 'No', 'drive-downloads-lite' ),
							'confirm_disconnect'  => esc_html__( 'Disconnect Google Drive account?', 'drive-downloads-lite' ),
							'processing'          => esc_html__( 'Working...', 'drive-downloads-lite' ),
							'alert_disconnected'  => esc_html__( 'Account disconnected.', 'drive-downloads-lite' ),
							'error_disconnect'    => esc_html__( 'Error while disconnecting.', 'drive-downloads-lite' ),
							'error_connection'    => esc_html__( 'Connection error.', 'drive-downloads-lite' ),
							'testing'             => esc_html__( 'Checking connection...', 'drive-downloads-lite' ),
							'test_success'        => esc_html__( 'Google Drive access and OAuth renewal verified.', 'drive-downloads-lite' ),
							'test_failed'         => esc_html__( 'Could not verify the Google Drive connection.', 'drive-downloads-lite' ),
						),
					)
				);
			}

			if (
				in_array( $hook, array( 'post.php', 'post-new.php' ), true )
				&& $is_product_screen
				&& class_exists( 'WooCommerce' )
				&& $this->user_can_use_picker()
				&& $post_id_for_js > 0
				&& current_user_can( 'edit_post', $post_id_for_js )
				&& $this->is_google_picker_ready()
			) {
				$explorer_rel = 'assets/js/ddp-lite-drive-explorer.js';
				$explorer_css_rel = 'assets/css/ddp-lite-drive-explorer.css';
				wp_enqueue_style( 'drivdoli-explorer', $base_url . $explorer_css_rel, array(), self::VERSION );
				wp_enqueue_script( 'drivdoli-explorer', $base_url . $explorer_rel, array( 'jquery' ), self::VERSION, true );
				$js_picker_rel = 'assets/js/ddp-lite-product-picker.js';

				wp_enqueue_script(
					'drivdoli-picker',
					$base_url . $js_picker_rel,
					array( 'jquery', 'drivdoli-explorer' ),
					self::VERSION,
					true
				);

				$default_name  = get_option( self::OPTION_PREFIX . 'default_download_name', esc_html__( 'Download', 'drive-downloads-lite' ) );
				$default_name  = is_string( $default_name ) ? trim( $default_name ) : esc_html__( 'Download', 'drive-downloads-lite' );
				$site_locale   = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
				$picker_locale = 'en';
				if ( is_string( $site_locale ) && '' !== $site_locale ) {
					$picker_locale = strtolower( substr( $site_locale, 0, 2 ) );
				}

				wp_localize_script(
					'drivdoli-picker',
					'ddll_picker',
					array(
						'ajax_url'              => admin_url( 'admin-ajax.php' ),
						'explorer_url'          => esc_url_raw( add_query_arg( 'ver', self::VERSION, $base_url . $explorer_rel ) ),
						'explorer_style_url'    => esc_url_raw( add_query_arg( 'ver', self::VERSION, $base_url . $explorer_css_rel ) ),
						'nonce'                 => wp_create_nonce( 'drivdoli_picker_nonce' ),
						'default_download_name' => $default_name,
						'locale'                => $picker_locale,
						'post_id'               => $post_id_for_js,
						'settings_url'          => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=drive-downloads-lite' ) : '',
						'i18n'                  => array(
							'btn_google_drive'        => esc_html__( 'Google Drive', 'drive-downloads-lite' ),
							'open_test_link'          => esc_html__( 'Open test link', 'drive-downloads-lite' ),
							'test_link_hint'          => esc_html__( 'To verify buyer access, open this link in a private window using the buyer’s Google account if needed.', 'drive-downloads-lite' ),
							'open_settings'           => esc_html__( 'Open Downloads Lite settings', 'drive-downloads-lite' ),
							'btn_change_google_drive' => esc_html__( 'Change Google Drive', 'drive-downloads-lite' ),
							'btn_add_google_drive'    => esc_html__( 'Add Google Drive', 'drive-downloads-lite' ),
							'btn_loading'        => esc_html__( 'Loading...', 'drive-downloads-lite' ),
							'placeholder_name'   => esc_html__( 'File name', 'drive-downloads-lite' ),
							'default_download_name' => esc_html__( 'Download', 'drive-downloads-lite' ),
							'placeholder_url'    => esc_html__( 'File URL', 'drive-downloads-lite' ),
							'remove'             => esc_html__( 'Remove', 'drive-downloads-lite' ),
							'error_config'       => esc_html__( 'Google Drive is not connected or needs reauthorization.', 'drive-downloads-lite' ),
							'error_connection'   => esc_html__( 'Connection error.', 'drive-downloads-lite' ),
							'error_picker'       => esc_html__( 'The Google Drive explorer could not be opened.', 'drive-downloads-lite' ),
							'error_explorer_script' => esc_html__( 'The Google Drive explorer script did not load. Reload the product editor and try again.', 'drive-downloads-lite' ),
							'error_explorer_style' => esc_html__( 'The Google Drive explorer stylesheet did not load. Reload the product editor and try again.', 'drive-downloads-lite' ),
							'error_picker_session'  => esc_html__( 'The product editor session could not be verified. Reload the page and try again.', 'drive-downloads-lite' ),
							'error_validate_folder' => esc_html__( 'Error validating folder.', 'drive-downloads-lite' ),
							'error_download_fields_not_found' => esc_html__( 'The WooCommerce download fields could not be found. Save the product and try again.', 'drive-downloads-lite' ),
							'error_add_download_row' => esc_html__( 'WooCommerce could not create another download row. Save the product and try again.', 'drive-downloads-lite' ),
							'error_invalid_drive_file' => esc_html__( 'Invalid Google Drive file or folder.', 'drive-downloads-lite' ),
							'error_add_downloads' => esc_html__( 'WooCommerce could not add all downloads.', 'drive-downloads-lite' ),
						),
					)
				);
			}
		}

		/**
		 * Render admin page.
		 */
		public function render_admin_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to access this page.', 'drive-downloads-lite' ) );
			}

			$saved = false;

			if ( isset( $_GET['drivdoli_error'] ) ) {
				$error_code = sanitize_key( wp_unslash( $_GET['drivdoli_error'] ) );
				$errors = [
					'metadata_scope_required'      => __( 'Reconnect Google Drive to grant permission to browse files and folders.', 'drive-downloads-lite' ),
					'no_refresh_token'            => __( 'Google did not return a refresh token. Remove the app access from your Google Account and connect again.', 'drive-downloads-lite' ),
					'secure_storage_unavailable' => __( 'Google was not connected because this server could not store OAuth tokens with secure encryption.', 'drive-downloads-lite' ),
				];
				if ( isset( $errors[ $error_code ] ) ) {
					$this->settings_error = $errors[ $error_code ];
				}
			}

			$request_method = isset( $_SERVER['REQUEST_METHOD'] )
				? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
				: '';

			if ( 'POST' === $request_method ) {
				$saved = $this->save_settings();
			}

			$connected     = $this->is_connected();
			$cached_user   = $connected ? $this->get_cached_drive_user_info() : array();
			$client_id     = get_option( self::OPTION_PREFIX . 'client_id', '' );
			$shop_manager_picker_access = (bool) get_option( self::OPTION_PREFIX . 'shop_manager_picker_access', false );
			$legacy_scope = $connected && ! $this->is_google_picker_ready();
			$default_name = get_option( self::OPTION_PREFIX . 'default_download_name', esc_html__( 'Download', 'drive-downloads-lite' ) );
			$default_name = is_string( $default_name ) ? trim( $default_name ) : esc_html__( 'Download', 'drive-downloads-lite' );
			$auth_url     = $this->has_oauth_credentials()
				? wp_nonce_url( admin_url( 'admin-post.php?action=drivdoli_connect' ), 'drivdoli_connect' )
				: '';
			$status_class  = $connected ? 'is-connected' : 'is-disconnected';
			$badge_class   = $connected ? 'connected' : 'disconnected';
			$badge_label   = $legacy_scope
				? esc_html__( 'Reconnect required', 'drive-downloads-lite' )
				: ( $connected ? esc_html__( 'Connected', 'drive-downloads-lite' ) : esc_html__( 'Not connected', 'drive-downloads-lite' ) );
			?>
			<div class="wrap ddll-settings-page">
				<header class="ddll-settings-hero">
					<div class="ddll-settings-hero__content">
						<p class="ddll-settings-hero__eyebrow"><?php esc_html_e( 'Drive Downloads Lite', 'drive-downloads-lite' ); ?></p>
						<h1><?php esc_html_e( 'Settings', 'drive-downloads-lite' ); ?></h1>
						<p><?php if ( class_exists( 'WooCommerce' ) ) { esc_html_e( 'Publish Google Drive file libraries and add files to WooCommerce products without copying links.', 'drive-downloads-lite' ); } else { esc_html_e( 'Connect Google Drive and publish file libraries on your pages and posts.', 'drive-downloads-lite' ); } ?></p>
					</div>
				</header>

				<?php if ( $saved ) : ?>
					<div class="ddll-page-notice ddll-page-notice--success" role="status" aria-live="polite">
						<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						<p><?php esc_html_e( 'Settings saved.', 'drive-downloads-lite' ); ?></p>
					</div>
				<?php elseif ( '' !== $this->settings_error ) : ?>
					<div class="ddll-page-notice ddll-page-notice--error notice-error" role="alert" aria-live="assertive">
						<span class="dashicons dashicons-warning" aria-hidden="true"></span>
						<p><?php echo esc_html( $this->settings_error ); ?></p>
					</div>
				<?php endif; ?>

				<section id="drivdoli-status" class="ddll-status-card <?php echo esc_attr( $status_class ); ?>" aria-labelledby="ddll-connection-title">
					<div class="ddll-status-card__header">
						<div class="ddll-status-card__heading">
							<span class="ddll-status-card__icon" aria-hidden="true">
								<span class="dashicons dashicons-google"></span>
							</span>
							<div>
								<h2 id="ddll-connection-title"><?php esc_html_e( 'Google Drive connection', 'drive-downloads-lite' ); ?></h2>
								<p><?php esc_html_e( 'Review the connected account and OAuth token status.', 'drive-downloads-lite' ); ?></p>
							</div>
						</div>
						<div class="ddll-badge <?php echo esc_attr( $badge_class ); ?>">
							<?php echo esc_html( $badge_label ); ?>
						</div>
					</div>

					<div class="ddll-status-card__body">
						<div class="ddll-status-detail">
							<div class="ddll-status-detail__label">
								<span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
								<?php esc_html_e( 'Google account', 'drive-downloads-lite' ); ?>
							</div>
							<div class="ddll-user-info" aria-live="polite">
								<?php if ( $connected && ( ! empty( $cached_user['name'] ) || ! empty( $cached_user['email'] ) ) ) : ?>
									<?php if ( ! empty( $cached_user['photo'] ) && 0 === strpos( $cached_user['photo'], 'https://' ) ) : ?>
										<img class="ddll-user-photo" src="<?php echo esc_url( $cached_user['photo'] ); ?>" alt="" />
									<?php endif; ?>
									<div class="ddll-user-details">
										<?php if ( ! empty( $cached_user['name'] ) ) : ?><h3><?php echo esc_html( $cached_user['name'] ); ?></h3><?php endif; ?>
										<?php if ( ! empty( $cached_user['email'] ) ) : ?><p><?php echo esc_html( $cached_user['email'] ); ?></p><?php endif; ?>
									</div>
								<?php elseif ( $connected ) : ?>
									<div class="ddll-account-placeholder" role="status" aria-label="<?php echo esc_attr__( 'Checking Google account...', 'drive-downloads-lite' ); ?>">
										<span class="ddll-account-placeholder__avatar" aria-hidden="true"></span>
										<span class="ddll-account-placeholder__lines" aria-hidden="true"><span></span><span></span></span>
									</div>
								<?php else : ?>
									<p><?php esc_html_e( 'No Google account is connected.', 'drive-downloads-lite' ); ?></p>
								<?php endif; ?>
							</div>
						</div>

						<div class="ddll-status-detail">
							<div class="ddll-status-detail__label">
								<span class="dashicons dashicons-lock" aria-hidden="true"></span>
								<?php esc_html_e( 'OAuth tokens', 'drive-downloads-lite' ); ?>
							</div>
							<div class="ddll-token-info" aria-live="polite">
								<?php if ( $connected ) : ?>
									<p><strong><?php esc_html_e( 'Refresh token:', 'drive-downloads-lite' ); ?></strong> <span data-ddll-token-refresh><?php esc_html_e( 'Yes', 'drive-downloads-lite' ); ?></span></p>
									<p><strong><?php esc_html_e( 'Access token:', 'drive-downloads-lite' ); ?></strong> <span data-ddll-token-access><?php echo esc_html( $this->get_connection_token_expiry_label( true ) ); ?></span></p>
								<?php else : ?>
									<p><?php esc_html_e( 'No tokens available.', 'drive-downloads-lite' ); ?></p>
								<?php endif; ?>
							</div>
						</div>
					</div>

					<div class="ddll-status-card__actions ddll-buttons">
						<button type="button" id="drivdoli-connected" class="ddll-connection-action ddll-connection-action--primary is-connected" disabled aria-disabled="true" <?php echo $connected && ! $legacy_scope ? '' : 'hidden'; ?>>
							<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
							<?php esc_html_e( 'Account connected', 'drive-downloads-lite' ); ?>
						</button>
						<button type="button" id="drivdoli-test-connection" class="ddll-connection-action ddll-connection-action--secondary" <?php echo $connected ? '' : 'hidden'; ?>>
							<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
							<?php esc_html_e( 'Test connection', 'drive-downloads-lite' ); ?>
						</button>
						<button type="button" id="drivdoli-disconnect" class="ddll-connection-action ddll-connection-action--muted" <?php echo $connected ? '' : 'hidden'; ?>>
							<span class="dashicons dashicons-controls-pause" aria-hidden="true"></span>
							<?php esc_html_e( 'Disconnect', 'drive-downloads-lite' ); ?>
						</button>
						<?php if ( $auth_url ) : ?>
							<a id="drivdoli-connect" href="<?php echo esc_url( $auth_url ); ?>" class="ddll-connection-action ddll-connection-action--primary is-ready" <?php echo $connected && ! $legacy_scope ? 'hidden' : ''; ?>>
								<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
								<span data-ddll-connect-label><?php echo $connected ? esc_html__( 'Reconnect Google Drive', 'drive-downloads-lite' ) : esc_html__( 'Connect with Google', 'drive-downloads-lite' ); ?></span>
							</a>
						<?php elseif ( ! $connected ) : ?>
							<button type="button" class="ddll-connection-action ddll-connection-action--primary is-unavailable" disabled aria-disabled="true">
								<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
								<?php esc_html_e( 'Connect with Google', 'drive-downloads-lite' ); ?>
							</button>
						<?php endif; ?>
					</div>
					<div id="drivdoli-test-feedback" class="ddll-connection-feedback" role="status" aria-live="polite" hidden></div>
				</section>

				<?php if ( $legacy_scope && $auth_url ) : ?>
					<div class="ddll-page-notice ddll-page-notice--warning" role="note">
						<span class="dashicons dashicons-shield" aria-hidden="true"></span>
						<p>
							<?php esc_html_e( 'Reconnect Google Drive to grant the metadata permission required by the new explorer. Existing product download URLs are preserved.', 'drive-downloads-lite' ); ?>
							<?php esc_html_e( 'Before reconnecting, add drive.file and drive.metadata.readonly under Google Auth Platform → Data Access in your own Google Cloud project.', 'drive-downloads-lite' ); ?>
						</p>
					</div>
				<?php endif; ?>

				<form method="post" action="" class="ddll-settings-form">
					<?php wp_nonce_field( 'drivdoli_save_settings' ); ?>

					<section class="ddll-settings-card" aria-labelledby="ddll-credentials-title">
						<div class="ddll-settings-card__header">
							<span class="ddll-settings-card__icon" aria-hidden="true">
								<span class="dashicons dashicons-admin-network"></span>
							</span>
							<div>
								<h2 id="ddll-credentials-title"><?php esc_html_e( 'Google Cloud credentials', 'drive-downloads-lite' ); ?></h2>
								<p><?php esc_html_e( 'Connect the Google OAuth application used by the built-in Google Drive explorer.', 'drive-downloads-lite' ); ?></p>
							</div>
						</div>

						<div class="ddll-settings-warning" role="note">
							<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
							<p>
								<?php esc_html_e( 'If you change these details, you’ll need to reconnect your Google account after saving.', 'drive-downloads-lite' ); ?>
							</p>
						</div>

						<div class="ddll-settings-grid">
							<div class="ddll-field">
								<label for="drivdoli_client_id"><?php esc_html_e( 'Google Client ID', 'drive-downloads-lite' ); ?></label>
								<input type="text" id="drivdoli_client_id" name="drivdoli_client_id" value="<?php echo esc_attr( $client_id ); ?>" autocomplete="off" />
								<p><?php esc_html_e( 'Paste the OAuth 2.0 Client ID from your Google Cloud project.', 'drive-downloads-lite' ); ?></p>
							</div>

							<div class="ddll-field">
								<label for="drivdoli_gsec"><?php esc_html_e( 'Google Client Secret', 'drive-downloads-lite' ); ?></label>
								<input type="password" id="drivdoli_gsec" name="drivdoli_gsec" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( get_option( self::OPTION_PREFIX . 'gsec' ) ? '••••••••••••' : '' ); ?>" />
								<p><?php esc_html_e( 'Leave empty to keep the current Client Secret.', 'drive-downloads-lite' ); ?></p>
							</div>

							<div class="ddll-field ddll-field--wide">
								<label><?php esc_html_e( 'Authorized redirect URI', 'drive-downloads-lite' ); ?></label>
								<p><?php esc_html_e( 'Add this exact URL to the Authorized redirect URIs of your Google OAuth client.', 'drive-downloads-lite' ); ?></p>
								<code class="ddll-redirect-url"><?php echo esc_html( $this->get_default_redirect_uri() ); ?></code>
							</div>
						</div>
					</section>

					<?php if ( class_exists( 'WooCommerce' ) ) : ?>
					<section class="ddll-settings-card" aria-labelledby="ddll-download-title">
						<div class="ddll-settings-card__header">
							<span class="ddll-settings-card__icon" aria-hidden="true">
								<span class="dashicons dashicons-download"></span>
							</span>
							<div>
								<h2 id="ddll-download-title"><?php esc_html_e( 'WooCommerce download defaults', 'drive-downloads-lite' ); ?></h2>
								<p><?php esc_html_e( 'Set the default label used when a Google Drive item is added to a product.', 'drive-downloads-lite' ); ?></p>
							</div>
						</div>

						<div class="ddll-settings-grid ddll-settings-grid--single">
							<div class="ddll-field ddll-field--wide">
								<label for="drivdoli_default_download_name"><?php esc_html_e( 'Default download name', 'drive-downloads-lite' ); ?></label>
								<input type="text" id="drivdoli_default_download_name" name="drivdoli_default_download_name" value="<?php echo esc_attr( $default_name ); ?>" />
								<p><?php esc_html_e( 'New downloads use this name with consecutive numbering. Leave empty to use the original Google Drive filename.', 'drive-downloads-lite' ); ?></p>
							</div>

							<div class="ddll-field ddll-field--wide ddll-toggle-field">
								<label for="drivdoli_shop_manager_picker_access" class="ddll-settings-toggle">
									<input type="checkbox" id="drivdoli_shop_manager_picker_access" name="drivdoli_shop_manager_picker_access" value="1" <?php checked( $shop_manager_picker_access ); ?> />
									<span class="ddll-settings-toggle__control" aria-hidden="true"></span>
									<span class="ddll-settings-toggle__copy">
										<strong><?php esc_html_e( 'Allow Shop Managers to use Drive Lite product tools', 'drive-downloads-lite' ); ?></strong>
										<small><?php esc_html_e( 'Shop Managers receive access to the connected Google Drive account, including any files that account can open or change. Enable this only for fully trusted staff.', 'drive-downloads-lite' ); ?></small>
									</span>
								</label>
							</div>
						</div>
					</section>

					<?php endif; ?>
					<footer class="ddll-settings-actions">
						<button type="submit" name="drivdoli_save_settings" value="1" class="ddll-btn ddll-btn-primary ddll-save-button">
							<span class="dashicons dashicons-saved" aria-hidden="true"></span>
							<?php esc_html_e( 'Save settings', 'drive-downloads-lite' ); ?>
						</button>
					</footer>
				</form>

				<section class="ddll-documentation-card" aria-labelledby="ddll-documentation-title">
					<div class="ddll-documentation-card__icon" aria-hidden="true">
						<span class="dashicons dashicons-book-alt"></span>
					</div>
					<div class="ddll-documentation-card__content">
						<h2 id="ddll-documentation-title"><?php esc_html_e( 'Documentation and setup guide', 'drive-downloads-lite' ); ?></h2>
						<p><?php esc_html_e( 'Create a Google Cloud project, enable Google Drive API and configure an OAuth Client ID and Client Secret. No API key or project number is needed.', 'drive-downloads-lite' ); ?></p>
					</div>
					<a class="ddll-documentation-card__button" href="<?php echo esc_url( 'https://drivedownloadspro.com/documentation/' ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="dashicons dashicons-external" aria-hidden="true"></span>
						<?php esc_html_e( 'Open documentation', 'drive-downloads-lite' ); ?>
					</a>
				</section>

				<section class="ddll-upgrade-card" aria-labelledby="ddll-upgrade-title">
					<div class="ddll-upgrade-card__icon" aria-hidden="true">
						<span class="dashicons dashicons-shield-alt"></span>
					</div>
					<div class="ddll-upgrade-card__content">
						<span class="ddll-upgrade-card__eyebrow"><?php esc_html_e( 'Drive Downloads Pro', 'drive-downloads-lite' ); ?></span>
						<h2 id="ddll-upgrade-title"><?php if ( class_exists( 'WooCommerce' ) ) { esc_html_e( 'Make every digital order easier to deliver', 'drive-downloads-lite' ); } else { esc_html_e( 'Unlock more with Drive Downloads Pro', 'drive-downloads-lite' ); } ?></h2>
						<p><?php if ( class_exists( 'WooCommerce' ) ) { esc_html_e( 'Give buyers a smoother download experience with direct downloads or private Google Drive access. Pro can handle access when orders are completed, cancelled or refunded, and supports subscriptions, multiple Google accounts and flexible settings for each product.', 'drive-downloads-lite' ); } else { esc_html_e( 'Automatically display assigned libraries, customize them in Elementor and offer protected downloads from multiple Google Drive accounts.', 'drive-downloads-lite' ); } ?></p>
					</div>
					<a class="ddll-upgrade-card__button" href="<?php echo esc_url( self::PRO_URL ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'See what Pro can do', 'drive-downloads-lite' ); ?>
						<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
					</a>
				</section>
			</div>
			<?php
		}

		/**
		 * Save settings.
		 *
		 * @return bool
		 */
		protected function save_settings() {
			$request_method = isset( $_SERVER['REQUEST_METHOD'] )
				? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
				: '';

			if ( 'POST' !== $request_method ) {
				return false;
			}

			if ( ! isset( $_POST['drivdoli_save_settings'] ) ) {
				return false;
			}

			check_admin_referer( 'drivdoli_save_settings' );

			if ( ! current_user_can( 'manage_options' ) ) {
				return false;
			}

			// Reject malformed admin forms before writing any settings. An array
			// submitted in place of a credential must never erase a connection.
			foreach ( array( 'drivdoli_client_id', 'drivdoli_gsec', 'drivdoli_default_download_name' ) as $field ) {
				if ( isset( $_POST[ $field ] ) && ! is_string( $_POST[ $field ] ) ) {
					$this->settings_error = __( 'The settings could not be saved. Please check the entered values and try again.', 'drive-downloads-lite' );
					return false;
				}
			}

			$oauth_settings_changed = false;
			$gsec_raw               = '';
			$gsec_encrypted         = '';

			if ( ! empty( $_POST['drivdoli_gsec'] ) ) {
				$gsec_raw       = sanitize_text_field( wp_unslash( $_POST['drivdoli_gsec'] ) );
				$gsec_encrypted = $this->encrypt( $gsec_raw );

				if ( '' === $gsec_encrypted ) {
					$this->settings_error = __( 'The Client Secret was not saved because secure encryption is not available on this server.', 'drive-downloads-lite' );
					return false;
				}
			}

			if ( isset( $_POST['drivdoli_client_id'] ) ) {
				$client_id     = sanitize_text_field( wp_unslash( $_POST['drivdoli_client_id'] ) );
				$old_client_id = get_option( self::OPTION_PREFIX . 'client_id', '' );
				$old_client_id = is_string( $old_client_id ) ? $old_client_id : '';

				if ( $client_id !== $old_client_id ) {
					$oauth_settings_changed = true;
				}

				update_option( self::OPTION_PREFIX . 'client_id', $client_id, false );
			}

			if ( '' !== $gsec_raw ) {
				// Saving the same secret must not invalidate a working Google connection.
				$stored_secret = (string) get_option( self::OPTION_PREFIX . 'gsec', '' );
				$previous_secret = (string) $this->decrypt( $stored_secret );
				if ( ! hash_equals( $previous_secret, $gsec_raw ) ) {
					update_option( self::OPTION_PREFIX . 'gsec', $gsec_encrypted, false );
					$oauth_settings_changed = true;
				}
			}


			if ( class_exists( 'WooCommerce' ) ) {
				$shop_manager_picker_access = isset( $_POST['drivdoli_shop_manager_picker_access'] ) ? 1 : 0;
				update_option( self::OPTION_PREFIX . 'shop_manager_picker_access', $shop_manager_picker_access, false );
				self::sync_shop_manager_picker_capability( (bool) $shop_manager_picker_access );
			}


			if ( class_exists( 'WooCommerce' ) && isset( $_POST['drivdoli_default_download_name'] ) ) {
				$default = sanitize_text_field( wp_unslash( $_POST['drivdoli_default_download_name'] ) );
				update_option( self::OPTION_PREFIX . 'default_download_name', $default, false );
			}

			if ( $oauth_settings_changed ) {
				$this->clear_tokens();
			}

			return true;
		}
	}
}

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DRIVDOLI_PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', DRIVDOLI_PLUGIN_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( Drivdoli_Drive_Downloads_Lite::is_pro_editor_active() ) {
			return;
		}

		Drivdoli_Drive_Downloads_Lite::instance();
	},
	20
);

require_once __DIR__ . "/includes/class-ddpw-lite-libraries.php";
add_action( "plugins_loaded", static function () { DDPW_Lite_Libraries::boot( "lite", __FILE__ ); }, 30 );
