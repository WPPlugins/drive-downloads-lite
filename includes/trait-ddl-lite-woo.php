<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Drivdoli_Lite_Woo_Trait' ) ) {

	trait Drivdoli_Lite_Woo_Trait {

		/**
		 * Add "Drive Lite" tab to WooCommerce product data panels.
		 *
		 * @param array $tabs Existing tabs.
		 * @return array
		 */
		public function add_product_data_tab( $tabs ) {
			$tabs['drivdoli_drive'] = array(
				'label'    => esc_html__( 'Drive Lite', 'drive-downloads-lite' ),
				'target'   => 'drivdoli_drive_data',
				'class'    => array(),
				'priority' => 25,
			);
			return $tabs;
		}

		/**
		 * Render Drive Lite product options panel.
		 */
		public function render_product_picker_panel() {
			global $post;

			if ( ! $post || 'product' !== $post->post_type ) {
				return;
			}

			echo '<div id="drivdoli_drive_data" class="panel woocommerce_options_panel hidden">';

			$product = wc_get_product( $post->ID );
			if ( ! $product ) {
				echo '</div>';
				return;
			}

			$default_name    = get_option( Drivdoli_Drive_Downloads_Lite::OPTION_PREFIX . 'default_download_name', esc_html__( 'Download', 'drive-downloads-lite' ) );
			$product_default = $product->get_meta( '_drivdoli_download_name', true );
			$product_default = is_string( $product_default ) && '' !== $product_default ? $product_default : $default_name;

			echo '<div class="options_group">';

			woocommerce_wp_text_input(
				array(
					'id'          => '_drivdoli_download_name',
					'label'       => esc_html__( 'Default download name', 'drive-downloads-lite' ),
					'desc_tip'    => true,
					'description' => esc_html__( 'This name will be used for new Google Drive downloads added to this product.', 'drive-downloads-lite' ),
					'value'       => $product_default,
				)
			);

			echo '<p class="form-field">';
			if ( $this->is_google_picker_ready() ) {
				echo '<em>' . esc_html__( 'Use the "Choose from Google Drive" button in the product downloads table to add public Google Drive links.', 'drive-downloads-lite' ) . '</em>';
			} else {
				$settings_url = admin_url( 'admin.php?page=drive-downloads-lite' );
				echo '<em>' . esc_html__( 'Connect and verify Google Drive in Drive Lite settings before the selector button is shown.', 'drive-downloads-lite' ) . '</em> ';
				echo '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Open Drive Lite settings', 'drive-downloads-lite' ) . '</a>';
			}
			echo '</p>';

			echo '</div>';

			echo '</div>';
		}

		/**
		 * Save Drive Lite product options.
		 *
		 * @param WC_Product $product Product being saved.
		 */
		public function save_product_picker_options( $product ) {
			if ( ! $product instanceof WC_Product ) {
				return;
			}

			// Check WooCommerce product meta nonce.
			if ( ! isset( $_POST['woocommerce_meta_nonce'] ) ) {
				return;
			}

			$meta_nonce = sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) );
			if ( ! wp_verify_nonce( $meta_nonce, 'woocommerce_save_data' ) ) {
				return;
			}

			// Check current user permissions.
			if ( ! current_user_can( 'edit_product', $product->get_id() ) ) {
				// Alternativa: current_user_can( 'edit_post', $product->get_id() ).
				return;
			}

			$product_default = '';
			if ( isset( $_POST['_drivdoli_download_name'] ) ) {
				$product_default = sanitize_text_field( wp_unslash( $_POST['_drivdoli_download_name'] ) );
			}

			if ( '' !== $product_default ) {
				$product->update_meta_data( '_drivdoli_download_name', $product_default );
			} else {
				$product->delete_meta_data( '_drivdoli_download_name' );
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
