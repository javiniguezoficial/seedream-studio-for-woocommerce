<?php
/**
 * Server-side storage of the BytePlus ModelArk API key.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the API key encrypted (authenticated encryption) in a non-autoloaded option, or
 * reads it from the SEEDREAM_STUDIO_API_KEY constant, which always has priority.
 *
 * Limitations (documented in README/SECURITY): the encryption key is derived from the site's
 * secret keys in wp-config.php (or SEEDREAM_STUDIO_ENCRYPTION_KEY). It protects the API key
 * from database-only leaks (SQL dumps, backups, SQL injection in other plugins), not from an
 * attacker who can read both the database and wp-config.php or execute PHP on the server.
 */
final class Credentials {

	public const OPTION   = 'seedream_studio_api_key';
	private const PREFIX  = 'sdst1:';
	private const PLAIN   = 'sdst0:';
	private const AAD     = 'seedream_studio_api_key';
	private const CONTEXT = 'seedream-studio-api-key-v1';

	/**
	 * Whether the last decryption attempt failed (salts changed, corrupted value).
	 *
	 * @var bool
	 */
	private bool $decrypt_failed = false;

	/**
	 * Returns the API key or an empty string. Never send this value to the browser.
	 */
	public function get_key(): string {
		if ( $this->constant_key() !== '' ) {
			return $this->constant_key();
		}
		$stored = get_option( self::OPTION, '' );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}
		return $this->decrypt( $stored );
	}

	/**
	 * Where the active key comes from: constant, database or none.
	 */
	public function source(): string {
		if ( $this->constant_key() !== '' ) {
			return 'constant';
		}
		$stored = get_option( self::OPTION, '' );
		return ( is_string( $stored ) && '' !== $stored ) ? 'database' : 'none';
	}

	/**
	 * Whether an API key is available.
	 */
	public function has_key(): bool {
		return '' !== $this->get_key();
	}

	/**
	 * Whether the stored key could not be decrypted.
	 */
	public function decrypt_failed(): bool {
		if ( 'database' === $this->source() ) {
			$this->get_key();
		}
		return $this->decrypt_failed;
	}

	/**
	 * Whether the stored value is encrypted (false means fallback plain storage).
	 */
	public function is_encrypted_storage(): bool {
		$stored = get_option( self::OPTION, '' );
		return is_string( $stored ) && str_starts_with( $stored, self::PREFIX );
	}

	/**
	 * Validates and stores a key.
	 *
	 * @param string $key Raw key.
	 * @return true|\WP_Error
	 */
	public function save_key( string $key ) {
		$key = trim( $key );
		if ( ! self::is_valid_format( $key ) ) {
			return new \WP_Error( 'sdst_invalid_key', __( 'The API key format is not valid. Paste the key exactly as shown in the BytePlus console.', 'seedream-studio-for-woocommerce' ) );
		}
		$value = $this->encrypt( $key );
		// Option is never autoloaded.
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $value, '', false );
		} else {
			update_option( self::OPTION, $value, false );
		}
		$this->decrypt_failed = false;
		return true;
	}

	/**
	 * Removes the stored key (the constant, if any, is untouched).
	 */
	public function delete_key(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Masked representation safe to display (e.g. "ab12••••••••9f3c").
	 */
	public function masked(): string {
		$key = $this->get_key();
		if ( '' === $key ) {
			return '';
		}
		$len = strlen( $key );
		if ( $len <= 12 ) {
			return str_repeat( '•', 8 );
		}
		return substr( $key, 0, 4 ) . str_repeat( '•', 8 ) . substr( $key, -4 );
	}

	/**
	 * Basic format check: printable ASCII without whitespace, 8–512 chars.
	 *
	 * @param string $key Key.
	 */
	public static function is_valid_format( string $key ): bool {
		return (bool) preg_match( '/^[\x21-\x7E]{8,512}$/', $key );
	}

	/**
	 * Key from wp-config.php constant.
	 */
	private function constant_key(): string {
		if ( defined( 'SEEDREAM_STUDIO_API_KEY' ) && is_string( SEEDREAM_STUDIO_API_KEY ) ) {
			return trim( SEEDREAM_STUDIO_API_KEY );
		}
		return '';
	}

	/**
	 * Which encryption backend is available.
	 */
	public static function cipher_backend(): string {
		if ( function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' ) ) {
			return 'sodium';
		}
		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			return 'openssl';
		}
		return 'none';
	}

	/**
	 * Derives a 32-byte key from server secrets.
	 */
	private function derive_key(): string {
		if ( defined( 'SEEDREAM_STUDIO_ENCRYPTION_KEY' ) && is_string( SEEDREAM_STUDIO_ENCRYPTION_KEY ) && strlen( SEEDREAM_STUDIO_ENCRYPTION_KEY ) >= 32 ) {
			$material = SEEDREAM_STUDIO_ENCRYPTION_KEY;
		} else {
			$material = wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		}
		return hash_hkdf( 'sha256', $material, 32, self::CONTEXT );
	}

	/**
	 * Encrypts a value with authenticated encryption.
	 *
	 * @param string $plain Plain text.
	 */
	public function encrypt( string $plain ): string {
		$key = $this->derive_key();
		switch ( self::cipher_backend() ) {
			case 'sodium':
				$nonce  = random_bytes( 24 );
				$cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( $plain, self::AAD, $nonce, $key );
				return self::PREFIX . 's' . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			case 'openssl':
				$iv     = random_bytes( 12 );
				$tag    = '';
				$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::AAD, 16 );
				if ( false !== $cipher ) {
					return self::PREFIX . 'o' . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				}
				break;
		}
		// Last-resort fallback (no crypto library at all). Flagged in the UI.
		return self::PLAIN . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypts a stored value. Returns '' on failure.
	 *
	 * @param string $stored Stored value.
	 */
	public function decrypt( string $stored ): string {
		$this->decrypt_failed = false;

		if ( str_starts_with( $stored, self::PLAIN ) ) {
			$plain = base64_decode( substr( $stored, strlen( self::PLAIN ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			return is_string( $plain ) ? $plain : '';
		}

		if ( ! str_starts_with( $stored, self::PREFIX ) || strlen( $stored ) < strlen( self::PREFIX ) + 2 ) {
			$this->decrypt_failed = true;
			return '';
		}

		$backend = $stored[ strlen( self::PREFIX ) ];
		$raw     = base64_decode( substr( $stored, strlen( self::PREFIX ) + 1 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$key     = $this->derive_key();
		$plain   = false;

		if ( is_string( $raw ) ) {
			if ( 's' === $backend && function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt' ) && strlen( $raw ) > 24 ) {
				try {
					$plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt( substr( $raw, 24 ), self::AAD, substr( $raw, 0, 24 ), $key );
				} catch ( \Throwable $e ) {
					$plain = false;
				}
			} elseif ( 'o' === $backend && function_exists( 'openssl_decrypt' ) && strlen( $raw ) > 28 ) {
				$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), self::AAD );
			}
		}

		if ( ! is_string( $plain ) || '' === $plain ) {
			$this->decrypt_failed = true;
			return '';
		}
		return $plain;
	}
}
