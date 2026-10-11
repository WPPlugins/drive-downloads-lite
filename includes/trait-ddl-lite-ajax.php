<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Drivdoli_Lite_Ajax_Trait' ) ) {

	trait Drivdoli_Lite_Ajax_Trait {

		/**
		 * AJAX: Get connection status for the settings screen.
		 */
		public function ajax_get_connection_status() {
			check_ajax_referer( 'drivdoli_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( esc_html__( 'You do not have sufficient permissions.', 'drive-downloads-lite' ) );
			}

			$now           = time();
			$refresh_token = $this->get_refresh_token();
			$has_refresh   = '' !== $refresh_token;
			$connected     = $has_refresh;
			$expires_at    = (int) get_option( self::OPTION_PREFIX . 'oauth_expires_at', 0 );

			$data = array(
				'connected'         => $connected,
				'has_refresh_token' => $has_refresh,
				'token_expires'     => esc_html__( 'No active token', 'drive-downloads-lite' ),
				'user'              => array(
					'name'  => '',
					'email' => '',
					'photo' => '',
				),
			);

			if ( $expires_at > $now ) {
				$minutes = max( 1, (int) round( ( $expires_at - $now ) / 60 ) );
				$data['token_expires'] = sprintf(
					/* translators: %d: number of minutes until the token expires. */
					esc_html(
						_n(
							'Expires in %d minute',
							'Expires in %d minutes',
							$minutes,
							'drive-downloads-lite'
						)
					),
					$minutes
				);
			} elseif ( $connected ) {
				$data['token_expires'] = esc_html__( 'Expired (it will refresh automatically)', 'drive-downloads-lite' );
			}

			if ( $connected ) {
				$user = $this->get_drive_user_info();
				if ( ! is_wp_error( $user ) && is_array( $user ) && ! empty( $user ) ) {
					update_option( self::OPTION_PREFIX . 'connection_verified', 1, false );
					$data['user'] = array(
						'name'  => isset( $user['displayName'] ) ? sanitize_text_field( (string) $user['displayName'] ) : '',
						'email' => isset( $user['emailAddress'] ) ? sanitize_email( (string) $user['emailAddress'] ) : '',
						'photo' => isset( $user['photoLink'] ) ? esc_url_raw( (string) $user['photoLink'] ) : '',
					);
				} else {
					delete_option( self::OPTION_PREFIX . 'connection_verified' );
					$data['connected'] = false;
				}
			} else {
				delete_option( self::OPTION_PREFIX . 'connection_verified' );
			}

			wp_send_json_success( $data );
		}

		/**
		 * AJAX: Disconnect from Google (revoke + clear tokens).
		 */
		public function ajax_disconnect() {
			check_ajax_referer( 'drivdoli_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( esc_html__( 'You do not have sufficient permissions.', 'drive-downloads-lite' ) );
			}

			$token = $this->get_refresh_token();
			if ( '' === $token ) {
				$access_token = $this->get_access_token();
				$token        = is_wp_error( $access_token ) ? '' : (string) $access_token;
			}

			if ( '' !== $token ) {
				$this->revoke_token( $token );
			}

			$this->clear_tokens();

			wp_send_json_success(
				array(
					'connected' => false,
				)
			);
		}

		/**
		 * AJAX: Config for Google Drive Picker in product editor.
		 */
		public function ajax_get_picker_config() {
			check_ajax_referer( 'drivdoli_picker_nonce', 'nonce' );

			$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

			if (
				! $this->user_can_use_picker()
				|| ! $post_id
				|| 'product' !== get_post_type( $post_id )
				|| ! current_user_can( 'edit_post', $post_id )
			) {
				wp_send_json_error( esc_html__( 'You do not have sufficient permissions.', 'drive-downloads-lite' ) );
			}

			if ( ! $this->is_google_picker_ready() ) {
				wp_send_json_error(
					esc_html__( 'Google Drive is not fully configured or connected. Complete the setup in Drive Lite settings.', 'drive-downloads-lite' )
				);
			}

			$now        = time();
			$expires_at = (int) get_option( self::OPTION_PREFIX . 'oauth_expires_at', 0 );

			// Refresh the access token when fewer than two minutes remain.
			if ( $expires_at - $now <= 120 ) {
				$refreshed = $this->refresh_access_token();
				if ( is_wp_error( $refreshed ) ) {
					$msg = (string) $refreshed->get_error_message();
					wp_send_json_error(
						'' !== $msg ? $msg : esc_html__( 'Could not refresh the access token.', 'drive-downloads-lite' )
					);
				}
			}

			$access_token = $this->get_access_token();
			if ( is_wp_error( $access_token ) ) {
				$msg = (string) $access_token->get_error_message();
				wp_send_json_error(
					'' !== $msg ? $msg : esc_html__( 'Could not obtain a valid access token.', 'drive-downloads-lite' )
				);
			}

			$access_token = (string) $access_token;
			if ( '' === $access_token ) {
				wp_send_json_error(
					esc_html__( 'Empty access token received from Google.', 'drive-downloads-lite' )
				);
			}

			$api_key = $this->get_picker_api_key();
			if ( '' === $api_key ) {
				wp_send_json_error(
					esc_html__( 'The API key is not configured.', 'drive-downloads-lite' )
				);
			}

			wp_send_json_success(
				array(
					'accessToken' => $access_token,
					'apiKey'      => $api_key,
					'appId'       => $this->get_picker_app_id(),
					'canUpload'   => $this->can_upload_to_google_drive(),
				)
			);
		}
	}
}
