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
					'description' => esc_html__( 'This name will be used when adding Google Drive downloads to this product.', 'drive-downloads-lite' ),
					'value'       => $product_default,
				)
			);

			echo '<p class="form-field">';
			echo '<em>' . esc_html__( 'Use the "Choose from Google Drive" button in the product downloads table to insert public links from Drive.', 'drive-downloads-lite' ) . '</em>';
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
	}
}
