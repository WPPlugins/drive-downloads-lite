<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Drivdoli_Lite_Woo_Trait' ) ) {

	trait Drivdoli_Lite_Woo_Trait {

		/**
		 * Add "Downloads Lite" tab to WooCommerce product data panels.
		 *
		 * @param array $tabs Existing tabs.
		 * @return array
		 */
		public function add_product_data_tab( $tabs ) {
			if ( ! $this->user_can_use_picker() ) {
				return $tabs;
			}

			$tabs['drivdoli_drive'] = array(
				'label'    => esc_html__( 'Downloads Lite', 'drive-downloads-lite' ),
				'target'   => 'drivdoli_drive_data',
				'class'    => array(),
				'priority' => 25,
			);
			return $tabs;
		}

		/**
		 * Present the Pro upgrade in the Lite product panel. Existing per-product
		 * download names remain available to the picker without exposing a
		 * redundant setting or changing existing WooCommerce downloads.
		 */
		public function render_product_picker_panel() {
			global $post;

			if ( ! $this->user_can_use_picker() || ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
				return;
			}

			$product = wc_get_product( $post->ID );
			if ( ! $product ) {
				return;
			}

			$product_default = $product->get_meta( '_drivdoli_download_name', true );
			$product_default = is_string( $product_default ) ? $product_default : '';
			$pro_url         = 'https://drivedownloadspro.com/downloads/drive-pro/';

			echo '<div id="drivdoli_drive_data" class="panel woocommerce_options_panel hidden">';
			// Expose the existing name to the picker only; do not submit or rewrite it.
			echo '<input type="hidden" id="_drivdoli_download_name" value="' . esc_attr( $product_default ) . '" />';
			echo '<div id="ddll-product-settings-panel" class="ddll-product-settings-panel">';
			echo '<header class="ddll-product-settings-panel__header">';
			echo '<span class="ddll-product-settings-panel__icon dashicons dashicons-cloud" aria-hidden="true"></span>';
			echo '<div class="ddll-product-settings-panel__heading">';
			echo '<h3>' . esc_html__( 'More control with Drive Downloads Pro', 'drive-downloads-lite' ) . '</h3>';
			echo '<p>' . esc_html__( 'Automate Google Drive deliveries and manage customer access directly from WooCommerce.', 'drive-downloads-lite' ) . '</p>';
			echo '</div>';
			echo '<span class="ddll-product-settings-panel__badge">' . esc_html__( 'Pro', 'drive-downloads-lite' ) . '</span>';
			echo '</header>';
			echo '<div class="ddll-product-settings-panel__content">';
			echo '<ul class="ddll-product-upgrade-benefits">';
			$benefits = array(
				__( 'Direct downloads through WooCommerce', 'drive-downloads-lite' ),
				__( 'Private Google Drive access for each buyer', 'drive-downloads-lite' ),
				__( 'Automatic access management based on order status', 'drive-downloads-lite' ),
				__( 'Delivery methods and permissions per product', 'drive-downloads-lite' ),
			);
			foreach ( $benefits as $benefit ) {
				echo '<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span>' . esc_html( $benefit ) . '</span></li>';
			}
			echo '</ul>';
			echo '<div class="ddll-product-upgrade-actions">';
			echo '<a class="ddll-product-upgrade-button" href="' . esc_url( $pro_url ) . '" target="_blank" rel="noopener noreferrer">';
			echo esc_html__( 'Explore Drive Downloads Pro', 'drive-downloads-lite' );
			echo '<span class="dashicons dashicons-external" aria-hidden="true"></span></a>';
			echo '</div>';
			echo '</div>';
			echo '</div>';
			echo '</div>';
		}

		/**
		 * Remember native Drive rows by ID and URL so Pro can keep their delivery
		 * when Lite is removed. Both simple products and variations use this hook.
		 */
		public function remember_native_drive_downloads( $product ) {
			if ( ! $product instanceof WC_Product || ! array_key_exists( 'downloads', $product->get_changes() ) ) {
				return;
			}

			$previous = $product->get_data()['downloads'];
			$native = $product->get_meta( '_drivdoli_native_drive_downloads', true );
			$native = is_array( $native ) ? $native : array();
			$updated = array();
			$pro_accounts = $product->get_meta( '_wcgdf_download_connections', true );
			$pro_accounts = is_array( $pro_accounts ) ? $pro_accounts : array();

			foreach ( $product->get_downloads( 'edit' ) as $id => $download ) {
				// An explicit Pro assignment (including the default account) is not
				// a Lite download, even while the Pro editor is unavailable.
				if ( isset( $pro_accounts[ $id ] ) && is_scalar( $pro_accounts[ $id ] ) ) {
					continue;
				}
				$url = $download->get_file();
				if ( ! $this->is_google_drive_download_url( $url ) ) {
					continue;
				}
				$fingerprint = hash( 'sha256', $url );
				if ( ( $native[ $id ] ?? '' ) === $fingerprint
					|| ! isset( $previous[ $id ] ) || $previous[ $id ]->get_file() !== $url ) {
					$updated[ $id ] = $fingerprint;
				}
			}

			if ( $updated !== $native ) {
				if ( $updated ) {
					$product->update_meta_data( '_drivdoli_native_drive_downloads', $updated );
				} else {
					$product->delete_meta_data( '_drivdoli_native_drive_downloads' );
				}
			}
		}

		/**
		 * Force redirect mode for Google Drive URLs so WooCommerce does not try to
		 * proxy remote Drive files through the server.
		 *
		 * @param string $method Current WooCommerce download method.
		 * @param int    $product_id Product ID.
		 * @param string $file_path Download URL/path.
		 * @return string
		 */
		public function force_redirect_for_drive_downloads( $method, $product_id = 0, $file_path = '' ) {
			unset( $product_id );

			$file_path = is_string( $file_path ) ? trim( $file_path ) : '';
			if ( '' === $file_path ) {
				return $method;
			}

			return $this->is_google_drive_download_url( $file_path ) ? 'redirect' : $method;
		}


		/**
		 * Prevent WooCommerce from throwing "Invalid download" when an order save
		 * contains a permission row that has already been revoked or regenerated.
		 *
		 * Only filters the current order form before WooCommerce's native download
		 * metabox save (priority 30); never alters stored permissions or Google Drive.
		 * This also covers an order originally created while Pro was installed.
		 *
		 * @param int $order_id WooCommerce order ID.
		 * @return void
		 */
		public function validate_order_download_permissions_before_save( $order_id ) {
			if ( ! is_admin() || ! isset( $_POST['permission_id'] ) || ! function_exists( 'wc_get_order' ) ) {
				return;
			}

			$order_id = absint( $order_id );
			if ( ! $order_id || ! current_user_can( 'edit_shop_orders' ) || ! wc_get_order( $order_id ) ) {
				return;
			}

			$nonce = isset( $_POST['woocommerce_meta_nonce'] ) && is_scalar( $_POST['woocommerce_meta_nonce'] )
				? sanitize_text_field( wp_unslash( (string) $_POST['woocommerce_meta_nonce'] ) )
				: '';
			if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) ) {
				return;
			}

			// WooCommerce indexes all three arrays using the permission row key.
			// Never pass a malformed form into that native loop.
			if ( ! is_array( $_POST['permission_id'] )
				|| ! isset( $_POST['downloads_remaining'], $_POST['access_expires'] )
				|| ! is_array( $_POST['downloads_remaining'] )
				|| ! is_array( $_POST['access_expires'] )
			) {
				unset( $_POST['permission_id'] );
				return;
			}

			if ( empty( $_POST['permission_id'] ) ) {
				unset( $_POST['permission_id'] );
				return;
			}

			// Native WooCommerce data-store lookup respects HPOS and ensures that
			// an ID belongs to the order being edited, not a different order.
			try {
				$store        = WC_Data_Store::load( 'customer-download' );
				$existing_ids = $store->get_downloads( array( 'order_id' => $order_id, 'return' => 'ids' ) );
			} catch ( Throwable $error ) {
				$this->log_skipped_order_download_permissions( $order_id, 'lookup_error' );
				unset( $_POST['permission_id'] );
				return;
			}

			global $wpdb;
			if ( ! is_array( $existing_ids ) || ( isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error ) ) {
				$this->log_skipped_order_download_permissions( $order_id, 'lookup_unavailable' );
				unset( $_POST['permission_id'] );
				return;
			}

			$allowed = array_fill_keys( array_filter( array_map( 'absint', $existing_ids ) ), true );
			$seen    = array();
			$skipped = 0;
			$permissions = array();
			$remaining   = array();
			$expires     = array();

			foreach ( $_POST['permission_id'] as $index => $raw_id ) {
				$valid_index = is_int( $index ) && 0 <= $index;
				$valid_id    = is_scalar( $raw_id ) && ctype_digit( (string) $raw_id ) && 0 < absint( $raw_id );
				$id          = $valid_id ? absint( $raw_id ) : 0;
				$count       = $_POST['downloads_remaining'][ $index ] ?? null;
				$date        = $_POST['access_expires'][ $index ] ?? '';
				if ( ! $valid_index || ! $valid_id || ! isset( $allowed[ $id ] ) || isset( $seen[ $id ] )
					|| ! is_string( $count ) || ( '' !== $count && ! ctype_digit( $count ) )
					|| ! is_string( $date ) || ( '' !== $date && false === strtotime( $date ) )
				) {
					++$skipped;
					continue;
				}
				$seen[ $id ]   = true;
				$permissions[] = $id;
				$remaining[]   = $count;
				$expires[]     = $date;
			}

			// WooCommerce iterates to the largest index, so give it dense arrays.
			if ( $permissions ) {
				$_POST['permission_id']       = $permissions;
				$_POST['downloads_remaining'] = $remaining;
				$_POST['access_expires']      = $expires;
			} else {
				unset( $_POST['permission_id'] );
			}

			if ( $skipped ) {
				$this->log_skipped_order_download_permissions( $order_id, 'invalid_rows', $skipped );
			}
		}

		/**
		 * Emit an operational warning without exposing download URLs or credentials.
		 *
		 * @param int    $order_id Order ID.
		 * @param string $reason Diagnostic category.
		 * @param int    $count   Skipped rows.
		 * @return void
		 */
		private function log_skipped_order_download_permissions( $order_id, $reason, $count = 0 ) {
			if ( ! function_exists( 'wc_get_logger' ) ) {
				return;
			}
			wc_get_logger()->warning(
				sprintf( 'Order #%d: WooCommerce download form validation skipped (%s, %d rows). Stored permissions unchanged.', absint( $order_id ), sanitize_key( $reason ), absint( $count ) ),
				array( 'source' => 'drive-downloads-lite' )
			);
		}

		/**
		 * Check whether a URL points to Google Drive/Docs hosted content.
		 *
		 * @param string $url URL to check.
		 * @return bool
		 */
		protected function is_google_drive_download_url( $url ) {
			$host = wp_parse_url( (string) $url, PHP_URL_HOST );
			$host = is_string( $host ) ? strtolower( $host ) : '';
			$host = preg_replace( '/^www\./', '', $host );

			if ( '' === $host ) {
				return false;
			}

			if ( in_array( $host, array( 'drive.google.com', 'docs.google.com' ), true ) ) {
				return true;
			}

			return (bool) preg_match( '/(^|\.)googleusercontent\.com$/', $host );
		}
		}
	}
