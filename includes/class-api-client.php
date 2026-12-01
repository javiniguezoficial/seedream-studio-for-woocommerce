<?php
/**
 * BytePlus ModelArk API client.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the official ModelArk data-plane API only.
 *
 * Endpoint and authentication: https://docs.byteplus.com/en/docs/ModelArk/base-url-and-authentication
 * Image generation:            https://docs.byteplus.com/en/docs/ModelArk/image-generation-api
 * Model query:                 https://docs.byteplus.com/en/docs/ModelArk/models-api
 */
class Api_Client {

	/**
	 * The only data-plane base URL documented by BytePlus. Not user-configurable.
	 */
	public const BASE_URL = 'https://ark.ap-southeast.bytepluses.com/api/v3';

	/**
	 * Allowed API paths.
	 */
	private const PATHS = array(
		'generate' => '/images/generations',
		'models'   => '/models',
	);

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Credentials.
	 *
	 * @var Credentials
	 */
	private Credentials $credentials;

	/**
	 * Constructor.
	 *
	 * @param Settings    $settings    Settings.
	 * @param Credentials $credentials Credentials.
	 */
	public function __construct( Settings $settings, Credentials $credentials ) {
		$this->settings    = $settings;
		$this->credentials = $credentials;
	}

	/**
	 * Calls POST /images/generations.
	 *
	 * @param array<string,mixed> $payload Validated request body.
	 * @return array{data:array<int,array<string,mixed>>,usage:array<string,int>,model:string,created:int,request_id:string,duration_ms:int,usage_reported:bool}
	 * @throws Api_Exception On any failure.
	 */
	public function generate( array $payload ): array {
		$timeout  = (int) $this->settings->get( 'request_timeout' );
		$started  = microtime( true );
		$response = $this->request( 'POST', self::PATHS['generate'], $payload, $timeout );
		$duration = (int) round( ( microtime( true ) - $started ) * 1000 );

		$body = $response['body'];
		if ( ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			throw new Api_Exception(
				__( 'BytePlus returned an incomplete response without image data. Check the History page before retrying: the request may have been billed.', 'seedream-studio-for-woocommerce' ),
				'response',
				array(
					'http_status' => $response['status'],
					'uncertain'   => true,
					'detail'      => 'Missing data[] in response.',
				)
			);
		}

		$items = array();
		foreach ( $body['data'] as $item ) {
			if ( is_array( $item ) ) {
				$items[] = $item;
			}
		}

		$usage          = isset( $body['usage'] ) && is_array( $body['usage'] ) ? $body['usage'] : array();
		$usage_reported = isset( $body['usage']['generated_images'] );

		return array(
			'data'           => $items,
			'usage'          => array(
				'generated_images' => max( 0, (int) ( $usage['generated_images'] ?? 0 ) ),
				'input_images'     => max( 0, (int) ( $usage['input_images'] ?? 0 ) ),
				'output_tokens'    => max( 0, (int) ( $usage['output_tokens'] ?? 0 ) ),
				'total_tokens'     => max( 0, (int) ( $usage['total_tokens'] ?? 0 ) ),
			),
			'usage_reported' => $usage_reported,
			'model'          => isset( $body['model'] ) ? sanitize_text_field( (string) $body['model'] ) : '',
			'created'        => (int) ( $body['created'] ?? 0 ),
			'request_id'     => $response['request_id'],
			'duration_ms'    => $duration,
		);
	}

	/**
	 * Calls GET /models (no generation, no image consumption).
	 *
	 * @return array<int,array{id:string,domain:string,status:string}>
	 * @throws Api_Exception On failure.
	 */
	public function list_models(): array {
		$response = $this->request( 'GET', self::PATHS['models'], null, 30 );
		$models   = array();
		foreach ( (array) ( $response['body']['data'] ?? array() ) as $model ) {
			if ( is_array( $model ) && isset( $model['id'] ) ) {
				$models[] = array(
					'id'     => sanitize_text_field( (string) $model['id'] ),
					'domain' => sanitize_text_field( (string) ( $model['domain'] ?? '' ) ),
					'status' => sanitize_text_field( (string) ( $model['status'] ?? '' ) ),
				);
			}
		}
		return $models;
	}

	/**
	 * Performs an HTTPS request against the fixed base URL.
	 *
	 * @param string                   $method  GET|POST.
	 * @param string                   $path    Allowed path.
	 * @param array<string,mixed>|null $body    JSON body.
	 * @param int                      $timeout Seconds.
	 * @return array{status:int,body:array<string,mixed>,request_id:string}
	 * @throws Api_Exception On failure.
	 */
	protected function request( string $method, string $path, ?array $body, int $timeout ): array {
		if ( ! in_array( $path, self::PATHS, true ) ) {
			throw new Api_Exception( __( 'Internal error: unsupported API path.', 'seedream-studio-for-woocommerce' ), 'config' );
		}

		$key = $this->credentials->get_key();
		if ( '' === $key ) {
			throw new Api_Exception(
				__( 'No BytePlus API key is configured. An administrator must add it in Seedream Studio → Settings.', 'seedream-studio-for-woocommerce' ),
				'config'
			);
		}

		$args = array(
			'method'             => $method,
			'timeout'            => $timeout,
			'redirection'        => 0,
			'sslverify'          => true,
			'reject_unsafe_urls' => true,
			'httpversion'        => '1.1',
			'user-agent'         => 'SeedreamStudioForWooCommerce/' . SEEDREAM_STUDIO_VERSION . '; WordPress',
			'headers'            => array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
			),
		);

		if ( null !== $body ) {
			$encoded = wp_json_encode( $body, JSON_UNESCAPED_SLASHES );
			if ( false === $encoded ) {
				throw new Api_Exception( __( 'The request could not be encoded as JSON.', 'seedream-studio-for-woocommerce' ), 'invalid' );
			}
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = $encoded;
			unset( $encoded );
		}

		$url = self::BASE_URL . $path;
		$this->log( 'info', sprintf( '%s %s (timeout %ds)', $method, $path, $timeout ) );

		$response = wp_remote_request( $url, $args );
		unset( $args );

		if ( is_wp_error( $response ) ) {
			throw $this->transport_exception( $response, null !== $body );
		}

		$status     = (int) wp_remote_retrieve_response_code( $response );
		$raw        = (string) wp_remote_retrieve_body( $response );
		$decoded    = json_decode( $raw, true );
		$request_id = $this->request_id( $response, is_array( $decoded ) ? $decoded : array() );
		unset( $raw );

		if ( $status < 200 || $status >= 300 ) {
			throw $this->http_exception( $status, is_array( $decoded ) ? $decoded : array(), $response, $request_id );
		}

		if ( ! is_array( $decoded ) ) {
			throw new Api_Exception(
				__( 'BytePlus returned a response that could not be read. Check the History page before retrying: the request may have been billed.', 'seedream-studio-for-woocommerce' ),
				'response',
				array(
					'http_status' => $status,
					'uncertain'   => 'POST' === $method,
					'detail'      => 'Invalid JSON body.',
				)
			);
		}

		if ( isset( $decoded['error'] ) && is_array( $decoded['error'] ) && empty( $decoded['data'] ) ) {
			throw $this->http_exception( 400, $decoded, $response, $request_id );
		}

		$this->log( 'info', sprintf( '%s %s → HTTP %d %s', $method, $path, $status, $request_id ) );

		return array(
			'status'     => $status,
			'body'       => $decoded,
			'request_id' => $request_id,
		);
	}

	/**
	 * Maps a transport error (no HTTP response).
	 *
	 * @param \WP_Error $error       Error.
	 * @param bool      $is_generate Whether it was a billable request.
	 */
	private function transport_exception( \WP_Error $error, bool $is_generate ): Api_Exception {
		$message = $error->get_error_message();
		$this->log( 'error', 'Transport error: ' . Api_Exception::scrub( $message ) );

		$lower = strtolower( $message );
		// Errors that happen before the request is sent (DNS, connect, TLS handshake).
		$not_sent = (bool) preg_match( '/curl error (6|7|35|51|58|60|77)\b|could not resolve|failed to connect|connection refused|ssl certificate|ssl_connect/', $lower );

		if ( ! $not_sent && ( str_contains( $lower, 'timed out' ) || str_contains( $lower, 'curl error 28' ) || str_contains( $lower, 'timeout' ) ) ) {
			return new Api_Exception(
				$is_generate
					? __( 'BytePlus did not answer before the timeout. The image may still have been generated and billed, so it is not retried automatically. Increase the request timeout in Settings if this happens often.', 'seedream-studio-for-woocommerce' )
					: __( 'BytePlus did not answer before the timeout.', 'seedream-studio-for-woocommerce' ),
				'timeout',
				array(
					'uncertain' => $is_generate,
					'detail'    => $message,
				)
			);
		}

		if ( str_contains( $lower, 'ssl' ) || str_contains( $lower, 'certificate' ) ) {
			return new Api_Exception(
				__( 'The secure (HTTPS) connection to BytePlus failed. Your server’s CA certificates may be outdated; contact your hosting provider. SSL verification is never disabled by this plugin.', 'seedream-studio-for-woocommerce' ),
				'network',
				array( 'detail' => $message )
			);
		}

		return new Api_Exception(
			__( 'Could not connect to BytePlus. Check that your server can make outbound HTTPS requests to ark.ap-southeast.bytepluses.com.', 'seedream-studio-for-woocommerce' ),
			'network',
			array(
				'detail'    => $message,
				'uncertain' => $is_generate && ! $not_sent,
			)
		);
	}

	/**
	 * Maps an HTTP error response.
	 *
	 * @param int                 $status     HTTP status.
	 * @param array<string,mixed> $body       Decoded body.
	 * @param array|\WP_Error     $response   Raw response.
	 * @param string              $request_id Request ID.
	 */
	private function http_exception( int $status, array $body, $response, string $request_id ): Api_Exception {
		$code    = isset( $body['error']['code'] ) ? sanitize_text_field( (string) $body['error']['code'] ) : '';
		$api_msg = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : '';
		$detail  = trim( sprintf( 'HTTP %d %s %s %s', $status, $code, $api_msg, $request_id ? '(' . $request_id . ')' : '' ) );

		$this->log( 'error', $detail );

		$retry_after = self::parse_retry_after( is_array( $response ) ? (string) wp_remote_retrieve_header( $response, 'retry-after' ) : '' );
		$args        = array(
			'http_status' => $status,
			'api_code'    => $code,
			'detail'      => $detail,
		);

		[ $message, $category, $retryable ] = self::map_error( $status, $code );
		$args['retryable']                  = $retryable;
		if ( $retryable ) {
			$args['retry_after'] = $retry_after > 0 ? min( $retry_after, 900 ) : 60;
		}

		return new Api_Exception( $message, $category, $args );
	}

	/**
	 * Maps status + code to a user message, category and auto-retry flag.
	 * Codes from https://docs.byteplus.com/en/docs/ModelArk/error-codes.
	 *
	 * @param int    $status HTTP status.
	 * @param string $code   Error code.
	 * @return array{0:string,1:string,2:bool}
	 */
	public static function map_error( int $status, string $code ): array {
		if ( 'AuthenticationError' === $code || ( 401 === $status && '' === $code ) ) {
			return array( __( 'BytePlus rejected the API key. Check that it was copied correctly and is still active in the BytePlus console.', 'seedream-studio-for-woocommerce' ), 'auth', false );
		}
		if ( 'InvalidAccountStatus' === $code ) {
			return array( __( 'BytePlus reports a problem with your account status. Contact BytePlus support.', 'seedream-studio-for-woocommerce' ), 'auth', false );
		}
		if ( in_array( $code, array( 'AccountOverdueError', 'OperationDenied.ServiceOverdue' ), true ) ) {
			return array( __( 'Your BytePlus account has an overdue balance or insufficient funds. Top up your account in the BytePlus Billing Center and try again.', 'seedream-studio-for-woocommerce' ), 'balance', false );
		}
		if ( in_array( $code, array( 'ModelNotOpen', 'OperationDenied.ServiceNotOpen' ), true ) ) {
			return array( __( 'The selected Seedream model is not activated for your BytePlus account. Activate it on the ModelArk “Model activation” page.', 'seedream-studio-for-woocommerce' ), 'model', false );
		}
		if ( 'InvalidEndpointOrModel.ModelIDAccessDisabled' === $code ) {
			return array( __( 'Your account cannot call models by Model ID. Create an inference endpoint in the ModelArk console and enter its Endpoint ID in Settings.', 'seedream-studio-for-woocommerce' ), 'model', false );
		}
		if ( 'InvalidEndpointOrModel.NotFound' === $code || ( 404 === $status && '' === $code ) ) {
			return array( __( 'The selected model or endpoint does not exist or your account has no access to it.', 'seedream-studio-for-woocommerce' ), 'model', false );
		}
		if ( 'AccessDenied' === $code || 403 === $status ) {
			return array( __( 'BytePlus denied access to this resource. Check your account permissions in the BytePlus console.', 'seedream-studio-for-woocommerce' ), 'auth', false );
		}
		if ( str_contains( $code, 'SensitiveContentDetected' ) ) {
			return array( __( 'BytePlus content moderation rejected the prompt, the reference image or the result. Change the prompt or the image and try again.', 'seedream-studio-for-woocommerce' ), 'content', false );
		}
		if ( str_starts_with( $code, 'InvalidImageURL' ) ) {
			return array( __( 'BytePlus could not read the reference image. Try another image (JPEG or PNG).', 'seedream-studio-for-woocommerce' ), 'input', false );
		}
		if ( 'SetLimitExceeded' === $code ) {
			return array( __( 'Your account reached the inference limit set in BytePlus “Safe Experience Mode”. Adjust it on the ModelArk Model activation page.', 'seedream-studio-for-woocommerce' ), 'balance', false );
		}
		if ( 'QuotaExceeded' === $code ) {
			return array( __( 'Your BytePlus quota for this model is exhausted (for example the free trial). Check the ModelArk console.', 'seedream-studio-for-woocommerce' ), 'balance', false );
		}
		if ( 429 === $status ) {
			return array( __( 'BytePlus rate limit reached (images per minute). The request was rejected without generating images; it will be retried later.', 'seedream-studio-for-woocommerce' ), 'rate_limit', true );
		}
		if ( str_starts_with( $code, 'InvalidParameter' ) || str_starts_with( $code, 'MissingParameter' ) || 400 === $status ) {
			return array( __( 'BytePlus rejected one of the request parameters. See the technical details below.', 'seedream-studio-for-woocommerce' ), 'invalid', false );
		}
		if ( $status >= 500 ) {
			return array( __( 'BytePlus had an internal error and generated no images. You can retry manually in a few minutes.', 'seedream-studio-for-woocommerce' ), 'server', false );
		}
		return array( __( 'BytePlus returned an unexpected error. See the technical details below.', 'seedream-studio-for-woocommerce' ), 'server', false );
	}

	/**
	 * Parses a Retry-After header (seconds or HTTP date).
	 *
	 * @param string $value Header.
	 */
	public static function parse_retry_after( string $value ): int {
		$value = trim( $value );
		if ( '' === $value ) {
			return 0;
		}
		if ( ctype_digit( $value ) ) {
			return (int) $value;
		}
		$time = strtotime( $value );
		return false === $time ? 0 : max( 0, $time - time() );
	}

	/**
	 * Extracts a request ID from headers or error messages.
	 *
	 * @param array|\WP_Error     $response Response.
	 * @param array<string,mixed> $body     Body.
	 */
	private function request_id( $response, array $body ): string {
		$header = is_array( $response ) ? (string) wp_remote_retrieve_header( $response, 'x-request-id' ) : '';
		if ( '' !== $header ) {
			return sanitize_text_field( $header );
		}
		$message = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : '';
		if ( preg_match( '/Request ID:\s*([A-Za-z0-9-]+)/i', $message, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Optional debug logging through the WooCommerce logger. Never logs keys, headers or images.
	 *
	 * @param string $level   Level.
	 * @param string $message Message.
	 */
	private function log( string $level, string $message ): void {
		if ( ! $this->settings->get( 'debug_logging' ) || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		wc_get_logger()->log( $level, Api_Exception::scrub( $message ), array( 'source' => 'seedream-studio' ) );
	}
}
