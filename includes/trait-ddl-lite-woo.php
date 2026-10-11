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
			if ( ! $this->user_can_use_picker() ) {
				return $tabs;
			}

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

			if ( ! $this->user_can_use_picker() ) {
				return;
			}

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
			$default_name    = is_string( $default_name ) && '' !== trim( $default_name ) ? trim( $default_name ) : esc_html__( 'Download', 'drive-downloads-lite' );
			$product_default = $product->get_meta( '_drivdoli_download_name', true );
			$product_default = is_string( $product_default ) ? trim( $product_default ) : '';
			$picker_ready    = $this->is_google_picker_ready();

			echo '<div id="ddll-product-settings-panel" class="ddll-product-settings-panel">';
			echo '<header class="ddll-product-settings-panel__header">';
			echo '<span class="ddll-product-settings-panel__icon dashicons dashicons-cloud" aria-hidden="true"></span>';
			echo '<div class="ddll-product-settings-panel__heading">';
			echo '<h3>' . esc_html__( 'Google Drive downloads', 'drive-downloads-lite' ) . '</h3>';
			echo '<p>' . esc_html__( 'Choose how downloads from Google Drive are named for this product.', 'drive-downloads-lite' ) . '</p>';
			echo '</div>';
			echo '<span class="ddll-product-settings-panel__badge">' . esc_html__( 'Lite', 'drive-downloads-lite' ) . '</span>';
			echo '</header>';

			echo '<div class="ddll-product-settings-panel__content">';
			echo '<section class="ddll-product-settings-section">';
			echo '<div class="ddll-product-settings-section__heading">';
			echo '<span class="dashicons dashicons-download" aria-hidden="true"></span>';
			echo '<h4>' . esc_html__( 'Download settings', 'drive-downloads-lite' ) . '</h4>';
			echo '</div>';
			echo '<div class="ddll-product-settings-grid">';

			woocommerce_wp_text_input(
				array(
					'id'            => '_drivdoli_download_name',
					'wrapper_class' => 'ddll-product-field',
					'label'         => esc_html__( 'Default download name', 'drive-downloads-lite' ),
					'desc_tip'      => true,
					'description'   => sprintf(
						/* translators: %s: current global download name. */
						esc_html__( 'Leave empty to use the global default: %s', 'drive-downloads-lite' ),
						$default_name
					),
					'placeholder'   => $default_name,
					'value'         => $product_default,
				)
			);

			echo '</div>';
			echo '</section>';

			$status_class = $picker_ready ? 'is-ready' : 'needs-setup';
			$status_icon  = $picker_ready ? 'dashicons-yes-alt' : 'dashicons-info-outline';
			echo '<div class="ddll-product-picker-status ' . esc_attr( $status_class ) . '">';
			echo '<span class="dashicons ' . esc_attr( $status_icon ) . '" aria-hidden="true"></span>';
			echo '<div>';
			if ( $picker_ready ) {
				echo '<strong>' . esc_html__( 'Google Drive picker ready', 'drive-downloads-lite' ) . '</strong>';
				echo '<p>' . esc_html__( 'Use "Choose from Google Drive" to select existing files or upload new ones. Buyers can only open files shared with them in Google Drive.', 'drive-downloads-lite' ) . '</p>';
				if ( ! $this->can_upload_to_google_drive() ) {
					echo '<p>' . esc_html__( 'To upload files, reconnect your Google account with the drive.file permission in Drive Lite settings.', 'drive-downloads-lite' ) . '</p>';
				}
			} else {
				$settings_url = admin_url( 'admin.php?page=drive-downloads-lite' );
				echo '<strong>' . esc_html__( 'Google Drive setup required', 'drive-downloads-lite' ) . '</strong>';
				echo '<p>' . esc_html__( 'Connect and verify Google Drive before the selector button is shown.', 'drive-downloads-lite' ) . ' ';
				echo '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Open Drive Lite settings', 'drive-downloads-lite' ) . '</a></p>';
			}
			echo '</div>';
			echo '</div>';
			echo '</div>';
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

			// Drive-specific settings require both product edit permission and Picker access.
			if ( ! $this->user_can_use_picker() || ! current_user_can( 'edit_post', $product->get_id() ) ) {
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
