<?php
/**
 * Typed API error.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Exception carrying everything needed to decide on retries and to inform the user safely.
 */
class Api_Exception extends \RuntimeException {

	/**
	 * Category: auth, model, balance, rate_limit, content, invalid, server, timeout, network,
	 * response, config, limit, input, download, storage, memory.
	 *
	 * @var string
	 */
	public string $category;

	/**
	 * HTTP status (0 when no response was received).
	 *
	 * @var int
	 */
	public int $http_status;

	/**
	 * BytePlus error code (e.g. AuthenticationError).
	 *
	 * @var string
	 */
	public string $api_code;

	/**
	 * Sanitized technical detail safe to show to administrators.
	 *
	 * @var string
	 */
	public string $detail;

	/**
	 * Safe to retry automatically (request rejected before any image was generated).
	 *
	 * @var bool
	 */
	public bool $retryable;

	/**
	 * The request may have reached BytePlus and generated billable images.
	 *
	 * @var bool
	 */
	public bool $uncertain;

	/**
	 * Seconds to wait before retrying (Retry-After or backoff).
	 *
	 * @var int
	 */
	public int $retry_after;

	/**
	 * Constructor.
	 *
	 * @param string $user_message Translated, user-friendly message.
	 * @param string $category     Category.
	 * @param array  $args         Optional: http_status, api_code, detail, retryable, uncertain, retry_after.
	 */
	public function __construct( string $user_message, string $category, array $args = array() ) {
		parent::__construct( $user_message );
		$this->category    = $category;
		$this->http_status = (int) ( $args['http_status'] ?? 0 );
		$this->api_code    = (string) ( $args['api_code'] ?? '' );
		$this->detail      = self::scrub( (string) ( $args['detail'] ?? '' ) );
		$this->retryable   = (bool) ( $args['retryable'] ?? false );
		$this->uncertain   = (bool) ( $args['uncertain'] ?? false );
		$this->retry_after = max( 0, (int) ( $args['retry_after'] ?? 0 ) );
	}

	/**
	 * Removes anything that may look like a credential and caps the length.
	 *
	 * @param string $text Text.
	 */
	public static function scrub( string $text ): string {
		$text = (string) preg_replace( '/Bearer\s+[^\s"\']+/i', 'Bearer [redacted]', $text );
		$text = (string) preg_replace( '/data:image\/[a-z0-9.+-]+;base64,[A-Za-z0-9+\/=]{20,}/i', 'data:image/…;base64,[omitted]', $text );
		$text = wp_strip_all_tags( $text );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, 500 );
		}
		return substr( $text, 0, 500 );
	}

	/**
	 * Array representation for REST responses and the jobs table.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'message'     => $this->getMessage(),
			'category'    => $this->category,
			'http_status' => $this->http_status,
			'code'        => $this->api_code,
			'detail'      => $this->detail,
			'retryable'   => $this->retryable,
			'uncertain'   => $this->uncertain,
			'retry_after' => $this->retry_after,
		);
	}
}
