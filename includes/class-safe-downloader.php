<?php
/**
 * SSRF-safe download of result images.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads the temporary result URLs returned by ModelArk into a temp file:
 * HTTPS only, public IPs only (IPv4 and IPv6), redirects re-validated, size capped, streamed to
 * disk (no full image in PHP memory) and real image content validated.
 */
class Safe_Downloader {

	public const MAX_BYTES     = 52428800; // 50 MB per image.
	private const MAX_REDIRECT = 3;

	/**
	 * Allowed result MIME types.
	 */
	public const ALLOWED_MIME = array( 'image/png', 'image/jpeg', 'image/webp' );

	/**
	 * Downloads a URL to a temp file.
	 *
	 * @param string $url URL returned by the API.
	 * @return array{path:string,mime:string,width:int,height:int,bytes:int}
	 * @throws Api_Exception On failure (the temp file is removed).
	 */
	public function download( string $url ): array {
		$this->assert_disk_space( self::MAX_BYTES );
		require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_tempnam() is not loaded in REST/cron requests.

		$current = $url;
		for ( $hop = 0; $hop <= self::MAX_REDIRECT; $hop++ ) {
			$this->assert_safe_url( $current );

			$tmp = wp_tempnam( 'sdst-result' );
			if ( ! $tmp ) {
				throw new Api_Exception( __( 'Could not create a temporary file. Check that the server temp directory is writable.', 'seedream-studio-for-woocommerce' ), 'storage' );
			}

			$response = wp_safe_remote_get(
				$current,
				array(
					'timeout'             => 120,
					'redirection'         => 0,
					'stream'              => true,
					'filename'            => $tmp,
					'limit_response_size' => self::MAX_BYTES + 1,
					'sslverify'           => true,
					'reject_unsafe_urls'  => true,
					'user-agent'          => 'SeedreamStudioForWooCommerce/' . SEEDREAM_STUDIO_VERSION . '; WordPress',
					'headers'             => array( 'Accept' => 'image/png,image/jpeg,image/webp' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				wp_delete_file( $tmp );
				throw new Api_Exception(
					__( 'The generated image could not be downloaded from BytePlus. You can retry the download from the job for up to 24 hours.', 'seedream-studio-for-woocommerce' ),
					'download',
					array( 'detail' => $response->get_error_message() )
				);
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( $status >= 300 && $status < 400 ) {
				wp_delete_file( $tmp );
				$location = (string) wp_remote_retrieve_header( $response, 'location' );
				if ( '' === $location ) {
					break;
				}
				$current = \WP_Http::make_absolute_url( $location, $current );
				continue;
			}

			if ( 200 !== $status ) {
				wp_delete_file( $tmp );
				$expired = in_array( $status, array( 403, 404, 410 ), true );
				throw new Api_Exception(
					$expired
						? __( 'The temporary BytePlus image URL has expired or is no longer accessible (URLs are valid for 24 hours).', 'seedream-studio-for-woocommerce' )
						: __( 'The generated image could not be downloaded from BytePlus.', 'seedream-studio-for-woocommerce' ),
					'download',
					array(
						'http_status' => $status,
						'detail'      => sprintf( 'Download HTTP %d', $status ),
					)
				);
			}

			return $this->validate_file( $tmp );
		}

		throw new Api_Exception( __( 'The image download was redirected too many times or to an invalid address.', 'seedream-studio-for-woocommerce' ), 'download' );
	}

	/**
	 * Validates a downloaded file: size, real image type and dimensions.
	 *
	 * @param string $path Temp path.
	 * @return array{path:string,mime:string,width:int,height:int,bytes:int}
	 * @throws Api_Exception On invalid content.
	 */
	public function validate_file( string $path ): array {
		$bytes = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $bytes <= 0 ) {
			wp_delete_file( $path );
			throw new Api_Exception( __( 'The downloaded image is empty.', 'seedream-studio-for-woocommerce' ), 'download' );
		}
		if ( $bytes > self::MAX_BYTES ) {
			wp_delete_file( $path );
			throw new Api_Exception( __( 'The downloaded image exceeds the maximum allowed size.', 'seedream-studio-for-woocommerce' ), 'download' );
		}

		$mime = function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $path ) : '';
		$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! in_array( $mime, self::ALLOWED_MIME, true ) || ! is_array( $info ) || $info[0] <= 0 || $info[1] <= 0 ) {
			wp_delete_file( $path );
			throw new Api_Exception( __( 'The downloaded file is not a valid image (corrupted or unexpected format).', 'seedream-studio-for-woocommerce' ), 'download' );
		}

		return array(
			'path'   => $path,
			'mime'   => $mime,
			'width'  => (int) $info[0],
			'height' => (int) $info[1],
			'bytes'  => $bytes,
		);
	}

	/**
	 * Throws unless the URL is HTTPS on a public host.
	 *
	 * @param string $url URL.
	 * @throws Api_Exception When unsafe.
	 */
	public function assert_safe_url( string $url ): void {
		if ( ! self::is_safe_url( $url ) ) {
			throw new Api_Exception(
				__( 'The image URL returned by the API was rejected for security reasons (only public HTTPS addresses are allowed).', 'seedream-studio-for-woocommerce' ),
				'download',
				array( 'detail' => 'Unsafe URL host rejected.' )
			);
		}
	}

	/**
	 * Whether a URL is safe to fetch.
	 *
	 * @param string $url URL.
	 */
	public static function is_safe_url( string $url ): bool {
		if ( strlen( $url ) > 4096 ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
			return false;
		}

		$host = strtolower( trim( (string) $parts['host'], '[]' ) );
		if ( 'localhost' === $host || str_ends_with( $host, '.localhost' ) || str_ends_with( $host, '.local' ) || str_ends_with( $host, '.internal' ) ) {
			return false;
		}

		/**
		 * Optional host allow-list (suffix match). Empty array = any public host.
		 *
		 * @param string[] $hosts Allowed host suffixes, e.g. array( '.volces.com', '.bytepluses.com' ).
		 */
		$allowed = (array) apply_filters( 'seedream_studio_allowed_download_hosts', array() );
		if ( $allowed ) {
			$ok = false;
			foreach ( $allowed as $suffix ) {
				$suffix = strtolower( (string) $suffix );
				if ( '' !== $suffix && ( ltrim( $suffix, '.' ) === $host || str_ends_with( $host, '.' . ltrim( $suffix, '.' ) ) ) ) {
					$ok = true;
					break;
				}
			}
			if ( ! $ok ) {
				return false;
			}
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return self::is_public_ip( $host );
		}

		$ips = self::resolve( $host );
		if ( ! $ips ) {
			return false;
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return false;
			}
		}

		return false !== wp_http_validate_url( $url );
	}

	/**
	 * Resolves A and AAAA records.
	 *
	 * @param string $host Host.
	 * @return string[]
	 */
	private static function resolve( string $host ): array {
		$ips = array();
		$v4  = gethostbynamel( $host );
		if ( is_array( $v4 ) ) {
			$ips = $v4;
		}
		if ( function_exists( 'dns_get_record' ) ) {
			$records = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $records ) ) {
				foreach ( $records as $record ) {
					if ( ! empty( $record['ipv6'] ) ) {
						$ips[] = (string) $record['ipv6'];
					}
				}
			}
		}
		return array_values( array_unique( $ips ) );
	}

	/**
	 * Whether an IP is public (not private, loopback, link-local, reserved, mapped).
	 *
	 * @param string $ip IP.
	 */
	public static function is_public_ip( string $ip ): bool {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		$lower = strtolower( $ip );
		if ( in_array( $lower, array( '::', '::1' ), true ) ) {
			return false;
		}
		// IPv4-mapped IPv6, unique local, link-local, carrier-grade NAT, benchmark ranges.
		if ( str_starts_with( $lower, '::ffff:' ) || str_starts_with( $lower, 'fc' ) || str_starts_with( $lower, 'fd' ) || str_starts_with( $lower, 'fe80' ) ) {
			return false;
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long  = ip2long( $ip );
			$cgn   = array( ip2long( '100.64.0.0' ), ip2long( '100.127.255.255' ) );
			$bench = array( ip2long( '198.18.0.0' ), ip2long( '198.19.255.255' ) );
			if ( ( $long >= $cgn[0] && $long <= $cgn[1] ) || ( $long >= $bench[0] && $long <= $bench[1] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Ensures there is free disk space in the temp and uploads directories.
	 *
	 * @param int $bytes Bytes needed.
	 * @throws Api_Exception When space is insufficient.
	 */
	public function assert_disk_space( int $bytes ): void {
		if ( ! function_exists( 'disk_free_space' ) ) {
			return;
		}
		$uploads = wp_upload_dir( null, false );
		foreach ( array( get_temp_dir(), $uploads['basedir'] ?? '' ) as $dir ) {
			if ( '' === $dir || ! is_dir( $dir ) ) {
				continue;
			}
			$free = @disk_free_space( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $free && $free < ( $bytes * 2 ) ) {
				throw new Api_Exception( __( 'There is not enough free disk space on the server to save the generated images.', 'seedream-studio-for-woocommerce' ), 'storage' );
			}
		}
	}

	/**
	 * Whether a PNG file has an alpha channel (color type 4/6, or palette with tRNS).
	 *
	 * @param string $path File.
	 */
	public static function png_has_alpha( string $path ): bool {
		$fh = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- binary header read of a local temp file.
		if ( ! $fh ) {
			return false;
		}
		$head = (string) fread( $fh, 33 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( strlen( $head ) < 26 || "\x89PNG\r\n\x1a\n" !== substr( $head, 0, 8 ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return false;
		}
		$color_type = ord( $head[25] );
		if ( 4 === $color_type || 6 === $color_type ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return true;
		}
		$has_trns = false;
		if ( 3 === $color_type || 0 === $color_type || 2 === $color_type ) {
			// Scan chunk headers until IDAT for a tRNS chunk.
			fseek( $fh, 8 );
			for ( $i = 0; $i < 64; $i++ ) {
				$chunk = (string) fread( $fh, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				if ( strlen( $chunk ) < 8 ) {
					break;
				}
				$len  = unpack( 'N', substr( $chunk, 0, 4 ) )[1];
				$type = substr( $chunk, 4, 4 );
				if ( 'tRNS' === $type ) {
					$has_trns = true;
					break;
				}
				if ( 'IDAT' === $type || 'IEND' === $type ) {
					break;
				}
				fseek( $fh, $len + 4, SEEK_CUR );
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $has_trns;
	}
}
