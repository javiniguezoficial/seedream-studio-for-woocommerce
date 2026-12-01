<?php
/**
 * Job creation, execution and result persistence.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Orchestrates one generation job: validation → API request → download → media library.
 */
class Generation_Manager {

	public const MODES = array( 'commercial', 'lifestyle', 'edit', 'transparent', 'layers', 'ad', 'free' );

	/** Max automatic retries for rate-limited (not billed) requests inside batches. */
	public const MAX_AUTO_RETRIES = 3;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private Settings $settings;
	/**
	 * Catalog service.
	 *
	 * @var Model_Catalog
	 */
	private Model_Catalog $catalog;
	/**
	 * Api service.
	 *
	 * @var Api_Client
	 */
	private Api_Client $api;
	/**
	 * Jobs service.
	 *
	 * @var Job_Repository
	 */
	private Job_Repository $jobs;
	/**
	 * Results service.
	 *
	 * @var Result_Repository
	 */
	private Result_Repository $results;
	/**
	 * Preparer service.
	 *
	 * @var Image_Preparer
	 */
	private Image_Preparer $preparer;
	/**
	 * Downloader service.
	 *
	 * @var Safe_Downloader
	 */
	private Safe_Downloader $downloader;
	/**
	 * Media service.
	 *
	 * @var Media_Manager
	 */
	private Media_Manager $media;
	/**
	 * Prompts service.
	 *
	 * @var Prompt_Library
	 */
	private Prompt_Library $prompts;

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings   Settings.
	 * @param Model_Catalog     $catalog    Catalog.
	 * @param Api_Client        $api        API client.
	 * @param Job_Repository    $jobs       Jobs.
	 * @param Result_Repository $results    Results.
	 * @param Image_Preparer    $preparer   Image preparer.
	 * @param Safe_Downloader   $downloader Downloader.
	 * @param Media_Manager     $media      Media.
	 * @param Prompt_Library    $prompts    Prompts.
	 */
	public function __construct( Settings $settings, Model_Catalog $catalog, Api_Client $api, Job_Repository $jobs, Result_Repository $results, Image_Preparer $preparer, Safe_Downloader $downloader, Media_Manager $media, Prompt_Library $prompts ) {
		$this->settings   = $settings;
		$this->catalog    = $catalog;
		$this->api        = $api;
		$this->jobs       = $jobs;
		$this->results    = $results;
		$this->preparer   = $preparer;
		$this->downloader = $downloader;
		$this->media      = $media;
		$this->prompts    = $prompts;
	}

	/**
	 * Translated mode labels.
	 *
	 * @return array<string,string>
	 */
	public static function mode_labels(): array {
		return array(
			'commercial'  => __( 'Commercial photo', 'seedream-studio-for-woocommerce' ),
			'lifestyle'   => __( 'Lifestyle', 'seedream-studio-for-woocommerce' ),
			'edit'        => __( 'Consecutive edit', 'seedream-studio-for-woocommerce' ),
			'transparent' => __( 'Transparent PNG', 'seedream-studio-for-woocommerce' ),
			'layers'      => __( 'Layer decomposition', 'seedream-studio-for-woocommerce' ),
			'ad'          => __( 'Ad creative', 'seedream-studio-for-woocommerce' ),
			'free'        => __( 'Free prompt', 'seedream-studio-for-woocommerce' ),
		);
	}

	// ----- Validation & creation -----

	/**
	 * Validates input and normalizes it into job data (no DB writes).
	 *
	 * @param array<string,mixed> $input    Raw input (already type-sanitized by REST).
	 * @param bool                $check_caps Whether to check the current user's permissions.
	 * @return array<string,mixed> Normalized job data.
	 * @throws Api_Exception On validation failure.
	 */
	public function normalize( array $input, bool $check_caps = true ): array {
		$mode = (string) ( $input['mode'] ?? '' );
		if ( ! in_array( $mode, self::MODES, true ) ) {
			throw new Api_Exception( __( 'Unknown generation mode.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}

		$product_id = (int) ( $input['product_id'] ?? 0 );
		$product    = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			throw new Api_Exception( __( 'Select an existing WooCommerce product first.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}
		if ( $check_caps && ! Capabilities::can_edit_product( $product_id ) ) {
			throw new Api_Exception( __( 'You are not allowed to edit this product.', 'seedream-studio-for-woocommerce' ), 'forbidden' );
		}

		$model   = $this->settings->effective_model();
		$profile = Model_Catalog::profile( $this->settings->model_profile() );
		if ( '' === $model ) {
			throw new Api_Exception( __( 'No model is configured.', 'seedream-studio-for-woocommerce' ), 'config' );
		}

		$prompt = trim( sanitize_textarea_field( (string) ( $input['prompt'] ?? '' ) ) );
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $prompt ) > Model_Catalog::MAX_PROMPT_CHARS : strlen( $prompt ) > Model_Catalog::MAX_PROMPT_CHARS ) {
			throw new Api_Exception(
				/* translators: %d: maximum characters. */
				sprintf( __( 'The prompt is too long (maximum %d characters).', 'seedream-studio-for-woocommerce' ), Model_Catalog::MAX_PROMPT_CHARS ),
				'invalid'
			);
		}
		if ( '' === $prompt && 'layers' !== $mode ) {
			throw new Api_Exception( __( 'Write a prompt describing what to generate.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}

		$requires_reference = in_array( $mode, array( 'commercial', 'lifestyle', 'edit', 'ad', 'layers' ), true );
		$use_reference      = $requires_reference || ! empty( $input['use_reference'] );
		$source_id          = $use_reference ? (int) ( $input['source_attachment_id'] ?? 0 ) : 0;

		if ( $use_reference ) {
			if ( $source_id <= 0 ) {
				throw new Api_Exception( __( 'Select a reference image.', 'seedream-studio-for-woocommerce' ), 'invalid' );
			}
			if ( ! $this->reference_allowed( $product, $source_id, $check_caps ) ) {
				throw new Api_Exception( __( 'The selected reference image is not available for this product.', 'seedream-studio-for-woocommerce' ), 'forbidden' );
			}
		}

		$params = array(
			'profile'       => $this->settings->model_profile(),
			'use_reference' => $use_reference,
			'watermark'     => (bool) $this->settings->get( 'watermark' ),
		);

		$requested = 1;

		if ( 'layers' === $mode ) {
			$size = (string) ( $input['size'] ?? 'auto' );
			if ( ! Model_Catalog::is_valid_layer_size( $size ) ) {
				$size = 'auto';
			}
			$params['size']          = $size;
			$params['output_format'] = in_array( $input['output_format'] ?? '', array( 'png', 'jpeg' ), true ) ? $input['output_format'] : 'png';
			if ( ! empty( $profile['layer_max_images'] ) ) {
				$hard                       = (int) $this->settings->get( 'layer_hard_limit' );
				$max                        = Settings::int_in_range( $input['max_images'] ?? null, Model_Catalog::LAYER_MIN_IMAGES, $hard, (int) $this->settings->get( 'layer_max_images' ) );
				$params['max_images']       = $max;
				$params['text_recognition'] = ! empty( $input['text_recognition'] ) && ! empty( $profile['text_recognition'] );
				$requested                  = $max;
			} else {
				$requested = 1 + (int) $profile['layer_max_layers'];
			}
			$mime                     = (string) get_post_mime_type( $source_id );
			$params['reference_mime'] = $mime;
		} else {
			$tier   = (string) ( $input['size'] ?? $this->settings->get( 'default_size' ) );
			$aspect = (string) ( $input['aspect'] ?? '' );
			if ( 'ad' === $mode ) {
				$formats = $this->prompts->ad_formats();
				$aspect  = $formats[ (string) ( $input['ad_format'] ?? 'square' ) ]['aspect'] ?? '1:1';
			}
			$size = $tier;
			if ( '' !== $aspect ) {
				$dims = Model_Catalog::dimensions_for( in_array( $tier, Model_Catalog::SIZE_TIERS, true ) ? $tier : '2K', $aspect );
				if ( null === $dims ) {
					throw new Api_Exception( __( 'Unsupported aspect ratio.', 'seedream-studio-for-woocommerce' ), 'invalid' );
				}
				$size = $dims;
			}
			if ( ! Model_Catalog::is_valid_generation_size( $size, $params['profile'] ) ) {
				throw new Api_Exception( __( 'The selected size is not supported by the model.', 'seedream-studio-for-woocommerce' ), 'invalid' );
			}
			$params['size']   = $size;
			$params['aspect'] = $aspect;

			$format = in_array( $input['output_format'] ?? '', array( 'png', 'jpeg' ), true ) ? (string) $input['output_format'] : (string) $this->settings->get( 'default_output_format' );

			$background = (string) ( $input['background'] ?? '' );
			if ( 'transparent' === $mode ) {
				$background = 'transparent';
				$format     = 'png';
				if ( ! $use_reference && empty( $profile['text_to_rgba'] ) ) {
					throw new Api_Exception( __( 'The selected model cannot create transparent images from text only. Use a reference image or Seedream 5.5.', 'seedream-studio-for-woocommerce' ), 'invalid' );
				}
				if ( $use_reference && ! empty( $profile['rgba_needs_alpha'] ) ) {
					$path = get_attached_file( $source_id );
					if ( ! $path || 'image/png' !== get_post_mime_type( $source_id ) || ! Safe_Downloader::png_has_alpha( (string) $path ) ) {
						throw new Api_Exception( __( 'Seedream 5.0 needs a PNG reference with an alpha channel for transparent output. Use Seedream 5.5 for regular photos.', 'seedream-studio-for-woocommerce' ), 'invalid' );
					}
				}
			} elseif ( 'edit' === $mode && '' === $background ) {
				// BytePlus recommends opaque output for more consistent multi-turn editing.
				$background = 'opaque';
			}
			if ( '' !== $background && ! in_array( $background, (array) $profile['background_values'], true ) ) {
				$background = '';
			}
			if ( 'transparent' === $background ) {
				$format = 'png';
			}
			$params['output_format'] = $format;
			$params['background']    = $background;
		}

		foreach ( array( 'scene', 'quick_edit', 'headline', 'subtitle', 'cta', 'ad_style', 'ad_format' ) as $extra ) {
			if ( isset( $input[ $extra ] ) && '' !== $input[ $extra ] ) {
				$params[ $extra ] = sanitize_text_field( (string) $input[ $extra ] );
			}
		}

		$parent_job_id = (int) ( $input['parent_job_id'] ?? 0 );
		if ( $parent_job_id ) {
			$parent = $this->jobs->get_job( $parent_job_id );
			if ( ! $parent || (int) $parent['product_id'] !== $product_id ) {
				$parent_job_id = 0;
			}
		}

		return array(
			'product_id'           => $product_id,
			'mode'                 => $mode,
			'model'                => $model,
			'prompt'               => $prompt,
			'params'               => $params,
			'source_attachment_id' => $source_id,
			'parent_job_id'        => $parent_job_id,
			'requested_images'     => $requested,
			'cost_per_image'       => (float) ( $this->settings->cost_per_image() ?? 0 ),
		);
	}

	/**
	 * Whether the reference attachment can be used with this product.
	 *
	 * @param \WC_Product $product       Product.
	 * @param int         $attachment_id Attachment.
	 * @param bool        $check_caps    Check the current user.
	 */
	private function reference_allowed( \WC_Product $product, int $attachment_id, bool $check_caps ): bool {
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}
		$own   = array_map( 'intval', array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
		$own[] = (int) get_post_meta( $product->get_id(), Media_Manager::META_ORIGINAL_IMAGE, true );
		$orig  = get_post_meta( $product->get_id(), Media_Manager::META_ORIGINAL_GALLERY, true );
		if ( is_array( $orig ) ) {
			$own = array_merge( $own, array_map( 'intval', $orig ) );
		}
		if ( in_array( $attachment_id, $own, true ) ) {
			return true;
		}
		if ( (int) get_post_meta( $attachment_id, Media_Manager::META_PRODUCT, true ) === $product->get_id() ) {
			return true;
		}
		return $check_caps && current_user_can( 'edit_post', $attachment_id );
	}

	/**
	 * Throws when the daily image limit would be exceeded.
	 *
	 * @param int $requested Images about to be requested.
	 * @throws Api_Exception When over the limit.
	 */
	public function assert_daily_limit( int $requested ): void {
		$limit = (int) $this->settings->get( 'daily_image_limit' );
		if ( $limit <= 0 ) {
			return;
		}
		$used = $this->jobs->images_used_today();
		if ( $used + $requested > $limit ) {
			throw new Api_Exception(
				sprintf(
					/* translators: 1: images used today, 2: daily limit. */
					__( 'Daily image limit reached (%1$d of %2$d images used or reserved today). An administrator can change the limit in Settings.', 'seedream-studio-for-woocommerce' ),
					$used,
					$limit
				),
				'limit'
			);
		}
	}

	/**
	 * Creates a pending job.
	 *
	 * @param array<string,mixed> $input    Input.
	 * @param int                 $batch_id Batch ID (0 for studio jobs).
	 * @return array<string,mixed> Job.
	 * @throws Api_Exception On failure.
	 */
	public function create_job( array $input, int $batch_id = 0 ): array {
		if ( ! Plugin::instance()->credentials->has_key() ) {
			throw new Api_Exception( __( 'No BytePlus API key is configured. An administrator must add it in Seedream Studio → Settings.', 'seedream-studio-for-woocommerce' ), 'config' );
		}
		$data = $this->normalize( $input );
		if ( 0 === $batch_id ) {
			$this->assert_daily_limit( (int) $data['requested_images'] );
		}
		$data['batch_id'] = $batch_id;
		$id               = $this->jobs->create_job( $data );
		return (array) $this->jobs->get_job( $id );
	}

	// ----- Execution -----

	/**
	 * Builds the API request body. Contains the Base64 reference: never persist or log it.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 * @throws Api_Exception When the reference image is invalid.
	 */
	public function build_payload( array $job ): array {
		$params  = (array) $job['params'];
		$profile = Model_Catalog::profile( (string) ( $params['profile'] ?? Model_Catalog::DEFAULT_MODEL ) );

		$payload = array(
			'model'           => (string) $job['model'],
			'response_format' => 'url',
			'watermark'       => (bool) ( $params['watermark'] ?? true ),
		);
		if ( '' !== (string) $job['prompt'] ) {
			$payload['prompt'] = (string) $job['prompt'];
		}

		if ( 'layers' === $job['mode'] ) {
			$ref                            = $this->preparer->prepare( (int) $job['source_attachment_id'], true );
			$payload['image']               = $ref['data_uri'];
			$payload['layer_decomposition'] = true;
			$payload['size']                = (string) ( $params['size'] ?? 'auto' );
			$payload['output_format']       = (string) ( $params['output_format'] ?? 'png' );
			if ( ! empty( $profile['layer_max_images'] ) ) {
				$options = array( 'max_images' => (int) ( $params['max_images'] ?? 5 ) );
				if ( ! empty( $params['text_recognition'] ) ) {
					$options['text_recognition'] = true;
				}
				$payload['layer_decomposition_options'] = $options;
			}
			// "background" must not be sent with layer decomposition (documented error).
		} else {
			if ( ! empty( $params['use_reference'] ) && (int) $job['source_attachment_id'] > 0 ) {
				$ref              = $this->preparer->prepare( (int) $job['source_attachment_id'], false );
				$payload['image'] = $ref['data_uri'];
			}
			$payload['size']          = (string) ( $params['size'] ?? '2K' );
			$payload['output_format'] = (string) ( $params['output_format'] ?? 'png' );
			if ( ! empty( $params['background'] ) ) {
				$payload['background'] = (string) $params['background'];
			}
		}

		if ( $this->settings->get( 'safety_identifier' ) ) {
			$payload['safety_identifier'] = self::safety_identifier( (int) $job['user_id'] );
		}

		/**
		 * Filters the request body (advanced). The image data URI is included; do not log it.
		 *
		 * @param array $payload Request body.
		 * @param array $job     Job.
		 */
		return (array) apply_filters( 'seedream_studio_request_payload', $payload, $job );
	}

	/**
	 * Stable, non-reversible end-user identifier recommended by BytePlus (≤ 64 chars).
	 *
	 * @param int $user_id User.
	 */
	public static function safety_identifier( int $user_id ): string {
		return substr( hash_hmac( 'sha256', 'sdst-user-' . $user_id . '-' . home_url(), wp_salt( 'nonce' ) ), 0, 64 );
	}

	/**
	 * Runs a claimed (processing) job synchronously.
	 *
	 * @param int $job_id Job.
	 * @return array<string,mixed> Updated job.
	 * @throws Api_Exception Never: every error is caught and stored on the job.
	 */
	public function execute( int $job_id ): array {
		$job = $this->jobs->get_job( $job_id );
		if ( ! $job || 'processing' !== $job['status'] ) {
			return (array) $job;
		}

		ignore_user_abort( true );
		$timeout = (int) $this->settings->get( 'request_timeout' );
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( $timeout + 300 );
		}

		$started      = microtime( true );
		$sent         = false;
		$generated_ok = false;

		try {
			$payload = $this->build_payload( $job );
			$this->jobs->update_job( $job_id, array( 'api_requests' => (int) $job['api_requests'] + 1 ) );
			$sent   = true;
			$result = $this->api->generate( $payload );
			unset( $payload );
			$generated_ok = true; // From here on, images exist on BytePlus (and may be billed).

			$generated = $result['usage_reported'] ? (int) $result['usage']['generated_images'] : count( $result['data'] );
			$this->jobs->update_job(
				$job_id,
				array(
					'generated_images' => $generated,
					'input_images'     => (int) $result['usage']['input_images'],
					'output_tokens'    => (int) $result['usage']['output_tokens'],
					'total_tokens'     => (int) $result['usage']['total_tokens'],
					'usage_reported'   => $result['usage_reported'] ? 1 : 0,
					'estimated_cost'   => round( $generated * (float) $job['cost_per_image'], 4 ),
				)
			);

			$items = $this->normalize_items( $result['data'], 'layers' === $job['mode'] );
			if ( ! $items ) {
				throw new Api_Exception( __( 'BytePlus answered successfully but returned no images.', 'seedream-studio-for-woocommerce' ), 'response', array( 'detail' => 'Empty data[]' ) );
			}

			// Keep the temporary URLs (valid 24 h) only until each image is saved.
			$this->jobs->update_job( $job_id, array( 'pending_downloads' => $items ) );

			$job     = (array) $this->jobs->get_job( $job_id );
			$outcome = $this->save_items( $job, $items );
			$status  = 'completed';
			$fields  = array(
				'status'            => $status,
				'saved_images'      => $outcome['saved'],
				'pending_downloads' => $outcome['failed'] ? $outcome['failed'] : null,
				'finished_at'       => Job_Repository::now(),
				'duration_ms'       => (int) round( ( microtime( true ) - $started ) * 1000 ),
				'not_before'        => null,
			);
			if ( $outcome['failed'] ) {
				$fields['error_code']    = 'download_partial';
				$fields['error_message'] = sprintf(
					/* translators: 1: failed images, 2: first error message. */
					__( '%1$d image(s) were generated but could not be saved: %2$s You can retry the download for up to 24 hours.', 'seedream-studio-for-woocommerce' ),
					count( $outcome['failed'] ),
					$outcome['error']
				);
			}
			$this->jobs->update_job( $job_id, $fields );

			// Optional automatic main-image replacement: only for batches, only when an
			// administrator explicitly enabled it in Settings. Originals are kept for restore.
			if ( ! empty( $job['params']['auto_featured'] ) && $this->settings->get( 'allow_auto_featured' ) && $outcome['attachments'] && 'image' === ( $items[0]['kind'] ?? '' ) ) {
				$this->media->set_featured( (int) $job['product_id'], (int) $outcome['attachments'][0] );
			}
		} catch ( Api_Exception $e ) {
			$this->handle_failure( $job, $e, $sent, $started );
		} catch ( \Throwable $e ) {
			$fresh = (array) $this->jobs->get_job( $job_id );
			if ( $generated_ok && ! empty( $fresh['pending_downloads'] ) ) {
				// The API already returned images: keep them recoverable instead of "interrupted".
				$this->jobs->update_job(
					$job_id,
					array(
						'status'        => 'completed',
						'error_code'    => 'download_partial',
						'error_message' => __( 'The images were generated but could not be saved. Use “Retry download” (available for 24 hours) to save them without a new request.', 'seedream-studio-for-woocommerce' ) . "\n" . Api_Exception::scrub( get_class( $e ) . ': ' . $e->getMessage() ),
						'finished_at'   => Job_Repository::now(),
						'duration_ms'   => (int) round( ( microtime( true ) - $started ) * 1000 ),
					)
				);
				return (array) $this->jobs->get_job( $job_id );
			}
			$this->handle_failure(
				$job,
				new Api_Exception(
					__( 'An unexpected error occurred while processing the job.', 'seedream-studio-for-woocommerce' ),
					'internal',
					array(
						'detail'    => get_class( $e ) . ': ' . $e->getMessage(),
						'uncertain' => $sent,
					)
				),
				$sent,
				$started
			);
		}

		return (array) $this->jobs->get_job( $job_id );
	}

	/**
	 * Records a failure, applying the cost-safe retry policy.
	 *
	 * @param array<string,mixed> $job     Job.
	 * @param Api_Exception       $e       Error.
	 * @param bool                $sent    Whether the API request was attempted.
	 * @param float               $started Start time.
	 */
	private function handle_failure( array $job, Api_Exception $e, bool $sent, float $started ): void {
		$fresh  = (array) $this->jobs->get_job( (int) $job['id'] );
		$fields = array(
			'error_code'    => $e->api_code ? $e->api_code : $e->category,
			'error_message' => trim( $e->getMessage() . ( $e->detail ? "\n" . $e->detail : '' ) ),
			'duration_ms'   => (int) round( ( microtime( true ) - $started ) * 1000 ),
		);
		if ( $sent ) {
			$fields['api_failures'] = (int) ( $fresh['api_failures'] ?? 0 ) + 1;
		}

		// Rate limits are rejected before generation (not billed): batch jobs are re-queued.
		if ( $e->retryable && (int) $job['batch_id'] > 0 && (int) $fresh['attempts'] < self::MAX_AUTO_RETRIES ) {
			$fields['status']     = 'pending';
			$fields['not_before'] = gmdate( 'Y-m-d H:i:s', time() + max( 30, $e->retry_after ) );
			$this->jobs->update_job( (int) $job['id'], $fields );
			return;
		}

		$fields['status']      = $e->uncertain ? 'interrupted' : 'failed';
		$fields['finished_at'] = Job_Repository::now();
		$this->jobs->update_job( (int) $job['id'], $fields );
	}

	/**
	 * Normalizes API data[] items into storable descriptors (no image bytes).
	 *
	 * @param array<int,array<string,mixed>> $data   API items.
	 * @param bool                           $layers Layer decomposition.
	 * @return array<int,array<string,mixed>>
	 */
	public function normalize_items( array $data, bool $layers ): array {
		$items = array();
		foreach ( $data as $index => $item ) {
			if ( isset( $item['error'] ) || empty( $item['url'] ) || ! is_string( $item['url'] ) ) {
				continue;
			}
			$z     = isset( $item['z_index'] ) ? (int) $item['z_index'] : ( $layers ? (int) $index : 0 );
			$entry = array(
				'url'           => esc_url_raw( $item['url'], array( 'https' ) ),
				'size'          => isset( $item['size'] ) ? sanitize_text_field( (string) $item['size'] ) : '',
				'output_format' => isset( $item['output_format'] ) ? sanitize_key( (string) $item['output_format'] ) : '',
				'background'    => isset( $item['background'] ) ? sanitize_key( (string) $item['background'] ) : '',
				'kind'          => $layers ? ( 0 === $z ? 'layer_base' : 'layer' ) : 'image',
				'z_index'       => $z,
				'expires'       => time() + DAY_IN_SECONDS - 600,
			);
			if ( '' === $entry['url'] ) {
				continue;
			}
			if ( $layers ) {
				$entry['name']         = isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '';
				$entry['description']  = isset( $item['description'] ) ? sanitize_textarea_field( (string) $item['description'] ) : '';
				$entry['bounding_box'] = self::sanitize_bbox( $item['bounding_box'] ?? null );
				if ( isset( $item['text_recognition'] ) && is_array( $item['text_recognition'] ) ) {
					$entry['text_recognition'] = self::sanitize_ocr( $item['text_recognition'] );
				}
			}
			$items[] = $entry;
		}
		usort( $items, static fn( $a, $b ) => $a['z_index'] <=> $b['z_index'] );
		return $items;
	}

	/**
	 * Keeps only the documented numeric bounding box structure.
	 *
	 * @param mixed $bbox Raw.
	 * @return array{absolute?:int[],normalized?:int[]}|null
	 */
	public static function sanitize_bbox( $bbox ): ?array {
		if ( ! is_array( $bbox ) ) {
			return null;
		}
		$out = array();
		foreach ( array( 'absolute', 'normalized' ) as $key ) {
			if ( isset( $bbox[ $key ] ) && is_array( $bbox[ $key ] ) && 4 === count( $bbox[ $key ] ) ) {
				$out[ $key ] = array_map( 'intval', array_values( $bbox[ $key ] ) );
			}
		}
		return $out ? $out : null;
	}

	/**
	 * Keeps only documented OCR fields, sanitized.
	 *
	 * @param array<string,mixed> $ocr Raw OCR.
	 * @return array<string,mixed>
	 */
	public static function sanitize_ocr( array $ocr ): array {
		$out = array(
			'text'  => sanitize_textarea_field( (string) ( $ocr['text'] ?? '' ) ),
			'lines' => array(),
		);
		foreach ( (array) ( $ocr['lines'] ?? array() ) as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$entry = array(
				'bounding_box' => self::sanitize_bbox( $line['bounding_box'] ?? null ),
				'runs'         => array(),
			);
			foreach ( (array) ( $line['runs'] ?? array() ) as $run ) {
				if ( ! is_array( $run ) ) {
					continue;
				}
				$style           = is_array( $run['style'] ?? null ) ? $run['style'] : array();
				$color           = strtoupper( (string) ( $style['foreground_color'] ?? '' ) );
				$entry['runs'][] = array(
					'text'  => sanitize_text_field( (string) ( $run['text'] ?? '' ) ),
					'style' => array(
						'similar_font_family' => sanitize_text_field( (string) ( $style['similar_font_family'] ?? '' ) ),
						'foreground_color'    => preg_match( '/^#[0-9A-F]{6}$/', $color ) ? $color : '',
						'bold'                => ! empty( $style['bold'] ),
						'italic'              => ! empty( $style['italic'] ),
						'underline'           => ! empty( $style['underline'] ),
						'strikethrough'       => ! empty( $style['strikethrough'] ),
						'shadow'              => ! empty( $style['shadow'] ),
						'translucent'         => ! empty( $style['translucent'] ),
					),
				);
			}
			$out['lines'][] = $entry;
		}
		return $out;
	}

	/**
	 * Downloads and stores each item. Returns counts and the items that failed.
	 *
	 * @param array<string,mixed>            $job   Job.
	 * @param array<int,array<string,mixed>> $items Items.
	 * @return array{saved:int,failed:array<int,array<string,mixed>>,error:string,attachments:int[]}
	 */
	public function save_items( array $job, array $items ): array {
		$saved  = (int) $job['saved_images'];
		$failed = array();
		$error  = '';
		$ids    = array();
		$labels = self::mode_labels();

		foreach ( $items as $item ) {
			if ( (int) ( $item['expires'] ?? 0 ) < time() ) {
				$error = __( 'The temporary BytePlus URL has expired.', 'seedream-studio-for-woocommerce' );
				continue; // Expired URLs are dropped: they can no longer be downloaded.
			}
			try {
				$file      = $this->downloader->download( (string) $item['url'] );
				$has_alpha = 'image/png' === $file['mime'] && Safe_Downloader::png_has_alpha( $file['path'] );
				$label     = 'layers' === $job['mode'] ? ( 0 === (int) $item['z_index'] ? 'base' : 'layer-' . (int) $item['z_index'] ) : (string) $job['mode'];
				$attach_id = $this->media->import(
					$file,
					(int) $job['product_id'],
					array(
						'job_id'     => (int) $job['id'],
						'source_id'  => (int) $job['source_attachment_id'],
						'prompt'     => (string) $job['prompt'],
						'model'      => (string) $job['model'],
						'mode'       => (string) $job['mode'],
						'mode_label' => $labels[ $job['mode'] ] ?? '',
						'label'      => $label,
					)
				);
				$this->results->create(
					array(
						'job_id'            => (int) $job['id'],
						'product_id'        => (int) $job['product_id'],
						'attachment_id'     => $attach_id,
						'kind'              => $item['kind'],
						'z_index'           => (int) $item['z_index'],
						'layer_name'        => $item['name'] ?? '',
						'layer_description' => $item['description'] ?? '',
						'bounding_box'      => $item['bounding_box'] ?? null,
						'text_recognition'  => $item['text_recognition'] ?? null,
						'width'             => $file['width'],
						'height'            => $file['height'],
						'output_format'     => 'image/png' === $file['mime'] ? 'png' : ( 'image/jpeg' === $file['mime'] ? 'jpeg' : 'webp' ),
						'background'        => (string) $item['background'],
						'has_alpha'         => $has_alpha,
					)
				);
				++$saved;
				$ids[] = $attach_id;
			} catch ( Api_Exception $e ) {
				$failed[] = $item;
				$error    = $e->getMessage();
			} catch ( \Throwable $e ) {
				$failed[] = $item;
				$error    = __( 'Unexpected error while saving the image.', 'seedream-studio-for-woocommerce' ) . ' ' . Api_Exception::scrub( $e->getMessage() );
			}
		}

		return array(
			'saved'       => $saved,
			'failed'      => $failed,
			'error'       => $error,
			'attachments' => $ids,
		);
	}

	/**
	 * Retries downloading images that were generated but not saved (≤ 24 h).
	 *
	 * @param int $job_id Job.
	 * @return array<string,mixed> Job.
	 * @throws Api_Exception When nothing can be retried.
	 */
	public function retry_downloads( int $job_id ): array {
		$job = $this->jobs->get_job( $job_id );
		if ( ! $job || empty( $job['pending_downloads'] ) ) {
			throw new Api_Exception( __( 'There are no pending downloads for this job.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}
		$outcome = $this->save_items( $job, (array) $job['pending_downloads'] );
		$fields  = array(
			'saved_images'      => $outcome['saved'],
			'pending_downloads' => $outcome['failed'] ? $outcome['failed'] : null,
		);
		if ( $outcome['saved'] > (int) $job['saved_images'] && in_array( $job['status'], array( 'interrupted', 'failed' ), true ) ) {
			$fields['status'] = 'completed';
		}
		if ( ! $outcome['failed'] ) {
			$fields['error_code']    = '';
			$fields['error_message'] = null;
		} else {
			$fields['error_message'] = $outcome['error'];
		}
		$this->jobs->update_job( $job_id, $fields );
		return (array) $this->jobs->get_job( $job_id );
	}

	/**
	 * Re-queues a failed, interrupted or cancelled job (manual retry only).
	 *
	 * @param int $job_id Job.
	 * @return array<string,mixed> Job.
	 * @throws Api_Exception When the job cannot be retried.
	 */
	public function reset_for_retry( int $job_id ): array {
		$job = $this->jobs->get_job( $job_id );
		if ( ! $job || ! in_array( $job['status'], array( 'failed', 'interrupted', 'cancelled' ), true ) ) {
			throw new Api_Exception( __( 'Only failed, interrupted or cancelled jobs can be retried.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}
		$this->jobs->update_job(
			$job_id,
			array(
				'status'        => 'pending',
				'not_before'    => null,
				'error_code'    => '',
				'error_message' => null,
				'finished_at'   => null,
				'started_at'    => null,
			)
		);
		return (array) $this->jobs->get_job( $job_id );
	}
}
