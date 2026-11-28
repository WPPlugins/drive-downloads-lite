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
				wp_send_json_error( esc_html__( 'You do not have sufficient permissions.', 'drive-downloads-lite' ), 403 );
			}
			wp_send_json_success( $this->get_verified_connection_status() );
		}

		/**
		 * AJAX: A manual, real Google Drive API connection check.
		 * Never changes the selected account or sharing configuration.
		 */
		public function ajax_test_connection() {
			check_ajax_referer( 'drivdoli_admin_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( esc_html__( 'You do not have sufficient permissions.', 'drive-downloads-lite' ), 403 );
			}
			$user = $this->ddll_verify_renewal_and_drive();
			if ( is_wp_error( $user ) ) {
				wp_send_json_error( array(
					'message'   => $user->get_error_message(),
					'reconnect' => in_array( $user->get_error_code(), array( 'invalid_client', 'invalid_grant', 'no_refresh_token', 'missing_credentials', 'metadata_scope_required' ), true ),
				) );
			}
			$this->cache_verified_drive_user( $user['profile'] );
			$data = array(
				'connected'         => true,
				'verified'          => true,
				'picker_ready'      => true,
				'can_upload'        => $this->can_upload_to_google_drive() && $this->has_drive_write_scope( $user['scope'] ),
				'has_refresh_token' => true,
				'token_expires'     => $this->get_connection_token_expiry_label( true ),
				'user'              => $this->get_cached_drive_user_info(),
			);
			wp_send_json_success( $data );
		}

		/**
		 * Check both token renewal and Drive access without replacing or revoking
		 * the stored OAuth tokens. A valid, cached access token alone is not enough.
		 *
		 * @return array|WP_Error Account data on success.
		 */
		protected function ddll_verify_renewal_and_drive() {
			$refresh = $this->get_refresh_token();
			$client_id = $this->get_oauth_client_id();
			$stored_secret = (string) get_option( self::OPTION_PREFIX . 'gsec', '' );
			$client_secret = trim( (string) $this->decrypt( $stored_secret ) );
			if ( '' === $refresh ) {
				return new WP_Error( 'no_refresh_token', __( 'No refresh token is stored. Please reconnect your Google Drive account.', 'drive-downloads-lite' ) );
			}
			if ( '' === $client_id || '' === $client_secret ) {
				return new WP_Error( 'missing_credentials', __( 'The Client ID or Client Secret is not configured. Add the missing credentials on the settings page.', 'drive-downloads-lite' ) );
			}

			$response = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
				'headers'   => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'      => array(
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'refresh_token' => $refresh,
					'grant_type'    => 'refresh_token',
				),
				'timeout'   => 18,
				'sslverify' => true,
			) );

			if ( is_wp_error( $response ) ) {
				return $this->ddll_renewal_test_failure( __( 'Google could not check token renewal right now. Try again later.', 'drive-downloads-lite' ) );
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$payload = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( 200 !== $status || ! is_array( $payload ) || empty( $payload['access_token'] ) || ! is_string( $payload['access_token'] ) ) {
				$error_code = is_array( $payload ) && isset( $payload['error'] ) && is_string( $payload['error'] ) ? $payload['error'] : '';
				if ( 'invalid_client' === $error_code || 401 === $status ) {
					return $this->ddll_renewal_test_failure( __( 'Google rejected the saved Client ID or Client Secret. Check your credentials and reconnect.', 'drive-downloads-lite' ), 'invalid_client' );
				} elseif ( 'invalid_grant' === $error_code ) {
					return $this->ddll_renewal_test_failure( __( 'Google authorization is no longer valid. Reconnect your account.', 'drive-downloads-lite' ), 'invalid_grant' );
				}
				return $this->ddll_renewal_test_failure( __( 'Google could not check token renewal right now. Try again later.', 'drive-downloads-lite' ) );
			}

			$scope = isset( $payload['scope'] ) && is_string( $payload['scope'] )
				? $payload['scope']
				: get_option( self::OPTION_PREFIX . 'oauth_scope', '' );
			if ( ! $this->is_google_picker_ready() || ! $this->has_drive_metadata_scope( $scope ) ) {
				return new WP_Error( 'metadata_scope_required', __( 'Reconnect Google Drive to grant permission to browse files and folders.', 'drive-downloads-lite' ) );
			}

			$profile = $this->ddll_probe_drive_token( $payload['access_token'] );
			if ( is_wp_error( $profile ) ) {
				return new WP_Error( 'drive_access_failed', __( 'Token renewal succeeded, but Google Drive access failed. Check your account permissions.', 'drive-downloads-lite' ) );
			}
			$listing = wp_remote_get(
				'https://www.googleapis.com/drive/v3/files?pageSize=1&fields=files(id)',
				array(
					'headers'   => array( 'Authorization' => 'Bearer ' . $payload['access_token'] ),
					'timeout'   => 10,
					'sslverify' => true,
				)
			);
			$files = is_wp_error( $listing ) ? null : json_decode( (string) wp_remote_retrieve_body( $listing ), true );
			if ( is_wp_error( $listing ) || 200 !== (int) wp_remote_retrieve_response_code( $listing ) || ! isset( $files['files'] ) || ! is_array( $files['files'] ) ) {
				return new WP_Error( 'drive_list_failed', __( 'Token renewal succeeded, but the explorer could not list files in Google Drive.', 'drive-downloads-lite' ) );
			}
			return array( 'profile' => $profile, 'scope' => $scope );
		}

		/**
		 * Diagnose stale cached access separately without refreshing tokens.
		 */
		protected function ddll_renewal_test_failure( $message, $code = 'oauth_renewal_failed' ) {
			$expires = (int) get_option( self::OPTION_PREFIX . 'oauth_expires_at', 0 );
			$enc = (string) get_option( self::OPTION_PREFIX . 'oauth_access_token', '' );
			if ( $expires > time() + 30 && '' !== $enc ) {
				$token = (string) $this->decrypt( $enc );
				if ( '' !== $token && ! is_wp_error( $this->ddll_probe_drive_token( $token ) ) ) {
					return new WP_Error( $code, __( 'Google Drive currently works with the existing token, but future token renewal failed.', 'drive-downloads-lite' ) . ' ' . $message );
				}
			}
			return new WP_Error( $code, $message );
		}

		/**
		 * Read only account metadata from Google Drive with an explicit token.
		 * Does not call get_access_token(), so it cannot trigger token persistence.
		 */
		protected function ddll_probe_drive_token( $token ) {
			$response = wp_remote_get(
				'https://www.googleapis.com/drive/v3/about?fields=user(displayName,emailAddress,photoLink)',
				array(
					'headers'   => array( 'Authorization' => 'Bearer ' . $token ),
					'timeout'   => 12,
					'sslverify' => true,
				)
			);
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				return new WP_Error( 'drive_probe_failed', __( 'Google Drive access could not be verified.', 'drive-downloads-lite' ) );
			}
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $body ) || ! isset( $body['user'] ) || ! is_array( $body['user'] ) ) {
				return new WP_Error( 'drive_probe_failed', __( 'Google Drive access could not be verified.', 'drive-downloads-lite' ) );
			}
			return $body['user'];
		}

		/**
		 * Return the connected profile, keeping the last verified details when
		 * Google is temporarily unreachable. Do not mark a transient error as a
		 * revoked authorization or erase the OAuth credentials.
		 *
		 * @return array
		 */
		protected function get_verified_connection_status() {
			$connected  = '' !== $this->get_refresh_token();
			$data = array(
				'connected'         => $connected,
				'verified'          => false,
				'picker_ready'      => $connected && $this->is_google_picker_ready(),
				'reconnect'         => false,
				'has_refresh_token' => $connected,
				'token_expires'     => $this->get_connection_token_expiry_label( $connected ),
				'user'              => $connected ? $this->get_cached_drive_user_info() : array(),
			);
			if ( ! $connected ) {
				return $data;
			}

			$user = $this->get_drive_user_info();
			$data['picker_ready'] = $this->is_google_picker_ready();
			if ( ! is_wp_error( $user ) && is_array( $user ) ) {
				$verified = $this->cache_verified_drive_user( $user );
				if ( ! empty( $verified ) ) {
					$data['user']     = $verified;
					$data['verified']      = true;
					$data['token_expires'] = $this->get_connection_token_expiry_label( true );
					return $data;
				}
			}
			// A failed refresh can invalidate an authorization (invalid_grant).
			// Re-read tokens before reporting a still-connected state.
			if ( '' === $this->get_refresh_token() ) {
				$data['connected']         = false;
				$data['has_refresh_token'] = false;
				$data['user']              = array();
				$data['reconnect']         = true;
			} elseif ( is_wp_error( $user ) && 'invalid_client' === $user->get_error_code() ) {
				$data['reconnect'] = true;
			}
			$data['token_expires'] = $this->get_connection_token_expiry_label( $data['connected'] );
			$data['error'] = is_wp_error( $user )
				? sanitize_text_field( (string) $user->get_error_message() )
				: esc_html__( 'Could not verify the Google Drive connection.', 'drive-downloads-lite' );
			return $data;
		}

		/**
		 * Human-readable status after any automatic OAuth token refresh.
		 *
		 * @param bool $connected Whether a refresh token remains stored.
		 * @return string
		 */
		protected function get_connection_token_expiry_label( $connected ) {
			if ( ! $connected ) {
				return esc_html__( 'No active token', 'drive-downloads-lite' );
			}
			$remaining = (int) get_option( self::OPTION_PREFIX . 'oauth_expires_at', 0 ) - time();
			if ( $remaining <= 0 ) {
				return esc_html__( 'Expired (it will refresh automatically)', 'drive-downloads-lite' );
			}
			$minutes = max( 1, (int) round( $remaining / 60 ) );
			return sprintf(
				/* translators: %d: number of minutes until the token expires. */
				esc_html( _n( 'Expires in %d minute', 'Expires in %d minutes', $minutes, 'drive-downloads-lite' ) ),
				$minutes
			);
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

			$shared = '' !== $token && $this->shares_oauth_client_with_pro();
			$revoked = '' === $token || ( ! $shared && $this->revoke_token( $token ) );
			$warning = '';
			if ( $shared ) {
				$warning = __( 'Lite was disconnected locally. Google authorization was kept because Pro uses the same OAuth client.', 'drive-downloads-lite' );
			} elseif ( ! $revoked ) {
				$warning = __( 'Disconnected from this website. Google could not confirm that access was revoked. Review connected apps in your Google Account.', 'drive-downloads-lite' );
			}

			// Always remove local access at the administrator's request. If the
			// remote revocation failed, disclose that Google may still authorize
			// the OAuth app instead of incorrectly claiming full revocation.
			$this->clear_tokens();

			wp_send_json_success(
				array(
					'connected' => false,
					'warning'   => $warning,
				)
			);
		}

		/**
		 * AJAX: Config for Google Drive Picker in product editor.
		 */
		public function ajax_get_picker_config() {
			check_ajax_referer( 'drivdoli_picker_nonce', 'nonce' );

			$this->verify_picker_product_request();

			if ( ! $this->is_google_picker_ready() ) {
				wp_send_json_error(
					array(
						'message'   => __( 'Google Drive is not fully configured or connected. Complete the setup in Downloads Lite settings.', 'drive-downloads-lite' ),
						'reconnect' => true,
					)
				);
			}

			$now        = time();
			$expires_at = (int) get_option( self::OPTION_PREFIX . 'oauth_expires_at', 0 );

			// Refresh on near-expiry or after an authenticated Google 401 response.
			$force_refresh = isset( $_POST['force_refresh'] ) && is_scalar( $_POST['force_refresh'] )
				&& '1' === sanitize_text_field( wp_unslash( (string) $_POST['force_refresh'] ) );
			$access_token = $force_refresh || $expires_at - $now <= 120
				? $this->refresh_access_token()
				: $this->get_access_token();
			if ( is_wp_error( $access_token ) ) {
				$msg = (string) $access_token->get_error_message();
				wp_send_json_error(
					array(
						'message'   => '' !== $msg ? $msg : __( 'Could not obtain a valid access token.', 'drive-downloads-lite' ),
						'reconnect' => in_array( $access_token->get_error_code(), array( 'invalid_client', 'invalid_grant', 'missing_credentials', 'no_refresh_token' ), true ),
					)
				);
			}

			// A refresh can replace the stored OAuth scopes before the picker opens.
			if ( ! $this->has_drive_metadata_scope( get_option( self::OPTION_PREFIX . 'oauth_scope', '' ) ) ) {
				wp_send_json_error( array(
					'message'   => __( 'Reconnect Google Drive to grant permission to browse files and folders.', 'drive-downloads-lite' ),
					'reconnect' => true,
				) );
			}

			$access_token = (string) $access_token;
			if ( '' === $access_token ) {
				wp_send_json_error(
					esc_html__( 'Empty access token received from Google.', 'drive-downloads-lite' )
				);
			}

			wp_send_json_success(
				array(
					'accessToken' => $access_token,
					'canUpload'   => $this->can_upload_to_google_drive(),
				)
			);
		}

		/**
		 * Preview WooCommerce's native directory rules for new Drive links.
		 * The native product save remains the source of truth.
		 */
		public function ajax_check_download_locations() {
			check_ajax_referer( 'drivdoli_picker_nonce', 'nonce' );
			$this->verify_picker_product_request();

			$urls = isset( $_POST['urls'] ) && is_array( $_POST['urls'] ) ? wp_unslash( $_POST['urls'] ) : array();
			if ( empty( $urls ) || count( $urls ) > 100 ) {
				wp_send_json_error( __( 'Invalid Google Drive file or folder.', 'drive-downloads-lite' ), 400 );
			}

			foreach ( $urls as $url ) {
				if ( ! is_string( $url ) || strlen( $url ) > 4096 || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! $this->is_google_drive_download_url( $url ) ) {
					wp_send_json_error( __( 'Invalid Google Drive file or folder.', 'drive-downloads-lite' ), 400 );
				}
			}

			$register_class = \Automattic\WooCommerce\Internal\ProductDownloads\ApprovedDirectories\Register::class;
			$url_class      = \Automattic\WooCommerce\Internal\Utilities\URL::class;
			$blocked        = array();
			try {
				if ( class_exists( $register_class ) && class_exists( $url_class ) && function_exists( 'wc_get_container' ) ) {
					$register    = wc_get_container()->get( $register_class );
					$can_approve = is_multisite() ? current_user_can( 'manage_sites' ) : current_user_can( 'manage_options' );
					if ( $register_class::MODE_ENABLED === $register->get_mode() ) {
						foreach ( $urls as $url ) {
							if ( $register->is_valid_path( $url ) ) {
								continue;
							}
							$directory = ( new $url_class( $url ) )->get_parent_url();
							if ( false === $directory ) {
								$blocked[] = $url;
							} elseif ( ! $can_approve || $register->get_by_url( $directory ) ) {
								$blocked[] = $directory;
							}
						}
					}
				}
			} catch ( \Throwable $error ) {
				// Keep WooCommerce's normal save validation available if its preflight API changes.
				wp_send_json_success( array( 'warning' => __( 'WooCommerce could not check the download locations. Review any errors when saving the product.', 'drive-downloads-lite' ) ) );
			}

			$message = $blocked
				? sprintf(
					/* translators: %s: list of Google Drive directory URLs. */
					__( 'Ask an administrator to approve these locations under WooCommerce → Settings → Products → Approved Download Directories, then try again: %s', 'drive-downloads-lite' ),
					implode( ', ', array_unique( $blocked ) )
				)
				: '';
			wp_send_json_success( array( 'blocked' => $message ) );
		}

		private function verify_picker_product_request() {
			$post_id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] )
				? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

			if (
				! $this->user_can_use_picker()
				|| ! $post_id
				|| 'product' !== get_post_type( $post_id )
				|| ! current_user_can( 'edit_post', $post_id )
			) {
				wp_send_json_error( esc_html__( 'You do not have sufficient permissions.', 'drive-downloads-lite' ) );
			}
		}
	}
}
