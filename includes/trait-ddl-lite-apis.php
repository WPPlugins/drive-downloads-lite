<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Drivdoli_Lite_Apis_Trait' ) ) {

	trait Drivdoli_Lite_Apis_Trait {

		/**
		 * Whether authenticated encryption is available for sensitive values.
		 *
		 * @return bool
		 */
		protected function has_secure_encryption() {
			if ( ! $this->encryption_key ) {
				return false;
			}

			if ( function_exists( 'sodium_crypto_secretbox' ) ) {
				return true;
			}

			if ( function_exists( 'openssl_encrypt' ) ) {
				$iv_length = openssl_cipher_iv_length( self::ENCRYPTION_METHOD );
				return false !== $iv_length && $iv_length > 0;
			}

			return false;
		}

		/**
		 * Upgrade legacy base64-only sensitive values when secure encryption exists.
		 *
		 * @return void
		 */
		protected function migrate_legacy_sensitive_options() {
			if ( ! $this->has_secure_encryption() ) {
				return;
			}

			foreach ( array( 'gsec', 'oauth_access_token', 'oauth_refresh_token' ) as $suffix ) {
				$option = self::OPTION_PREFIX . $suffix;
				$value  = get_option( $option, '' );
				if ( ! is_string( $value ) || 0 !== strpos( $value, 'base64:' ) ) {
					continue;
				}

				$plain = $this->decrypt( $value );
				$secure = '' !== $plain ? $this->encrypt( $plain ) : '';
				if ( '' !== $secure && 0 !== strpos( $secure, 'base64:' ) ) {
					update_option( $option, $secure, false );
				}
			}
		}

		/**
		 * Encrypt string data for secure storage.
		 *
		 * @param string $data Plain string.
		 * @return string Encrypted/base64 string.
		 */
		protected function encrypt( $data ) {
			if ( '' === $data || null === $data ) {
				return '';
			}

			$data = (string) $data;

			if ( function_exists( 'sodium_crypto_secretbox' ) && $this->encryption_key ) {
				try {
					$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
					$key   = hash( 'sha256', (string) $this->encryption_key, true );
					$key   = substr( $key, 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
					$data  = sodium_crypto_secretbox( $data, $nonce, $key );

					return 'sodium:' . base64_encode( $nonce . $data );
				} catch ( Throwable $e ) {
					// Continue with OpenSSL.
				}
			}

			if ( function_exists( 'openssl_encrypt' ) && $this->encryption_key ) {
				$iv_length = openssl_cipher_iv_length( self::ENCRYPTION_METHOD );
				if ( false !== $iv_length && $iv_length > 0 ) {
					try {
						$iv = random_bytes( $iv_length );
					} catch ( Throwable $e ) {
						$iv = '';
					}

					if ( '' !== $iv ) {
						$tag    = '';
						$cipher = openssl_encrypt(
							$data,
							self::ENCRYPTION_METHOD,
							$this->encryption_key,
							OPENSSL_RAW_DATA,
							$iv,
							$tag
						);

						if ( false !== $cipher && 16 === strlen( $tag ) ) {
							return 'openssl:' . base64_encode( $iv . $tag . $cipher );
						}
					}
				}
			}

			// Never create new reversible plaintext storage for credentials or tokens.
			return '';
		}

		/**
		 * Decrypt encrypted data.
		 *
		 * @param string $encrypted_data Encrypted/base64 string.
		 * @return string Plain string or empty string.
		 */
		protected function decrypt( $encrypted_data ) {
			if ( '' === $encrypted_data || null === $encrypted_data || ! is_string( $encrypted_data ) ) {
				return '';
			}

			$format  = 'legacy';
			$payload = $encrypted_data;

			foreach ( array( 'sodium', 'openssl', 'base64' ) as $known_format ) {
				$prefix = $known_format . ':';
				if ( 0 === strpos( $encrypted_data, $prefix ) ) {
					$format  = $known_format;
					$payload = substr( $encrypted_data, strlen( $prefix ) );
					break;
				}
			}

			$raw = base64_decode( $payload, true );
			if ( false === $raw ) {
				return '';
			}

			if ( 'base64' === $format ) {
				return $raw;
			}

			// During an optional migration, try the active key first, then the
			// original database key. Both paths authenticate the ciphertext.
			$keys = array( $this->encryption_key );
			if ( is_string( $this->legacy_encryption_key ) && 32 === strlen( $this->legacy_encryption_key ) ) {
				$keys[] = $this->legacy_encryption_key;
			}

			foreach ( $keys as $decryption_key ) {
				if ( ! is_string( $decryption_key ) || 32 !== strlen( $decryption_key ) ) {
					continue;
				}

				if ( in_array( $format, array( 'sodium', 'legacy' ), true ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
					if ( strlen( $raw ) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
						$nonce      = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
						$ciphertext = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
						$key        = substr( hash( 'sha256', $decryption_key, true ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
						$plain      = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
						if ( false !== $plain ) {
							return $plain;
						}
					}
				}

				if ( in_array( $format, array( 'openssl', 'legacy' ), true ) && function_exists( 'openssl_decrypt' ) ) {
					$iv_length = openssl_cipher_iv_length( self::ENCRYPTION_METHOD );
					if ( false !== $iv_length && $iv_length > 0 && strlen( $raw ) > $iv_length + 16 ) {
						$iv         = substr( $raw, 0, $iv_length );
						$tag        = substr( $raw, $iv_length, 16 );
						$ciphertext = substr( $raw, $iv_length + 16 );
						$options    = 'legacy' === $format ? 0 : OPENSSL_RAW_DATA;
						$plain      = openssl_decrypt( $ciphertext, self::ENCRYPTION_METHOD, $decryption_key, $options, $iv, $tag );
						if ( false !== $plain ) {
							return $plain;
						}
					}
				}
			}

			if ( 'sodium' === $format || 'openssl' === $format ) {
				return '';
			}

			// Support legacy plain base64 values, including UTF-8, but never return binary ciphertext.
			if (
				'legacy' === $format
				&& 1 === preg_match( '//u', $raw )
				&& 0 === preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $raw )
			) {
				return $raw;
			}

			return '';
		}

		/**
		 * OAuth client id from options.
		 *
		 * @return string
		 */
		protected function get_oauth_client_id() {
			$client_id = get_option( self::OPTION_PREFIX . 'client_id' );
			$client_id = is_string( $client_id ) ? trim( $client_id ) : '';
			return $client_id;
		}

		/**
		 * Default redirect URI for OAuth callback.
		 *
		 * @return string
		 */
		protected function get_default_redirect_uri() {
			return admin_url( 'admin-post.php?action=wcgdf_oauth_callback' );
		}


		/**
		 * Legacy redirect URI accepted during migration from versions before 2.2.1.
		 *
		 * @return string
		 */
		protected function get_legacy_redirect_uri() {
			return admin_url( 'admin-post.php?action=drivdoli_oauth_callback' );
		}

		/**
		 * Fixed Pro-compatible redirect URI used for OAuth.
		 *
		 * @return string
		 */
		protected function get_redirect_uri() {
			if ( is_string( $this->oauth_redirect_uri_override ) && '' !== $this->oauth_redirect_uri_override ) {
				return $this->oauth_redirect_uri_override;
			}

			return $this->get_default_redirect_uri();
		}

		/**
		 * OAuth scope for Picker-selected files only.
		 *
		 * @return string
		 */
		protected function get_oauth_scope() {
			return 'https://www.googleapis.com/auth/drive.file https://www.googleapis.com/auth/drive.metadata.readonly';
		}

		protected function has_oauth_credentials() {
			return '' !== $this->get_oauth_client_id()
				&& '' !== $this->decrypt( (string) get_option( self::OPTION_PREFIX . 'gsec', '' ) );
		}

		public function handle_connect_request() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'drive-downloads-lite' ) );
			}
			check_admin_referer( 'drivdoli_connect' );
			$url = $this->has_oauth_credentials() ? $this->get_authorization_url() : '';
			if ( '' === $url ) {
				wp_safe_redirect( admin_url( 'admin.php?page=drive-downloads-lite' ) );
				exit;
			}
			// The destination is the fixed Google OAuth endpoint built below.
			wp_redirect( $url );
			exit;
		}

		/**
		 * Build the Google OAuth URL and issue a fresh callback state.
		 *
		 * @return string
		 */
		protected function get_authorization_url() {
			$client_id = $this->get_oauth_client_id();
			if ( '' === $client_id ) {
				return '';
			}

			$scope        = $this->get_oauth_scope();
			// A WordPress nonce alone is reusable: add per-authorization entropy.
			$state        = wp_create_nonce( 'drivdoli_oauth_state' ) . '.' . wp_generate_password( 32, false, false );
			$redirect_uri = $this->get_redirect_uri();

			/*
			 * Store a one-use state bound to the initiating administrator and the
			 * exact redirect URI Google must receive during token exchange.
			 */
			set_transient(
				'drivdoli_oauth_redirect_' . hash( 'sha256', $state ),
				array(
					'redirect_uri' => $redirect_uri,
					'user_id'      => get_current_user_id(),
				),
				15 * MINUTE_IN_SECONDS
			);

			$params = array(
				'client_id'              => $client_id,
				'redirect_uri'           => $redirect_uri,
				'response_type'          => 'code',
				'scope'                  => $scope,
				'access_type'            => 'offline',
				'prompt'                 => 'consent',
				'include_granted_scopes' => 'false',
				'state'                  => $state,
			);

			return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $params, '', '&' );
		}

		/**
		 * Handle OAuth callback from Google.
		 */
		public static function has_pending_oauth_callback( $state ) {
			if ( ! is_string( $state ) || '' === $state
				|| ! wp_verify_nonce( explode( '.', $state, 2 )[0], 'drivdoli_oauth_state' ) ) {
				return false;
			}

			return false !== get_transient( 'drivdoli_oauth_redirect_' . hash( 'sha256', $state ) );
		}

		public function handle_oauth_callback() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'drive-downloads-lite' ) );
			}

			$state = isset( $_GET['state'] ) && is_string( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
			$state_nonce = explode( '.', $state, 2 )[0];
			if ( '' === $state || ! wp_verify_nonce( $state_nonce, 'drivdoli_oauth_state' ) ) {
				wp_die( esc_html__( 'Security check failed (invalid state). Please try connecting again.', 'drive-downloads-lite' ) );
			}

			$redirect_transient_key = 'drivdoli_oauth_redirect_' . hash( 'sha256', $state );
			$stored_redirect         = get_transient( $redirect_transient_key );
			// Reject stale or replayed callbacks rather than falling back silently.
			if ( false === $stored_redirect ) {
				wp_die( esc_html__( 'Security check failed (invalid state). Please try connecting again.', 'drive-downloads-lite' ) );
			}

			if ( is_array( $stored_redirect ) ) {
				if (
					(int) ( $stored_redirect['user_id'] ?? 0 ) !== get_current_user_id()
					|| empty( $stored_redirect['redirect_uri'] )
					|| ! is_string( $stored_redirect['redirect_uri'] )
				) {
					wp_die( esc_html__( 'Security check failed (invalid state). Please try connecting again.', 'drive-downloads-lite' ) );
				}
				$this->oauth_redirect_uri_override = esc_url_raw( $stored_redirect['redirect_uri'] );
			} elseif ( is_string( $stored_redirect ) && '' !== $stored_redirect ) {
				// Accept OAuth attempts started with an earlier Lite version for 15 minutes.
				$this->oauth_redirect_uri_override = esc_url_raw( $stored_redirect );
			} else {
				wp_die( esc_html__( 'Security check failed (invalid state). Please try connecting again.', 'drive-downloads-lite' ) );
			}
			delete_transient( $redirect_transient_key );

			$code = isset( $_GET['code'] ) && is_string( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
			if ( '' === $code ) {
				$err = isset( $_GET['error'] ) && is_string( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : 'unknown';

				wp_die(
					sprintf(
						/* translators: %s: Google error code or description returned by OAuth. */
						esc_html__( 'Google connection error: %s', 'drive-downloads-lite' ),
						esc_html( $err )
					)
				);
			}

			$tokens = $this->exchange_code_for_tokens( $code );

			if ( is_wp_error( $tokens ) ) {
				wp_die(
					sprintf(
						/* translators: %s: error message returned when exchanging the authorization code for tokens. */
						esc_html__( 'Error getting access from Google: %s', 'drive-downloads-lite' ),
						esc_html( $tokens->get_error_message() )
					)
				);
			}

			// Google revocation can affect existing grants for this OAuth client.
			// Keep a working connection intact if an attempted reconnection fails.
			$already_connected = $this->is_connected();
			if ( $already_connected && $this->is_google_picker_ready() && isset( $tokens['scope'] )
				&& ! $this->has_drive_metadata_scope( $tokens['scope'] ) ) {
				wp_safe_redirect( add_query_arg(
					'drivdoli_error',
					'metadata_scope_required',
					admin_url( 'admin.php?page=drive-downloads-lite' )
				) );
				exit;
			}
			if ( empty( $tokens['refresh_token'] ) || ! is_string( $tokens['refresh_token'] ) ) {
				if ( ! $already_connected && ! $this->shares_oauth_client_with_pro() && ! empty( $tokens['access_token'] ) && is_string( $tokens['access_token'] ) ) {
					$this->revoke_token( $tokens['access_token'] );
				}
				wp_safe_redirect(
					add_query_arg(
						'drivdoli_error',
						'no_refresh_token',
						admin_url( 'admin.php?page=drive-downloads-lite' )
					)
				);
				exit;
			}

			if ( ! $this->save_tokens( $tokens ) ) {
				if ( ! $already_connected && ! $this->shares_oauth_client_with_pro() && ! empty( $tokens['access_token'] ) && is_string( $tokens['access_token'] ) ) {
					$this->revoke_token( $tokens['access_token'] );
				}
				wp_safe_redirect(
					add_query_arg(
						'drivdoli_error',
						'secure_storage_unavailable',
						admin_url( 'admin.php?page=drive-downloads-lite' )
					)
				);
				exit;
			}

			wp_safe_redirect(
				add_query_arg(
					'drivdoli_connected',
					'1',
					admin_url( 'admin.php?page=drive-downloads-lite' )
				)
			);
			exit;
		}

		/**
		 * Exchange authorization code for tokens.
		 *
		 * @param string $code Auth code.
		 * @return array|\WP_Error
		 */
		protected function exchange_code_for_tokens( $code ) {
			$code = (string) $code;

			$client_id = $this->get_oauth_client_id();

			$gsec_enc      = get_option( self::OPTION_PREFIX . 'gsec' );
			$gsec_enc      = is_string( $gsec_enc ) ? $gsec_enc : '';
			$client_secret = $this->decrypt( $gsec_enc );
			$client_secret = is_string( $client_secret ) ? trim( $client_secret ) : '';

			if ( '' === $client_id || '' === $client_secret ) {
				return new WP_Error(
					'missing_credentials',
					esc_html__( 'The Client ID or Client Secret is not configured. Add the missing credentials on the settings page.', 'drive-downloads-lite' )
				);
			}

			$data = array(
				'code'          => $code,
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'redirect_uri'  => $this->get_redirect_uri(),
				'grant_type'    => 'authorization_code',
			);

			$auth_header = base64_encode( $client_id . ':' . $client_secret );

			$res = wp_remote_post(
				'https://oauth2.googleapis.com/token',
				array(
					'headers'   => array(
						'Authorization' => 'Basic ' . $auth_header,
						'Content-Type'  => 'application/x-www-form-urlencoded',
					),
					'body'      => http_build_query( $data, '', '&' ),
					'timeout'   => 20,
					'sslverify' => true,
				)
			);

			if ( is_wp_error( $res ) ) {
				return $res;
			}

			$code_http = (int) wp_remote_retrieve_response_code( $res );
			$body_raw  = wp_remote_retrieve_body( $res );
			$body      = json_decode( $body_raw, true );

			if ( 200 !== $code_http || ! is_array( $body ) ) {
				return new WP_Error(
					'oauth_http_error',
					esc_html__( 'Google OAuth did not return a valid response. Please try again.', 'drive-downloads-lite' )
				);
			}

			if ( isset( $body['error'] ) ) {
				$msg = isset( $body['error_description'] ) ? $body['error_description'] : $body['error'];
				return new WP_Error( 'oauth_error', (string) $msg );
			}

			return $body;
		}

		/**
		 * Save access/refresh tokens and expiry.
		 *
		 * @param array $tokens Tokens array from Google.
		 */
		protected function save_tokens( $tokens ) {
			if ( ! is_array( $tokens ) ) {
				return false;
			}

			$access_plain  = ! empty( $tokens['access_token'] ) && is_string( $tokens['access_token'] ) ? $tokens['access_token'] : '';
			$refresh_plain = ! empty( $tokens['refresh_token'] ) && is_string( $tokens['refresh_token'] ) ? $tokens['refresh_token'] : '';
			$access_enc    = '' !== $access_plain ? $this->encrypt( $access_plain ) : '';
			$refresh_enc   = '' !== $refresh_plain ? $this->encrypt( $refresh_plain ) : '';

			if ( '' === $access_enc || '' === $refresh_enc ) {
				return false;
			}

			$expires_in = isset( $tokens['expires_in'] ) ? (int) $tokens['expires_in'] : 3600;
			if ( $expires_in <= 0 ) {
				$expires_in = 3600;
			}

			$scope = isset( $tokens['scope'] ) && is_string( $tokens['scope'] )
				? trim( $tokens['scope'] )
				: $this->get_oauth_scope();

			// Token, expiry and scope must be saved together. A failed option
			// write must not report a successful Google connection or leave only
			// one of the new credentials in place.
			$changes = array(
				'oauth_expires_at' => time() + $expires_in,
			);
			if ( '' !== $access_enc ) {
				$changes['oauth_access_token'] = $access_enc;
			}
			if ( '' !== $refresh_enc ) {
				$changes['oauth_refresh_token'] = $refresh_enc;
			}
			if ( '' !== $scope ) {
				$changes['oauth_scope'] = $scope;
			}

			$previous = array();
			foreach ( $changes as $suffix => $value ) {
				$previous[ $suffix ] = get_option( self::OPTION_PREFIX . $suffix, null );
			}

			foreach ( $changes as $suffix => $value ) {
				$option = self::OPTION_PREFIX . $suffix;
				update_option( $option, $value, false );
				if ( (string) get_option( $option, null ) !== (string) $value ) {
					foreach ( $previous as $old_suffix => $old_value ) {
						$old_option = self::OPTION_PREFIX . $old_suffix;
						if ( null === $old_value ) {
							delete_option( $old_option );
						} else {
							update_option( $old_option, $old_value, false );
						}
					}
					return false;
				}
			}

			delete_option( self::OPTION_PREFIX . 'connection_verified' );
			delete_option( self::OPTION_PREFIX . 'connected_user' );
			return true;
		}

		/**
		 * Get the stored refresh token.
		 *
		 * @return string
		 */
		protected function get_refresh_token() {
			$encrypted = get_option( self::OPTION_PREFIX . 'oauth_refresh_token' );
			$encrypted = is_string( $encrypted ) ? $encrypted : '';
			$refresh   = $this->decrypt( $encrypted );

			return is_string( $refresh ) ? trim( $refresh ) : '';
		}

		/**
		 * Get a valid access token (refreshing if needed).
		 *
		 * @return string|\WP_Error
		 */
		protected function get_access_token() {
			$enc = get_option( self::OPTION_PREFIX . 'oauth_access_token' );
			$enc = is_string( $enc ) ? $enc : '';

			$exp = (int) get_option( self::OPTION_PREFIX . 'oauth_expires_at', 0 );

			if ( $exp > time() + 60 && '' !== $enc ) {
				$plain = $this->decrypt( $enc );
				if ( is_string( $plain ) && '' !== $plain ) {
					return $plain;
				}
			}

			return $this->refresh_access_token();
		}

		/**
		 * Refresh access token using stored refresh token.
		 *
		 * @return string|\WP_Error
		 */
		protected function refresh_access_token() {
			$refresh = $this->get_refresh_token();

			if ( '' === $refresh ) {
				return new WP_Error(
					'no_refresh_token',
					esc_html__( 'No refresh token is stored. Please reconnect your Google Drive account.', 'drive-downloads-lite' )
				);
			}

			$client_id = $this->get_oauth_client_id();

			$gsec_enc      = get_option( self::OPTION_PREFIX . 'gsec' );
			$gsec_enc      = is_string( $gsec_enc ) ? $gsec_enc : '';
			$client_secret = $this->decrypt( $gsec_enc );
			$client_secret = is_string( $client_secret ) ? trim( $client_secret ) : '';

			if ( '' === $client_id || '' === $client_secret ) {
				return new WP_Error(
					'missing_credentials',
					esc_html__( 'The Client ID or Client Secret is not configured. Add the missing credentials on the settings page.', 'drive-downloads-lite' )
				);
			}

			$data = array(
				'refresh_token' => $refresh,
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'grant_type'    => 'refresh_token',
			);

			$auth_header = base64_encode( $client_id . ':' . $client_secret );

			$res = wp_remote_post(
				'https://oauth2.googleapis.com/token',
				array(
					'headers'   => array(
						'Authorization' => 'Basic ' . $auth_header,
						'Content-Type'  => 'application/x-www-form-urlencoded',
					),
					'body'      => http_build_query( $data, '', '&' ),
					'timeout'   => 20,
					'sslverify' => true,
				)
			);

			if ( is_wp_error( $res ) ) {
				return $res;
			}

			$code_http = (int) wp_remote_retrieve_response_code( $res );
			$body_raw  = wp_remote_retrieve_body( $res );
			$body      = json_decode( $body_raw, true );

			if ( ! is_array( $body ) ) {
				return new WP_Error(
					'refresh_error',
					esc_html__( 'Google did not return a valid response while refreshing the access token.', 'drive-downloads-lite' )
				);
			}

			if ( isset( $body['error'] ) ) {
				if ( 'invalid_grant' === $body['error'] ) {
					$this->clear_tokens();
					return new WP_Error(
						'invalid_grant',
						esc_html__( 'The saved Google authorization is no longer valid. Please reconnect your Google Drive account.', 'drive-downloads-lite' )
					);
				}
				if ( 'invalid_client' === $body['error'] ) {
					return new WP_Error(
						'invalid_client',
						__( 'Google rejected the saved Client ID or Client Secret. Check your credentials and reconnect.', 'drive-downloads-lite' )
					);
				}
				$msg = isset( $body['error_description'] ) && is_string( $body['error_description'] ) ? sanitize_text_field( $body['error_description'] ) : '';
				if ( '' !== $msg ) {
					return new WP_Error( 'refresh_error', $msg );
				}
			}

			if ( 200 !== $code_http || isset( $body['error'] ) || empty( $body['access_token'] ) || ! is_string( $body['access_token'] ) ) {
				return new WP_Error(
					'refresh_error',
					esc_html__( 'Unknown error while refreshing the Google access token.', 'drive-downloads-lite' )
				);
			}

			$encrypted_access_token = $this->encrypt( $body['access_token'] );
			if ( '' === $encrypted_access_token ) {
				return new WP_Error(
					'secure_storage_unavailable',
					esc_html__( 'The refreshed access token could not be stored securely on this server.', 'drive-downloads-lite' )
				);
			}

			$previous_access = get_option( self::OPTION_PREFIX . 'oauth_access_token', null );
			$previous_expiry = get_option( self::OPTION_PREFIX . 'oauth_expires_at', null );
			update_option( self::OPTION_PREFIX . 'oauth_access_token', $encrypted_access_token, false );

			$expires_in = isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 3600;
			if ( $expires_in <= 0 ) {
				$expires_in = 3600;
			}
			$expires_at = time() + $expires_in;
			update_option( self::OPTION_PREFIX . 'oauth_expires_at', $expires_at, false );

			if (
				(string) get_option( self::OPTION_PREFIX . 'oauth_access_token', '' ) !== $encrypted_access_token
				|| (int) get_option( self::OPTION_PREFIX . 'oauth_expires_at', 0 ) !== $expires_at
			) {
				if ( null === $previous_access ) {
					delete_option( self::OPTION_PREFIX . 'oauth_access_token' );
				} else {
					update_option( self::OPTION_PREFIX . 'oauth_access_token', $previous_access, false );
				}
				if ( null === $previous_expiry ) {
					delete_option( self::OPTION_PREFIX . 'oauth_expires_at' );
				} else {
					update_option( self::OPTION_PREFIX . 'oauth_expires_at', $previous_expiry, false );
				}
				return new WP_Error( 'token_storage_failed', esc_html__( 'The renewed Google access token could not be saved. Please try again.', 'drive-downloads-lite' ) );
			}

			if ( isset( $body['scope'] ) && is_string( $body['scope'] ) ) {
				update_option( self::OPTION_PREFIX . 'oauth_scope', trim( $body['scope'] ), false );
			}

			return $body['access_token'];
		}

		/**
		 * Clear all stored tokens.
		 */
		protected function clear_tokens() {
			delete_option( self::OPTION_PREFIX . 'oauth_access_token' );
			delete_option( self::OPTION_PREFIX . 'oauth_refresh_token' );
			delete_option( self::OPTION_PREFIX . 'oauth_expires_at' );
			delete_option( self::OPTION_PREFIX . 'oauth_scope' );
			delete_option( self::OPTION_PREFIX . 'connection_verified' );
			delete_option( self::OPTION_PREFIX . 'connected_user' );
		}

		/**
		 * Revoke a token in Google.
		 *
		 * @param string $token Token to revoke.
		 */
		protected function shares_oauth_client_with_pro() {
			$client_id = $this->get_oauth_client_id();
			$pro_client = get_option( 'wcgdf_manual_client_id', get_option( 'wcgdf_client_id', '' ) );
			if ( '' === $client_id || ! is_string( $pro_client ) || ! hash_equals( $client_id, trim( $pro_client ) ) ) {
				return false;
			}

			$connections = (array) get_option( 'wcgdf_connections', array() );
			$connections[] = array(
				'access_token'  => get_option( 'wcgdf_access_token', '' ),
				'refresh_token' => get_option( 'wcgdf_refresh_token', '' ),
			);
			foreach ( $connections as $connection ) {
				if ( ! empty( $connection['access_token'] ) || ! empty( $connection['refresh_token'] ) ) {
					return true;
				}
			}
			return false;
		}

		protected function revoke_token( $token ) {
			$token = (string) $token;
			if ( '' === $token ) {
				return true;
			}

			$response = wp_remote_post(
				'https://oauth2.googleapis.com/revoke',
				array(
					'body'      => array( 'token' => $token ),
					'timeout'   => 10,
					'sslverify' => true,
				)
			);

			return ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response );
		}

		/**
		 * Last Google account verified through the Drive API (display only).
		 * Never cache OAuth tokens or credentials in this profile.
		 *
		 * @return array
		 */
		protected function get_cached_drive_user_info() {
			$stored = get_option( self::OPTION_PREFIX . 'connected_user', array() );
			if ( ! is_array( $stored ) || empty( $stored ) ) {
				return array();
			}
			return array(
				'name'  => isset( $stored['name'] ) ? sanitize_text_field( (string) $stored['name'] ) : '',
				'email' => isset( $stored['email'] ) ? sanitize_email( (string) $stored['email'] ) : '',
				'photo' => isset( $stored['photo'] ) ? esc_url_raw( (string) $stored['photo'] ) : '',
			);
		}

		/**
		 * Keep an admin-only display cache after successful Google verification.
		 *
		 * @param array $user Drive about.user response.
		 * @return array
		 */
		protected function cache_verified_drive_user( $user ) {
			if ( ! is_array( $user ) ) {
				return array();
			}
			$profile = array(
				'name'  => isset( $user['displayName'] ) ? sanitize_text_field( (string) $user['displayName'] ) : '',
				'email' => isset( $user['emailAddress'] ) ? sanitize_email( (string) $user['emailAddress'] ) : '',
				'photo' => isset( $user['photoLink'] ) ? esc_url_raw( (string) $user['photoLink'] ) : '',
			);
			if ( '' === $profile['email'] && '' === $profile['name'] ) {
				return array();
			}
			update_option( self::OPTION_PREFIX . 'connected_user', $profile, false );
			update_option( self::OPTION_PREFIX . 'connection_verified', 1, false );
			return $profile;
		}

		/**
		 * Get basic Drive user info (name, email, photo).
		 *
		 * @return array|\WP_Error
		 */
		protected function get_drive_user_info() {
			$token = $this->get_access_token();
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$token = (string) $token;
			if ( '' === $token ) {
				return new WP_Error(
					'no_access_token',
					esc_html__( 'We could not get a valid access token from Google.', 'drive-downloads-lite' )
				);
			}

			$res = wp_remote_get(
				'https://www.googleapis.com/drive/v3/about?fields=user(displayName,emailAddress,photoLink)',
				array(
					'headers'   => array( 'Authorization' => 'Bearer ' . $token ),
					'timeout'   => 15,
					'sslverify' => true,
				)
			);

			if ( is_wp_error( $res ) ) {
				return $res;
			}

			$code_http = (int) wp_remote_retrieve_response_code( $res );
			$body_raw  = wp_remote_retrieve_body( $res );
			$body      = json_decode( $body_raw, true );

			if ( 200 !== $code_http || ! is_array( $body ) ) {
				return new WP_Error(
					'api_error',
					esc_html__( 'Google Drive did not return a valid response.', 'drive-downloads-lite' )
				);
			}

			if ( isset( $body['error'] ) ) {
				$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : esc_html__( 'Unknown error.', 'drive-downloads-lite' );
				return new WP_Error( 'api_error', (string) $msg );
			}

			return isset( $body['user'] ) && is_array( $body['user'] ) ? $body['user'] : array();
		}
	}
}
