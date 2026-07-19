<?php
/**
 * Plugin Name: Drive Downloads Lite
 * Plugin URI:  https://drivedownloadspro.com/
 * Description: Select public files or folders from Google Drive as WooCommerce downloads using the official Google Drive selector. Lite version, without advanced permissions or per-order control.
 * Version:     2.1.0
 * Author:      DDP
 * Author URI:  https://drivedownloadspro.com/
 * Text Domain: drive-downloads-lite
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 10.9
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

		const VERSION           = '2.1.0';
		const PRO_URL           = 'https://drivedownloadspro.com/';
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
			$this->init_hooks();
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

			add_action( 'admin_post_drivdoli_oauth_callback', array( $this, 'handle_oauth_callback' ) );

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

			$secret_enc = get_option( self::OPTION_PREFIX . 'gsec', '' );
			$secret_enc = is_string( $secret_enc ) ? $secret_enc : '';
			$secret     = '' !== $secret_enc ? $this->decrypt( $secret_enc ) : '';
			$secret     = is_string( $secret ) ? trim( $secret ) : '';

			return '' !== $client_id
				&& '' !== $secret
				&& '' !== $api_key
				&& $this->is_connected()
				&& 1 === (int) get_option( self::OPTION_PREFIX . 'connection_verified', 0 );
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
				self::OPTION_PREFIX . 'redirect_uri',
				array(
					'sanitize_callback' => 'esc_url_raw',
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

			$post_id_for_js = 0;
			if ( $post instanceof WP_Post && 'product' === get_post_type( $post ) ) {
				$post_id_for_js = (int) $post->ID;
			}

			$base_url  = plugin_dir_url( DRIVDOLI_PLUGIN_FILE );
			$base_path = plugin_dir_path( DRIVDOLI_PLUGIN_FILE );

			$css_rel = 'assets/css/ddp-lite-admin.css';

			if ( 'toplevel_page_drive-downloads-lite' === $hook || 'product' === get_post_type() ) {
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
							'label_refresh_token' => esc_html__( 'Refresh token: ', 'drive-downloads-lite' ),
							'label_access_token'  => esc_html__( 'Access token: ', 'drive-downloads-lite' ),
							'yes_label'           => esc_html__( 'Yes', 'drive-downloads-lite' ),
							'no_label'            => esc_html__( 'No', 'drive-downloads-lite' ),
							'btn_connected'       => esc_html__( 'Account connected', 'drive-downloads-lite' ),
							'btn_connect'         => esc_html__( 'Connect with Google', 'drive-downloads-lite' ),
							'confirm_disconnect'  => esc_html__( 'Disconnect Google Drive account?', 'drive-downloads-lite' ),
							'processing'          => esc_html__( 'Working...', 'drive-downloads-lite' ),
							'alert_disconnected'  => esc_html__( 'Account disconnected.', 'drive-downloads-lite' ),
							'error_disconnect'    => esc_html__( 'Error while disconnecting.', 'drive-downloads-lite' ),
							'error_connection'    => esc_html__( 'Connection error.', 'drive-downloads-lite' ),
							'test_success_prefix' => esc_html__( 'Connection successful: ', 'drive-downloads-lite' ),
							'error_test'          => esc_html__( 'Connection error with Google Drive.', 'drive-downloads-lite' ),
							'notice_close'        => esc_html__( 'Close', 'drive-downloads-lite' ),
							'error_unknown'       => esc_html__( 'Unknown error.', 'drive-downloads-lite' ),
						),
					)
				);
			}

			if (
				in_array( $hook, array( 'post.php', 'post-new.php' ), true )
				&& 'product' === get_post_type()
				&& class_exists( 'WooCommerce' )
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
							'error_config'       => esc_html__( 'Configuration error', 'drive-downloads-lite' ),
							'error_connection'   => esc_html__( 'Connection error.', 'drive-downloads-lite' ),
							'error_gapi_load'    => esc_html__( 'Could not load Google API', 'drive-downloads-lite' ),
							'error_picker'       => esc_html__( 'Google Drive selection window is not available', 'drive-downloads-lite' ),
							'alert_url_copied'   => esc_html__( 'URL copied. Paste it into "File URL".', 'drive-downloads-lite' ),
							'prompt_copy_url'    => esc_html__( 'Copy this URL:', 'drive-downloads-lite' ),
							'picker_title'       => esc_html__( 'Select from Google Drive', 'drive-downloads-lite' ),
							'alert_downloadable' => esc_html__( 'The product must be marked as "Downloadable" to add files.', 'drive-downloads-lite' ),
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

			if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
				$saved = $this->save_settings();
			}

			$connected     = $this->is_connected();
			$client_id     = get_option( self::OPTION_PREFIX . 'client_id', '' );
			$api_key       = get_option( self::OPTION_PREFIX . 'api_key', '' );
			$redirect_uri  = get_option( self::OPTION_PREFIX . 'redirect_uri', '' );
			$default_name  = get_option( self::OPTION_PREFIX . 'default_download_name', esc_html__( 'Download', 'drive-downloads-lite' ) );
			$default_name  = is_string( $default_name ) && '' !== trim( $default_name ) ? $default_name : esc_html__( 'Download', 'drive-downloads-lite' );
			$auth_url      = $this->get_authorization_url();
			$has_client_id = ( is_string( $client_id ) && '' !== trim( $client_id ) );

			?>
			<div class="wrap wcgdf-container">
				<h1><?php esc_html_e( 'Drive Downloads Lite', 'drive-downloads-lite' ); ?></h1>

				<?php if ( $saved ) : ?>
					<div class="notice notice-success">
						<p><?php esc_html_e( 'Settings saved.', 'drive-downloads-lite' ); ?></p>
					</div>
				<?php endif; ?>

				<div class="wcgdf-card wcgdf-pro-upgrade">
					<div class="wcgdf-pro-upgrade__icon" aria-hidden="true">
						<span class="dashicons dashicons-shield-alt"></span>
					</div>
					<div class="wcgdf-pro-upgrade__content">
						<h2><?php esc_html_e( 'Ready to automate Google Drive access?', 'drive-downloads-lite' ); ?></h2>
						<p>
							<?php esc_html_e( 'Upgrade to Drive Downloads Pro for private buyer-only access, automatic permission management based on WooCommerce order status, configurable revocation, per-product roles and advanced Google Drive security. Compatible Lite settings can be migrated safely.', 'drive-downloads-lite' ); ?>
						</p>
					</div>
					<div class="wcgdf-pro-upgrade__action">
						<a
							class="wcgdf-btn wcgdf-btn-primary"
							href="<?php echo esc_url( self::PRO_URL ); ?>"
							target="_blank"
							rel="noopener noreferrer"
						>
							<?php esc_html_e( 'Explore Drive Downloads Pro', 'drive-downloads-lite' ); ?>
							<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
						</a>
					</div>
				</div>

				<div id="drivdoli-status" class="wcgdf-status-card">
					<?php
					$badge_class = $connected ? 'connected' : 'disconnected';
					$badge_label = $connected
						? esc_html__( 'Connected', 'drive-downloads-lite' )
						: esc_html__( 'Not connected', 'drive-downloads-lite' );
					?>
					<div class="wcgdf-badge <?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $badge_label ); ?></div>

					<div class="wcgdf-user-connection wcgdf-user-conecion">
						<div class="wcgdf-user-info">
							<p><?php echo $connected ? esc_html__( 'A Google account is connected.', 'drive-downloads-lite' ) : esc_html__( 'No Google account is connected.', 'drive-downloads-lite' ); ?></p>
						</div>
						<div class="wcgdf-token-info">
							<p><?php echo $connected ? esc_html__( 'Access tokens are stored securely in your database.', 'drive-downloads-lite' ) : esc_html__( 'No tokens available.', 'drive-downloads-lite' ); ?></p>
						</div>
					</div>

					<div class="wcgdf-buttons">
						<?php if ( $connected ) : ?>
							<button type="button" class="wcgdf-btn wcgdf-btn-primary wcgdf-btn-connect is-connected" disabled aria-disabled="true">
								<?php esc_html_e( 'Account connected', 'drive-downloads-lite' ); ?>
							</button>
							<button id="drivdoli-disconnect" class="wcgdf-btn wcgdf-btn-secondary">
								<?php esc_html_e( 'Disconnect', 'drive-downloads-lite' ); ?>
							</button>
						<?php else : ?>
							<?php if ( $has_client_id && $auth_url ) : ?>
								<a href="<?php echo esc_url( $auth_url ); ?>" class="wcgdf-btn wcgdf-btn-primary wcgdf-btn-connect is-ready">
									<?php esc_html_e( 'Connect with Google', 'drive-downloads-lite' ); ?>
								</a>
							<?php else : ?>
								<button type="button" class="wcgdf-btn wcgdf-btn-primary wcgdf-btn-connect is-unavailable" disabled aria-disabled="true">
									<?php esc_html_e( 'Connect with Google', 'drive-downloads-lite' ); ?>
								</button>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				</div>

				<div class="wcgdf-card">
					<h2><?php esc_html_e( 'Google Drive connection & API credentials', 'drive-downloads-lite' ); ?></h2>

					<form method="post" action="">
						<?php wp_nonce_field( 'drivdoli_save_settings' ); ?>

						<div class="wcgdf-form-row">
							<label for="drivdoli_client_id"><?php esc_html_e( 'Google Client ID', 'drive-downloads-lite' ); ?></label>
							<input type="text" id="drivdoli_client_id" name="drivdoli_client_id" value="<?php echo esc_attr( $client_id ); ?>" autocomplete="off" />
							<small><?php esc_html_e( 'Paste the OAuth 2.0 Client ID from your Google Cloud project.', 'drive-downloads-lite' ); ?></small>
						</div>

						<div class="wcgdf-form-row">
							<label for="drivdoli_gsec"><?php esc_html_e( 'Google Client Secret', 'drive-downloads-lite' ); ?></label>
							<input type="password" id="drivdoli_gsec" name="drivdoli_gsec" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( get_option( self::OPTION_PREFIX . 'gsec' ) ? '••••••••••••' : '' ); ?>" />
							<small><?php esc_html_e( 'Leave empty to keep the current Client Secret.', 'drive-downloads-lite' ); ?></small>
						</div>

						<div class="wcgdf-form-row">
							<label for="drivdoli_api_key"><?php esc_html_e( 'Google API key for the Drive picker', 'drive-downloads-lite' ); ?></label>
							<input type="text" id="drivdoli_api_key" name="drivdoli_api_key" value="<?php echo esc_attr( $api_key ); ?>" autocomplete="off" />
							<small><?php esc_html_e( 'Use an API key restricted by HTTP referrers for loading the Google Drive picker.', 'drive-downloads-lite' ); ?></small>
						</div>

						<div class="wcgdf-form-row">
							<label for="drivdoli_redirect_uri"><?php esc_html_e( 'Custom redirect URL (optional)', 'drive-downloads-lite' ); ?></label>
							<input type="url" id="drivdoli_redirect_uri" name="drivdoli_redirect_uri" value="<?php echo esc_attr( $redirect_uri ); ?>" />
							<small>
								<?php esc_html_e( 'Default redirect URL:', 'drive-downloads-lite' ); ?>
								<code><?php echo esc_html( $this->get_default_redirect_uri() ); ?></code>
							</small>
						</div>

						<div class="wcgdf-form-row">
							<label for="drivdoli_default_download_name"><?php esc_html_e( 'Default download name', 'drive-downloads-lite' ); ?></label>
							<input type="text" id="drivdoli_default_download_name" name="drivdoli_default_download_name" value="<?php echo esc_attr( $default_name ); ?>" />
							<small><?php esc_html_e( 'This name will be used when inserting new Google Drive downloads in products.', 'drive-downloads-lite' ); ?></small>
						</div>

						<button type="submit" name="drivdoli_save_settings" class="wcgdf-submit-btn">
							<?php esc_html_e( 'Save settings', 'drive-downloads-lite' ); ?>
						</button>
					</form>
				</div>

				<div class="wcgdf-card">
					<h2><?php esc_html_e( 'Documentation & setup guide', 'drive-downloads-lite' ); ?></h2>
					<p>
						<?php esc_html_e( 'Follow the official step-by-step guide to create your Google Cloud project, OAuth credentials and API key.', 'drive-downloads-lite' ); ?>
					</p>
					<p>
						<a
							class="wcgdf-btn wcgdf-btn-secondary"
							href="<?php echo esc_url( 'https://drivedownloadspro.com/documentation/' ); ?>"
							target="_blank"
							rel="noopener noreferrer"
						>
							<?php esc_html_e( 'Open documentation', 'drive-downloads-lite' ); ?>
						</a>
					</p>
				</div>
			</div>
			<?php
		}

		/**
		 * Save settings.
		 *
		 * @return bool
		 */
		protected function save_settings() {
			if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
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

			if ( isset( $_POST['drivdoli_client_id'] ) ) {
				$client_id     = sanitize_text_field( wp_unslash( $_POST['drivdoli_client_id'] ) );
				$old_client_id = get_option( self::OPTION_PREFIX . 'client_id', '' );
				$old_client_id = is_string( $old_client_id ) ? $old_client_id : '';

				if ( $client_id !== $old_client_id ) {
					$oauth_settings_changed = true;
				}

				update_option( self::OPTION_PREFIX . 'client_id', $client_id, false );
			}

			if ( ! empty( $_POST['drivdoli_gsec'] ) ) {
				$gsec_raw = sanitize_text_field( wp_unslash( $_POST['drivdoli_gsec'] ) );
				update_option( self::OPTION_PREFIX . 'gsec', $this->encrypt( $gsec_raw ), false );
				$oauth_settings_changed = true;
			}

			if ( isset( $_POST['drivdoli_api_key'] ) ) {
				$api_key = sanitize_text_field( wp_unslash( $_POST['drivdoli_api_key'] ) );
				update_option( self::OPTION_PREFIX . 'api_key', $api_key, false );
			}

			if ( isset( $_POST['drivdoli_redirect_uri'] ) ) {
				$redirect_uri_raw = sanitize_text_field( wp_unslash( $_POST['drivdoli_redirect_uri'] ) );
				$redirect_uri     = '' !== $redirect_uri_raw ? esc_url_raw( $redirect_uri_raw ) : '';
				$old_redirect_uri = get_option( self::OPTION_PREFIX . 'redirect_uri', '' );
				$old_redirect_uri = is_string( $old_redirect_uri ) ? $old_redirect_uri : '';

				if ( $redirect_uri !== $old_redirect_uri ) {
					$oauth_settings_changed = true;
				}

				update_option( self::OPTION_PREFIX . 'redirect_uri', $redirect_uri, false );
			}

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
		Drivdoli_Drive_Downloads_Lite::instance();
	},
	11
);
