<?php
/**
 * Plugin Name: Drive Downloads Lite
 * Plugin URI:  https://drivedownloadspro.com/
 * Description: Add Google Drive files and folders to WooCommerce products in just a few clicks. Upgrade to Pro for automatic, private customer downloads.
 * Version:     2.2.12
 * Author:      DDP
 * Author URI:  https://drivedownloadspro.com/
 * Text Domain: drive-downloads-lite
 * Domain Path: /languages
 * Requires at least: 5.8
 * Tested up to: 7.1
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 11.1
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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

		const VERSION           = '2.2.12';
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
		 * Constructor.
		 */
		private function __construct() {
			$this->init_encryption_key();
			$this->migrate_legacy_sensitive_options();
			$this->maybe_upgrade_runtime();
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
			 * Since 2.2.7 new Google authorizations use the least-privilege
			 * drive.file scope recommended for Picker-based workflows. Existing
			 * connections are kept intact and can be reauthorized from Settings.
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
		 * Whether the current user may receive a Google Picker token.
		 *
		 * @return bool
		 */
		protected function user_can_use_picker() {
			$capability = $this->picker_capability();
			return '' !== $capability && current_user_can( $capability );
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
		 * Initialize encryption key.
		 */
		protected function init_encryption_key() {
			$key = get_option( self::OPTION_PREFIX . 'encryption_key' );
			$bin = false;

			if ( is_string( $key ) && 64 === strlen( $key ) && 1 === preg_match( '/^[a-f0-9]{64}$/iD', $key ) ) {
				$bin = hex2bin( $key );
			}

			if ( false === $bin || 32 !== strlen( $bin ) ) {
				$bin = $this->generate_encryption_key();
				update_option( self::OPTION_PREFIX . 'encryption_key', bin2hex( $bin ), false );
			}

			$this->encryption_key = $bin;
		}

		/**
		 * Register hooks.
		 */
		protected function init_hooks() {
			add_action( 'init', array( $this, 'load_textdomain' ) );
			add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

			add_action( 'admin_post_wcgdf_oauth_callback', array( $this, 'handle_oauth_callback' ) );
			add_action( 'admin_post_drivdoli_oauth_callback', array( $this, 'handle_oauth_callback' ) ); // Legacy callback.

			add_action( 'wp_ajax_drivdoli_get_connection_status', array( $this, 'ajax_get_connection_status' ) );
			add_action( 'wp_ajax_drivdoli_disconnect', array( $this, 'ajax_disconnect' ) );
			add_action( 'wp_ajax_drivdoli_get_picker_config', array( $this, 'ajax_get_picker_config' ) );

			if ( class_exists( 'WooCommerce' ) ) {
				add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ), 20 );
				add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_picker_panel' ) );
				add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_picker_options' ) );
				add_filter( 'woocommerce_file_download_method', array( $this, 'force_redirect_for_drive_downloads' ), 10, 3 );
			} else {
				add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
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
		protected function is_connected() {
			return '' !== $this->get_refresh_token();
		}

		/**
		 * Check whether all local requirements for the Google picker are present.
		 *
		 * The verification flag is written only after Google Drive responds
		 * successfully on the settings screen. This keeps the product-editor
		 * picker hidden until the connection has actually been confirmed.
		 *
		 * @return bool
		 */
		protected function is_google_picker_ready() {
			$client_id = $this->get_oauth_client_id();
			$api_key   = $this->get_picker_api_key();
			$app_id    = $this->get_picker_app_id();

			$secret_enc = get_option( self::OPTION_PREFIX . 'gsec', '' );
			$secret_enc = is_string( $secret_enc ) ? $secret_enc : '';
			$secret     = '' !== $secret_enc ? $this->decrypt( $secret_enc ) : '';
			$secret     = is_string( $secret ) ? trim( $secret ) : '';

			// Google Picker requires the numeric Cloud project number for drive.file.
			return '' !== $client_id
				&& '' !== $secret
				&& '' !== $api_key
				&& '' !== $app_id
				&& $this->is_connected()
				&& 1 === (int) get_option( self::OPTION_PREFIX . 'connection_verified', 0 );
		}

		/**
		 * Whether the current Google authorization permits uploading files.
		 * Legacy Drive read-only connections must be reauthorized; keep their
		 * existing file selection and product links working unchanged.
		 *
		 * @return bool
		 */
		protected function can_upload_to_google_drive() {
			$scopes = get_option( self::OPTION_PREFIX . 'oauth_scope', '' );
			$scopes = is_string( $scopes ) ? preg_split( '/\s+/', trim( $scopes ), -1, PREG_SPLIT_NO_EMPTY ) : array();
			return in_array( 'https://www.googleapis.com/auth/drive.file', $scopes, true )
				|| in_array( 'https://www.googleapis.com/auth/drive', $scopes, true );
		}

		/**
		 * Add admin menu.
		 */
		public function add_admin_menu() {
			add_menu_page(
				esc_html__( 'Drive Downloads Lite', 'drive-downloads-lite' ),
				esc_html__( 'Drive Lite', 'drive-downloads-lite' ),
				'manage_options',
				'drive-downloads-lite',
				array( $this, 'render_admin_page' ),
				'dashicons-cloud',
				56
			);
		}

		/**
		 * Register settings.
		 */
		public function register_settings() {
			register_setting(
				self::OPTION_PREFIX . 'settings',
				self::OPTION_PREFIX . 'client_id',
				array(
					'sanitize_callback' => 'sanitize_text_field',
				)
			);

			register_setting(
				self::OPTION_PREFIX . 'settings',
				self::OPTION_PREFIX . 'gsec',
				array(
					'sanitize_callback' => 'sanitize_text_field',
				)
			);

			register_setting(
				self::OPTION_PREFIX . 'settings',
				self::OPTION_PREFIX . 'api_key',
				array(
					'sanitize_callback' => 'sanitize_text_field',
				)
			);

			register_setting(
				self::OPTION_PREFIX . 'settings',
				self::OPTION_PREFIX . 'app_id',
				array(
					'sanitize_callback' => 'sanitize_text_field',
				)
			);

			register_setting(
				self::OPTION_PREFIX . 'settings',
				self::OPTION_PREFIX . 'shop_manager_picker_access',
				array(
					'sanitize_callback' => 'absint',
					'default'           => 0,
				)
			);

			register_setting(
				self::OPTION_PREFIX . 'settings',
				self::OPTION_PREFIX . 'default_download_name',
				array(
					'sanitize_callback' => 'sanitize_text_field',
					'default'           => esc_html__( 'Download', 'drive-downloads-lite' ),
				)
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
			$base_path = plugin_dir_path( DRIVDOLI_PLUGIN_FILE );

			$css_rel = 'assets/css/ddp-lite-admin.css';

			if ( 'toplevel_page_drive-downloads-lite' === $hook || $is_product_screen ) {
				wp_enqueue_style(
					'drivdoli-admin',
					$base_url . $css_rel,
					array(),
					file_exists( $base_path . $css_rel ) ? (string) filemtime( $base_path . $css_rel ) : self::VERSION
				);
			}

			if ( 'toplevel_page_drive-downloads-lite' === $hook ) {
				$js_admin_rel = 'assets/js/ddp-lite-admin.js';

				wp_enqueue_script(
					'drivdoli-admin',
					$base_url . $js_admin_rel,
					array( 'jquery' ),
					file_exists( $base_path . $js_admin_rel ) ? (string) filemtime( $base_path . $js_admin_rel ) : self::VERSION,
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
						),
					)
				);
			}

			if (
				in_array( $hook, array( 'post.php', 'post-new.php' ), true )
				&& $is_product_screen
				&& class_exists( 'WooCommerce' )
				&& $this->user_can_use_picker()
				&& $this->is_google_picker_ready()
			) {
				$js_picker_rel = 'assets/js/ddp-lite-picker.js';

				wp_enqueue_script(
					'drivdoli-picker',
					$base_url . $js_picker_rel,
					array( 'jquery' ),
					file_exists( $base_path . $js_picker_rel ) ? (string) filemtime( $base_path . $js_picker_rel ) : self::VERSION,
					true
				);

				$default_name  = get_option( self::OPTION_PREFIX . 'default_download_name', esc_html__( 'Download', 'drive-downloads-lite' ) );
				$default_name  = is_string( $default_name ) && '' !== trim( $default_name ) ? $default_name : esc_html__( 'Download', 'drive-downloads-lite' );
				$site_locale   = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
				$picker_locale = 'en';
				if ( is_string( $site_locale ) && '' !== $site_locale ) {
					$picker_locale = strtolower( substr( $site_locale, 0, 2 ) );
				}

				$admin_url = get_admin_url();
				$scheme    = wp_parse_url( $admin_url, PHP_URL_SCHEME );
				$host      = wp_parse_url( $admin_url, PHP_URL_HOST );
				$origin    = '';
				if ( $scheme && $host ) {
					$origin = $scheme . '://' . $host;
				}

				wp_localize_script(
					'drivdoli-picker',
					'ddll_picker',
					array(
						'ajax_url'              => admin_url( 'admin-ajax.php' ),
						'nonce'                 => wp_create_nonce( 'drivdoli_picker_nonce' ),
						'origin'                => $origin,
						'default_download_name' => $default_name,
						'locale'                => $picker_locale,
						'post_id'               => $post_id_for_js,
						'i18n'                  => array(
							'btn_choose'         => esc_html__( 'Choose from Google Drive', 'drive-downloads-lite' ),
							'btn_loading'        => esc_html__( 'Loading...', 'drive-downloads-lite' ),
							'placeholder_name'   => esc_html__( 'File name', 'drive-downloads-lite' ),
							'placeholder_url'    => esc_html__( 'File URL', 'drive-downloads-lite' ),
							'choose_file'        => esc_html__( 'Choose file', 'drive-downloads-lite' ),
							'insert_url'         => esc_html__( 'Insert URL', 'drive-downloads-lite' ),
							'remove'             => esc_html__( 'Remove', 'drive-downloads-lite' ),
							'error_config'       => esc_html__( 'Configuration error', 'drive-downloads-lite' ),
							'error_connection'   => esc_html__( 'Connection error.', 'drive-downloads-lite' ),
							'error_gapi_load'    => esc_html__( 'Could not load the Google API.', 'drive-downloads-lite' ),
							'error_picker'       => esc_html__( 'The Google Drive selection window is not available.', 'drive-downloads-lite' ),
							'alert_url_copied'   => esc_html__( 'URL copied. Paste it into "File URL".', 'drive-downloads-lite' ),
							'prompt_copy_url'    => esc_html__( 'Copy this URL:', 'drive-downloads-lite' ),
							'picker_title'       => esc_html__( 'Select from Google Drive', 'drive-downloads-lite' ),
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
			$client_id     = get_option( self::OPTION_PREFIX . 'client_id', '' );
			$api_key       = get_option( self::OPTION_PREFIX . 'api_key', '' );
			$app_id        = get_option( self::OPTION_PREFIX . 'app_id', '' );
			$app_id        = is_string( $app_id ) ? trim( $app_id ) : '';
			$shop_manager_picker_access = (bool) get_option( self::OPTION_PREFIX . 'shop_manager_picker_access', false );
			$current_scope = get_option( self::OPTION_PREFIX . 'oauth_scope', '' );
			$current_scope = is_string( $current_scope ) ? trim( $current_scope ) : '';
			$legacy_scope  = $connected && 'https://www.googleapis.com/auth/drive.readonly' === $current_scope;
			$default_name  = get_option( self::OPTION_PREFIX . 'default_download_name', esc_html__( 'Download', 'drive-downloads-lite' ) );
			$default_name  = is_string( $default_name ) && '' !== trim( $default_name ) ? $default_name : esc_html__( 'Download', 'drive-downloads-lite' );
			$auth_url      = $this->get_authorization_url();
			$has_client_id = ( is_string( $client_id ) && '' !== trim( $client_id ) );
			$status_class  = $connected ? 'is-connected' : 'is-disconnected';
			$badge_class   = $connected ? 'connected' : 'disconnected';
			$badge_label   = $connected
				? esc_html__( 'Connected', 'drive-downloads-lite' )
				: esc_html__( 'Not connected', 'drive-downloads-lite' );
			?>
			<div class="wrap ddll-settings-page">
				<header class="ddll-settings-hero">
					<div class="ddll-settings-hero__icon" aria-hidden="true">
						<span class="dashicons dashicons-cloud"></span>
					</div>
					<div class="ddll-settings-hero__content">
						<div class="ddll-settings-hero__title-row">
							<h1><?php esc_html_e( 'Drive Downloads Lite', 'drive-downloads-lite' ); ?></h1>
							<span class="ddll-edition-badge"><?php esc_html_e( 'Lite', 'drive-downloads-lite' ); ?></span>
						</div>
						<p><?php esc_html_e( 'Add Google Drive files and folders to your WooCommerce products without copying and pasting links.', 'drive-downloads-lite' ); ?></p>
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
						<div class="wcgdf-badge <?php echo esc_attr( $badge_class ); ?>">
							<span aria-hidden="true"></span><?php echo esc_html( $badge_label ); ?>
						</div>
					</div>

					<div class="ddll-status-card__body">
						<div class="ddll-status-detail">
							<div class="ddll-status-detail__label">
								<span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
								<?php esc_html_e( 'Google account', 'drive-downloads-lite' ); ?>
							</div>
							<div class="wcgdf-user-info">
								<p><?php echo $connected ? esc_html__( 'A Google account is connected.', 'drive-downloads-lite' ) : esc_html__( 'No Google account is connected.', 'drive-downloads-lite' ); ?></p>
							</div>
						</div>

						<div class="ddll-status-detail">
							<div class="ddll-status-detail__label">
								<span class="dashicons dashicons-lock" aria-hidden="true"></span>
								<?php esc_html_e( 'OAuth tokens', 'drive-downloads-lite' ); ?>
							</div>
							<div class="wcgdf-token-info">
								<p><?php echo $connected ? esc_html__( 'Access tokens are stored securely in your database.', 'drive-downloads-lite' ) : esc_html__( 'No tokens available.', 'drive-downloads-lite' ); ?></p>
							</div>
						</div>
					</div>

					<div class="ddll-status-card__actions wcgdf-buttons">
						<?php if ( $connected ) : ?>
							<button type="button" class="wcgdf-btn wcgdf-btn-primary wcgdf-btn-connect is-connected" disabled aria-disabled="true">
								<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
								<?php esc_html_e( 'Account connected', 'drive-downloads-lite' ); ?>
							</button>
							<button type="button" id="drivdoli-disconnect" class="wcgdf-btn wcgdf-btn-secondary">
								<span class="dashicons dashicons-controls-pause" aria-hidden="true"></span>
								<?php esc_html_e( 'Disconnect', 'drive-downloads-lite' ); ?>
							</button>
						<?php else : ?>
							<?php if ( $has_client_id && $auth_url ) : ?>
								<a href="<?php echo esc_url( $auth_url ); ?>" class="wcgdf-btn wcgdf-btn-primary wcgdf-btn-connect is-ready">
									<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
									<?php esc_html_e( 'Connect with Google', 'drive-downloads-lite' ); ?>
								</a>
							<?php else : ?>
								<button type="button" class="wcgdf-btn wcgdf-btn-primary wcgdf-btn-connect is-unavailable" disabled aria-disabled="true">
									<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
									<?php esc_html_e( 'Connect with Google', 'drive-downloads-lite' ); ?>
								</button>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				</section>

				<?php if ( $legacy_scope && $auth_url ) : ?>
					<div class="ddll-page-notice ddll-page-notice--warning" role="note">
						<span class="dashicons dashicons-shield" aria-hidden="true"></span>
						<p>
							<?php esc_html_e( 'This account was connected by an older Lite version with full Drive read-only access. Reconnect once to switch to Google\'s narrower drive.file permission without changing your products.', 'drive-downloads-lite' ); ?>
							<?php esc_html_e( 'Before reconnecting, add https://www.googleapis.com/auth/drive.file under Google Auth Platform → Data Access.', 'drive-downloads-lite' ); ?>
							<a href="<?php echo esc_url( $auth_url ); ?>"><?php esc_html_e( 'Reconnect with limited permissions', 'drive-downloads-lite' ); ?></a>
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
								<p><?php esc_html_e( 'Configure the OAuth application and API key used by the Google Drive picker.', 'drive-downloads-lite' ); ?></p>
							</div>
						</div>

						<div class="ddll-settings-warning" role="note">
							<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
							<p>
								<?php esc_html_e( 'Changing the Client ID or Client Secret disconnects the current Google account so it can authorize the new application securely.', 'drive-downloads-lite' ); ?>
								<?php esc_html_e( 'In Google Auth Platform → Data Access, add the https://www.googleapis.com/auth/drive.file scope used by Drive Lite.', 'drive-downloads-lite' ); ?>
							</p>
						</div>

						<div class="ddll-settings-grid">
							<div class="ddll-field">
								<label for="drivdoli_client_id"><?php esc_html_e( 'Google Client ID', 'drive-downloads-lite' ); ?></label>
								<input type="text" id="drivdoli_client_id" name="drivdoli_client_id" value="<?php echo esc_attr( $client_id ); ?>" autocomplete="off" />
								<p><?php esc_html_e( 'Paste the OAuth 2.0 Client ID from your Google Cloud project.', 'drive-downloads-lite' ); ?></p>
							</div>

							<div class="ddll-field">
								<label for="drivdoli_app_id"><?php esc_html_e( 'Google Cloud project number (App ID)', 'drive-downloads-lite' ); ?></label>
								<input type="text" id="drivdoli_app_id" name="drivdoli_app_id" value="<?php echo esc_attr( $app_id ); ?>" inputmode="numeric" pattern="[0-9]*" autocomplete="off" />
								<p><?php esc_html_e( 'Use the numeric Project number from Google Cloud, not the Project ID.', 'drive-downloads-lite' ); ?></p>
							</div>

							<div class="ddll-field">
								<label for="drivdoli_gsec"><?php esc_html_e( 'Google Client Secret', 'drive-downloads-lite' ); ?></label>
								<input type="password" id="drivdoli_gsec" name="drivdoli_gsec" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( get_option( self::OPTION_PREFIX . 'gsec' ) ? '••••••••••••' : '' ); ?>" />
								<p><?php esc_html_e( 'Leave empty to keep the current Client Secret.', 'drive-downloads-lite' ); ?></p>
							</div>

							<div class="ddll-field">
								<label for="drivdoli_api_key"><?php esc_html_e( 'Google API key for the Drive picker', 'drive-downloads-lite' ); ?></label>
								<input type="text" id="drivdoli_api_key" name="drivdoli_api_key" value="<?php echo esc_attr( $api_key ); ?>" autocomplete="off" />
								<p><?php esc_html_e( 'Restrict the key to Google Picker API and Google Drive API. For HTTP referrers, allow this site and https://docs.google.com/*.', 'drive-downloads-lite' ); ?></p>
							</div>

							<div class="ddll-field ddll-field--wide">
								<label><?php esc_html_e( 'Authorized redirect URI', 'drive-downloads-lite' ); ?></label>
								<p><?php esc_html_e( 'Add this exact URL to the Authorized redirect URIs of your Google OAuth client.', 'drive-downloads-lite' ); ?></p>
								<code class="ddll-redirect-url"><?php echo esc_html( $this->get_default_redirect_uri() ); ?></code>
							</div>
						</div>
					</section>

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
								<p><?php esc_html_e( 'This name will be used for new Google Drive downloads added to products.', 'drive-downloads-lite' ); ?></p>
							</div>

							<div class="ddll-field ddll-field--wide ddll-checkbox-field">
								<label for="drivdoli_shop_manager_picker_access" class="ddll-checkbox-field__label">
									<input type="checkbox" id="drivdoli_shop_manager_picker_access" name="drivdoli_shop_manager_picker_access" value="1" <?php checked( $shop_manager_picker_access ); ?> />
									<span><?php esc_html_e( 'Allow Shop Managers to use Drive Lite product tools', 'drive-downloads-lite' ); ?></span>
								</label>
								<p><?php esc_html_e( 'This lets trusted Shop Managers open Google Picker using the connected Drive account. Keep disabled unless they need to manage Drive downloads.', 'drive-downloads-lite' ); ?></p>
							</div>
						</div>
					</section>

					<footer class="ddll-settings-actions">
						<button type="submit" name="drivdoli_save_settings" value="1" class="wcgdf-btn wcgdf-btn-primary ddll-save-button">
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
						<p><?php esc_html_e( 'Follow the official step-by-step guide to create your Google Cloud project, OAuth credentials and API key.', 'drive-downloads-lite' ); ?></p>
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
						<h2 id="ddll-upgrade-title"><?php esc_html_e( 'Make every digital order easier to deliver', 'drive-downloads-lite' ); ?></h2>
						<p><?php esc_html_e( 'Give buyers a smoother download experience with direct downloads or private Google Drive access. Pro can handle access when orders are completed, cancelled or refunded, and supports subscriptions, multiple Google accounts and flexible settings for each product.', 'drive-downloads-lite' ); ?></p>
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

			$oauth_settings_changed = false;
			$gsec_raw               = '';
			$gsec_encrypted         = '';

			$app_id = isset( $_POST['drivdoli_app_id'] ) ? sanitize_text_field( wp_unslash( $_POST['drivdoli_app_id'] ) ) : '';
			$app_id = trim( $app_id );
			if ( '' !== $app_id && 1 !== preg_match( '/^\d+$/D', $app_id ) ) {
				$this->settings_error = __( 'The Google Cloud project number (App ID) must contain digits only.', 'drive-downloads-lite' );
				return false;
			}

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
				update_option( self::OPTION_PREFIX . 'gsec', $gsec_encrypted, false );
				$oauth_settings_changed = true;
			}

			if ( isset( $_POST['drivdoli_api_key'] ) ) {
				$api_key = sanitize_text_field( wp_unslash( $_POST['drivdoli_api_key'] ) );
				update_option( self::OPTION_PREFIX . 'api_key', $api_key, false );
			}

			update_option( self::OPTION_PREFIX . 'app_id', $app_id, false );

			$shop_manager_picker_access = isset( $_POST['drivdoli_shop_manager_picker_access'] ) ? 1 : 0;
			update_option( self::OPTION_PREFIX . 'shop_manager_picker_access', $shop_manager_picker_access, false );
			self::sync_shop_manager_picker_capability( (bool) $shop_manager_picker_access );


			if ( isset( $_POST['drivdoli_default_download_name'] ) ) {
				$default = sanitize_text_field( wp_unslash( $_POST['drivdoli_default_download_name'] ) );
				if ( '' === $default ) {
					$default = esc_html__( 'Download', 'drive-downloads-lite' );
				}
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
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		// Drive Downloads Pro owns the shared OAuth callback and product UI when active.
		if ( defined( 'WCGDF_PRO_RUNTIME_ACTIVE' ) && WCGDF_PRO_RUNTIME_ACTIVE ) {
			return;
		}

		Drivdoli_Drive_Downloads_Lite::instance();
	},
	20
);
