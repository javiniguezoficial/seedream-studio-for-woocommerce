<?php
/**
 * Settings (WordPress Settings API).
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings. Non-sensitive values live in one autoloaded option; the API key lives in
 * a separate, non-autoloaded, encrypted option managed by Credentials.
 */
final class Settings {

	public const OPTION            = 'seedream_studio_settings';
	public const GROUP             = 'seedream_studio_settings_group';
	public const LAST_CHECK_OPTION = 'seedream_studio_last_check';
	public const KEY_FIELD         = 'seedream_studio_api_key_input';
	public const REMOVE_KEY_FIELD  = 'seedream_studio_remove_api_key';

	/**
	 * Credentials service.
	 *
	 * @var Credentials
	 */
	private Credentials $credentials;

	/**
	 * Request cache.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Constructor.
	 *
	 * @param Credentials $credentials Credentials.
	 */
	public function __construct( Credentials $credentials ) {
		$this->credentials = $credentials;
	}

	/**
	 * Default values.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'model'                        => Model_Catalog::DEFAULT_MODEL,
			'custom_model'                 => '',
			'default_size'                 => '2K',
			'default_output_format'        => 'png',
			'images_per_generation'        => 1,
			'watermark'                    => true,
			'safety_identifier'            => true,
			'cost_per_image'               => '',
			'currency'                     => 'USD',
			'daily_image_limit'            => 50,
			'batch_max_products'           => 25,
			'batch_max_images_per_product' => 2,
			'layer_max_images'             => 5,
			'layer_hard_limit'             => 30,
			'request_timeout'              => 180,
			'allow_auto_featured'          => false,
			'history_retention_days'       => 0,
			'debug_logging'                => false,
			'delete_data_on_uninstall'     => false,
		);
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( $this, 'flush_cache' ) );
	}

	/**
	 * Registers the setting with a strict sanitize callback.
	 */
	public function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Clears the in-request cache.
	 */
	public function flush_cache(): void {
		$this->cache = null;
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->cache;
	}

	/**
	 * Single setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get( string $key ) {
		$all = $this->all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Model ID or Endpoint ID actually sent to the API.
	 */
	public function effective_model(): string {
		$model = (string) $this->get( 'model' );
		if ( 'custom' === $model ) {
			return (string) $this->get( 'custom_model' );
		}
		return $model;
	}

	/**
	 * Capability profile for the active model (custom endpoints use the Seedream 5.5 profile).
	 */
	public function model_profile(): string {
		$model = (string) $this->get( 'model' );
		return 'custom' === $model ? Model_Catalog::DEFAULT_MODEL : $model;
	}

	/**
	 * Configured price per image, or null when not configured.
	 */
	public function cost_per_image(): ?float {
		$value = (string) $this->get( 'cost_per_image' );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		return max( 0.0, (float) $value );
	}

	/**
	 * Estimated cost of a job. Jobs keep the price that was configured when they were created;
	 * jobs created before any price was configured use the current price.
	 *
	 * @param array<string,mixed> $job Job row.
	 * @return float|null Null when no price applies.
	 */
	public function estimated_job_cost( array $job ): ?float {
		if ( (float) ( $job['cost_per_image'] ?? 0 ) > 0 ) {
			return (float) $job['estimated_cost'];
		}
		$price = $this->cost_per_image();
		return null === $price ? null : round( (int) ( $job['generated_images'] ?? 0 ) * $price, 4 );
	}

	/**
	 * Sanitizes the full settings array (also handles the API key fields).
	 *
	 * @param mixed $input Raw input.
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$current  = $this->all();
		$out      = array();

		$model        = isset( $input['model'] ) ? sanitize_text_field( (string) $input['model'] ) : $current['model'];
		$out['model'] = ( 'custom' === $model || Model_Catalog::is_known_model( $model ) ) ? $model : $defaults['model'];

		$custom              = isset( $input['custom_model'] ) ? sanitize_text_field( (string) $input['custom_model'] ) : '';
		$out['custom_model'] = Model_Catalog::is_valid_custom_id( $custom ) ? $custom : '';
		if ( 'custom' === $out['model'] && '' === $out['custom_model'] ) {
			$out['model'] = $defaults['model'];
			add_settings_error( self::OPTION, 'sdst_custom_model', __( 'The custom Endpoint ID is not valid, so the default Seedream 5.5 model was selected.', 'seedream-studio-for-woocommerce' ) );
		}

		$size                = isset( $input['default_size'] ) ? (string) $input['default_size'] : '';
		$out['default_size'] = in_array( $size, Model_Catalog::SIZE_TIERS, true ) ? $size : $defaults['default_size'];

		$format                       = isset( $input['default_output_format'] ) ? (string) $input['default_output_format'] : '';
		$out['default_output_format'] = in_array( $format, array( 'png', 'jpeg' ), true ) ? $format : $defaults['default_output_format'];

		$out['images_per_generation']        = self::int_in_range( $input['images_per_generation'] ?? null, 1, 4, $defaults['images_per_generation'] );
		$out['watermark']                    = ! empty( $input['watermark'] );
		$out['safety_identifier']            = ! empty( $input['safety_identifier'] );
		$out['allow_auto_featured']          = ! empty( $input['allow_auto_featured'] );
		$out['debug_logging']                = ! empty( $input['debug_logging'] );
		$out['delete_data_on_uninstall']     = ! empty( $input['delete_data_on_uninstall'] );
		$out['daily_image_limit']            = self::int_in_range( $input['daily_image_limit'] ?? null, 0, 100000, $defaults['daily_image_limit'] );
		$out['batch_max_products']           = self::int_in_range( $input['batch_max_products'] ?? null, 1, 500, $defaults['batch_max_products'] );
		$out['batch_max_images_per_product'] = self::int_in_range( $input['batch_max_images_per_product'] ?? null, 1, 4, $defaults['batch_max_images_per_product'] );
		$out['layer_hard_limit']             = self::int_in_range( $input['layer_hard_limit'] ?? null, 2, Model_Catalog::LAYER_MAX_IMAGES, $defaults['layer_hard_limit'] );
		$out['layer_max_images']             = self::int_in_range( $input['layer_max_images'] ?? null, 2, $out['layer_hard_limit'], $defaults['layer_max_images'] );
		$out['request_timeout']              = self::int_in_range( $input['request_timeout'] ?? null, 30, 600, $defaults['request_timeout'] );
		$out['history_retention_days']       = self::int_in_range( $input['history_retention_days'] ?? null, 0, 3650, $defaults['history_retention_days'] );

		$cost = isset( $input['cost_per_image'] ) ? trim( str_replace( ',', '.', (string) $input['cost_per_image'] ) ) : '';
		if ( '' !== $cost && ( ! is_numeric( $cost ) || (float) $cost < 0 || (float) $cost > 1000 ) ) {
			add_settings_error( self::OPTION, 'sdst_cost', __( 'The estimated cost per image must be a number between 0 and 1000.', 'seedream-studio-for-woocommerce' ) );
			$cost = (string) $current['cost_per_image'];
		}
		$out['cost_per_image'] = '' === $cost ? '' : (string) round( (float) $cost, 4 );

		$currency        = isset( $input['currency'] ) ? strtoupper( sanitize_text_field( (string) $input['currency'] ) ) : 'USD';
		$out['currency'] = preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : 'USD';

		$this->handle_key_fields();

		$this->cache = null;
		return $out;
	}

	/**
	 * Processes the API key fields posted with the settings form.
	 * options.php has already verified the nonce and the manage_options capability.
	 */
	private function handle_key_fields(): void {
		static $handled = false; // sanitize_callback can run twice when the option is first created.
		if ( $handled || ! Capabilities::can_manage_settings() ) {
			return;
		}
		$handled = true;

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by options.php (settings_fields()).
		if ( ! empty( $_POST[ self::REMOVE_KEY_FIELD ] ) ) {
			$this->credentials->delete_key();
			delete_option( self::LAST_CHECK_OPTION );
			add_settings_error( self::OPTION, 'sdst_key_removed', __( 'The stored API key was removed.', 'seedream-studio-for-woocommerce' ), 'updated' );
			return;
		}

		if ( isset( $_POST[ self::KEY_FIELD ] ) ) {
			// Keys are opaque tokens: only trim and unslash, never transform characters.
			$raw = trim( wp_unslash( (string) $_POST[ self::KEY_FIELD ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( '' !== $raw ) {
				$result = $this->credentials->save_key( $raw );
				if ( is_wp_error( $result ) ) {
					add_settings_error( self::OPTION, 'sdst_key_invalid', $result->get_error_message() );
				} else {
					delete_option( self::LAST_CHECK_OPTION );
					add_settings_error( self::OPTION, 'sdst_key_saved', __( 'API key saved and encrypted. Use “Test connection” to verify it.', 'seedream-studio-for-woocommerce' ), 'updated' );
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Clamps an integer.
	 *
	 * @param mixed $value    Value.
	 * @param int   $min      Min.
	 * @param int   $max      Max.
	 * @param int   $fallback Value used when the input is not numeric.
	 */
	public static function int_in_range( $value, int $min, int $max, int $fallback ): int {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return $fallback;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Stores the result of the last connection test.
	 *
	 * @param array<string,mixed> $result Result.
	 */
	public function save_last_check( array $result ): void {
		$result['time'] = time();
		update_option( self::LAST_CHECK_OPTION, $result, false );
	}

	/**
	 * Last connection test result.
	 *
	 * @return array<string,mixed>|null
	 */
	public function last_check(): ?array {
		$value = get_option( self::LAST_CHECK_OPTION, null );
		return is_array( $value ) ? $value : null;
	}
}
