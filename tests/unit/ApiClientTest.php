<?php
// phpcs:ignoreFile
use PHPUnit\Framework\TestCase;
use SeedreamStudio\Api_Client;
use SeedreamStudio\Api_Exception;

final class ApiClientTest extends TestCase {
	/** @dataProvider errors */
	public function test_error_mapping( int $status, string $code, string $category, bool $retryable ): void {
		[ $message, $cat, $retry ] = Api_Client::map_error( $status, $code );
		$this->assertSame( $category, $cat, $code );
		$this->assertSame( $retryable, $retry, $code );
		$this->assertNotSame( '', $message );
	}

	public static function errors(): array {
		return array(
			array( 401, 'AuthenticationError', 'auth', false ),
			array( 401, '', 'auth', false ),
			array( 403, 'AccountOverdueError', 'balance', false ),
			array( 403, 'OperationDenied.ServiceOverdue', 'balance', false ),
			array( 404, 'ModelNotOpen', 'model', false ),
			array( 403, 'OperationDenied.ServiceNotOpen', 'model', false ),
			array( 404, 'InvalidEndpointOrModel.NotFound', 'model', false ),
			array( 404, 'InvalidEndpointOrModel.ModelIDAccessDisabled', 'model', false ),
			array( 400, 'InputImageSensitiveContentDetected', 'content', false ),
			array( 400, 'OutputImageSensitiveContentDetected.PolicyViolation', 'content', false ),
			array( 400, 'InvalidImageURL.InvalidFormat', 'input', false ),
			array( 400, 'InvalidParameter', 'invalid', false ),
			array( 429, 'ModelAccountIpmRateLimitExceeded', 'rate_limit', true ),
			array( 429, 'ServerOverloaded', 'rate_limit', true ),
			array( 429, 'QuotaExceeded', 'balance', false ),
			array( 429, 'SetLimitExceeded', 'balance', false ),
			array( 500, 'InternalServiceError', 'server', false ),
			array( 503, '', 'server', false ),
		);
	}

	public function test_retry_after_parsing(): void {
		$this->assertSame( 42, Api_Client::parse_retry_after( '42' ) );
		$this->assertSame( 0, Api_Client::parse_retry_after( '' ) );
		$this->assertSame( 0, Api_Client::parse_retry_after( 'garbage' ) );
		$this->assertEqualsWithDelta( 120, Api_Client::parse_retry_after( gmdate( 'D, d M Y H:i:s \G\M\T', time() + 120 ) ), 2 );
	}

	public function test_fixed_official_base_url(): void {
		$this->assertSame( 'https://ark.ap-southeast.bytepluses.com/api/v3', Api_Client::BASE_URL );
	}

	public function test_scrub_removes_secrets_and_base64(): void {
		$text = Api_Exception::scrub( 'Authorization: Bearer sk-abcdef123456 data:image/png;base64,' . str_repeat( 'A', 200 ) );
		$this->assertStringNotContainsString( 'sk-abcdef123456', $text );
		$this->assertStringNotContainsString( str_repeat( 'A', 50 ), $text );
		$this->assertLessThanOrEqual( 500, strlen( Api_Exception::scrub( str_repeat( 'x', 2000 ) ) ) );
	}

	public function test_exception_flags(): void {
		$e = new Api_Exception( 'msg', 'timeout', array( 'uncertain' => true, 'retry_after' => -5 ) );
		$this->assertTrue( $e->uncertain );
		$this->assertFalse( $e->retryable );
		$this->assertSame( 0, $e->retry_after );
		$this->assertSame( 'timeout', $e->to_array()['category'] );
	}
}
