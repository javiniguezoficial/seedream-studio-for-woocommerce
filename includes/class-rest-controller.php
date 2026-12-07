<?php
/**
 * Authenticated REST API used by the admin UI.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Every route requires a logged-in user with the right capability (cookie auth + wp_rest
 * nonce, or application passwords). Product-scoped routes also check edit_post on the product.
 * No public routes exist; the API key is never returned.
 */
class Rest_Controller {

	public const NS = 'seedream-studio/v1';

	/**
	 * Plugin service.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers routes.
	 */
	public function register_routes(): void {
		$studio   = array( Capabilities::class, 'can_use_studio' );
		$batch    = array( Capabilities::class, 'can_batch' );
		$settings = array( Capabilities::class, 'can_manage_settings' );
		$id_arg   = array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		$routes = array(
			array( '/status', 'GET', 'status', $studio, array() ),
			array(
				'/products',
				'GET',
				'products',
				$studio,
				array(
					'search'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'category' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
				),
			),
			array( '/products/(?P<id>\d+)', 'GET', 'product', $studio, $id_arg ),
			array( '/products/(?P<id>\d+)/restore', 'POST', 'restore_original', $studio, $id_arg ),
			array( '/categories', 'GET', 'categories', $studio, array() ),
			array( '/prompts/ad', 'POST', 'ad_prompt', $studio, array() ),
			array( '/jobs', 'GET', 'list_jobs', $studio, array() ),
			array( '/jobs', 'POST', 'create_jobs', $studio, array() ),
			array( '/jobs/(?P<id>\d+)', 'GET', 'get_job', $studio, $id_arg ),
			array( '/jobs/(?P<id>\d+)/run', 'POST', 'run_job', $studio, $id_arg ),
			array( '/jobs/(?P<id>\d+)/retry', 'POST', 'retry_job', $studio, $id_arg ),
			array( '/jobs/(?P<id>\d+)/retry-downloads', 'POST', 'retry_downloads', $studio, $id_arg ),
			array( '/jobs/(?P<id>\d+)/layers', 'GET', 'job_layers', $studio, $id_arg ),
			array( '/results', 'GET', 'list_results', $studio, array() ),
			array( '/results/(?P<id>\d+)/review', 'POST', 'review_result', $studio, $id_arg ),
			array( '/results/(?P<id>\d+)/marketing', 'POST', 'marketing_result', $studio, $id_arg ),
			array( '/results/(?P<id>\d+)/featured', 'POST', 'featured_result', $studio, $id_arg ),
			array( '/results/(?P<id>\d+)/gallery', 'POST', 'gallery_result', $studio, $id_arg ),
			array( '/results/(?P<id>\d+)', 'DELETE', 'delete_result', $studio, $id_arg ),
			array( '/stats', 'GET', 'stats', $studio, array() ),
			array( '/batches', 'GET', 'list_batches', $batch, array() ),
			array( '/batches', 'POST', 'create_batch', $batch, array() ),
			array( '/batches/(?P<id>\d+)', 'GET', 'get_batch', $batch, $id_arg ),
			array( '/batches/(?P<id>\d+)/cancel', 'POST', 'cancel_batch', $batch, $id_arg ),
			array( '/batches/(?P<id>\d+)/resume', 'POST', 'resume_batch', $batch, $id_arg ),
			array( '/batches/(?P<id>\d+)/retry', 'POST', 'retry_batch', $batch, $id_arg ),
			array( '/diagnostics', 'GET', 'diagnostics', $batch, array() ),
			array( '/settings/test-connection', 'POST', 'test_connection', $settings, array() ),
		);

		foreach ( $routes as [ $path, $method, $callback, $permission, $args ] ) {
			register_rest_route(
				self::NS,
				$path,
				array(
					'methods'             => $method,
					'callback'            => array( $this, $callback ),
					'permission_callback' => $permission,
					'args'                => $args,
				)
			);
		}
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * Converts an exception to a REST error.
	 *
	 * @param Api_Exception $e Exception.
	 */
	private function error( Api_Exception $e ): \WP_Error {
		$status = match ( $e->category ) {
			'invalid', 'input', 'limit' => 400,
			'forbidden' => 403,
			'config' => 409,
			'rate_limit' => 429,
			default => 502,
		};
		$data           = $e->to_array();
		$data['status'] = $status;
		return new \WP_Error( 'sdst_' . $e->category, $e->getMessage(), $data );
	}

	/**
	 * Generic forbidden / not found error.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private function fail( string $message, int $status = 403 ): \WP_Error {
		return new \WP_Error( 'sdst_error', $message, array( 'status' => $status ) );
	}

	/**
	 * Loads a job the current user may access.
	 *
	 * @param int $id Job ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function accessible_job( int $id ) {
		$job = $this->plugin->jobs->get_job( $id );
		if ( ! $job ) {
			return $this->fail( __( 'Job not found.', 'seedream-studio-for-woocommerce' ), 404 );
		}
		if ( ! Capabilities::can_edit_product( (int) $job['product_id'] ) ) {
			return $this->fail( __( 'You are not allowed to access this job.', 'seedream-studio-for-woocommerce' ) );
		}
		return $job;
	}

	/**
	 * Loads a result the current user may modify.
	 *
	 * @param int $id Result ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function accessible_result( int $id ) {
		$row = $this->plugin->results->get( $id );
		if ( ! $row ) {
			return $this->fail( __( 'Result not found.', 'seedream-studio-for-woocommerce' ), 404 );
		}
		if ( ! Capabilities::can_edit_product( (int) $row['product_id'] ) ) {
			return $this->fail( __( 'You are not allowed to modify this product.', 'seedream-studio-for-woocommerce' ) );
		}
		return $row;
	}

	/**
	 * Job representation for the UI.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function job_payload( array $job ): array {
		$labels  = Generation_Manager::mode_labels();
		$results = array();
		foreach ( $this->plugin->results->for_job( (int) $job['id'] ) as $row ) {
			$results[] = $this->result_payload( $row );
		}
		$payload = array(
			'id'                   => (int) $job['id'],
			'batch_id'             => (int) $job['batch_id'],
			'product_id'           => (int) $job['product_id'],
			'mode'                 => $job['mode'],
			'mode_label'           => $labels[ $job['mode'] ] ?? $job['mode'],
			'status'               => $job['status'],
			'model'                => $job['model'],
			'prompt'               => $job['prompt'],
			'params'               => $job['params'],
			'source_attachment_id' => (int) $job['source_attachment_id'],
			'source'               => Media_Manager::image_payload( (int) $job['source_attachment_id'], 'source' ),
			'parent_job_id'        => (int) $job['parent_job_id'],
			'requested_images'     => (int) $job['requested_images'],
			'generated_images'     => (int) $job['generated_images'],
			'saved_images'         => (int) $job['saved_images'],
			'usage_reported'       => (bool) $job['usage_reported'],
			'output_tokens'        => (int) $job['output_tokens'],
			'estimated_cost'       => (float) ( $this->plugin->settings->estimated_job_cost( $job ) ?? 0 ),
			'error_code'           => (string) $job['error_code'],
			'error_message'        => (string) $job['error_message'],
			'attempts'             => (int) $job['attempts'],
			'duration_ms'          => (int) $job['duration_ms'],
			'created_at'           => mysql_to_rfc3339( (string) $job['created_at'] ),
			'finished_at'          => $job['finished_at'] ? mysql_to_rfc3339( (string) $job['finished_at'] ) : null,
			'can_retry_download'   => ! empty( $job['pending_downloads'] ),
			'results'              => $results,
		);
		if ( 'layers' === $job['mode'] && 'completed' === $job['status'] ) {
			$payload['layers']  = $this->plugin->layers->for_ui( (int) $job['id'] );
			$payload['zip_url'] = wp_nonce_url( admin_url( 'admin-post.php?action=seedream_studio_layers_zip&job=' . (int) $job['id'] ), 'sdst_layers_zip_' . (int) $job['id'] );
		}
		return $payload;
	}

	/**
	 * Result representation.
	 *
	 * @param array<string,mixed> $row Result row.
	 * @return array<string,mixed>
	 */
	private function result_payload( array $row ): array {
		$image   = Media_Manager::image_payload( (int) $row['attachment_id'], 'generated' );
		$product = wc_get_product( (int) $row['product_id'] );
		$labels  = Generation_Manager::mode_labels();
		return array(
			'id'             => (int) $row['id'],
			'job_id'         => (int) $row['job_id'],
			'product_id'     => (int) $row['product_id'],
			'product_name'   => $product ? wp_strip_all_tags( $product->get_name() ) : '',
			'attachment_id'  => (int) $row['attachment_id'],
			'kind'           => $row['kind'],
			'z_index'        => (int) $row['z_index'],
			'layer_name'     => (string) $row['layer_name'],
			'width'          => (int) $row['width'],
			'height'         => (int) $row['height'],
			'output_format'  => (string) $row['output_format'],
			'background'     => (string) $row['background'],
			'has_alpha'      => (bool) $row['has_alpha'],
			'review_status'  => (string) $row['review_status'],
			'is_marketing'   => (bool) $row['is_marketing'],
			'is_featured'    => $product && (int) $product->get_image_id() === (int) $row['attachment_id'],
			'in_gallery'     => $product && in_array( (int) $row['attachment_id'], array_map( 'intval', $product->get_gallery_image_ids() ), true ),
			'mode'           => (string) ( $row['mode'] ?? '' ),
			'mode_label'     => isset( $row['mode'] ) ? ( $labels[ $row['mode'] ] ?? $row['mode'] ) : '',
			'prompt'         => (string) ( $row['prompt'] ?? '' ),
			'parent_job_id'  => (int) ( $row['parent_job_id'] ?? 0 ),
			'created_at'     => mysql_to_rfc3339( (string) $row['created_at'] ),
			'image'          => $image,
			'download_url'   => $image ? (string) ( wp_get_original_image_url( (int) $row['attachment_id'] ) ? wp_get_original_image_url( (int) $row['attachment_id'] ) : $image['full'] ) : '',
			'edit_media_url' => (string) get_edit_post_link( (int) $row['attachment_id'], 'raw' ),
		);
	}

	/* ---------------------------------------------------------- callbacks */

	/**
	 * GET /status.
	 */
	public function status(): \WP_REST_Response {
		$settings = $this->plugin->settings;
		$model    = $settings->effective_model();
		return new \WP_REST_Response(
			array(
				'configured'   => $this->plugin->credentials->has_key(),
				'key_source'   => $this->plugin->credentials->source(),
				'model'        => $model,
				'model_label'  => Model_Catalog::is_known_model( $model ) ? Model_Catalog::profile( $model )['label'] : $model,
				'profile'      => Model_Catalog::profile( $settings->model_profile() ),
				'last_check'   => $settings->last_check(),
				'images_today' => $this->plugin->jobs->images_used_today(),
				'daily_limit'  => (int) $settings->get( 'daily_image_limit' ),
				'can_settings' => Capabilities::can_manage_settings(),
				'can_batch'    => Capabilities::can_batch(),
			)
		);
	}

	/**
	 * GET /products.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function products( \WP_REST_Request $request ): \WP_REST_Response {
		$result = $this->plugin->products->search(
			(string) $request['search'],
			(int) $request['category'],
			max( 1, (int) $request['page'] ),
			max( 1, min( 50, (int) $request['per_page'] ) )
		);
		return new \WP_REST_Response( $result );
	}

	/**
	 * GET /products/{id}: details + generated versions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function product( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! Capabilities::can_edit_product( $id ) ) {
			return $this->fail( __( 'You are not allowed to edit this product.', 'seedream-studio-for-woocommerce' ) );
		}
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return $this->fail( __( 'Product not found.', 'seedream-studio-for-woocommerce' ), 404 );
		}
		$versions         = $this->plugin->results->query(
			array(
				'product_id'     => $id,
				'exclude_layers' => true,
			),
			1,
			60
		);
		$data             = $this->plugin->products->details( $product );
		$data['versions'] = array_map( array( $this, 'result_payload' ), $versions['items'] );
		return new \WP_REST_Response( $data );
	}

	/**
	 * POST /products/{id}/restore.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function restore_original( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! Capabilities::can_edit_product( $id ) ) {
			return $this->fail( __( 'You are not allowed to edit this product.', 'seedream-studio-for-woocommerce' ) );
		}
		$result = $this->plugin->media->restore_original( $id );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		return new \WP_REST_Response( array( 'restored' => true ) );
	}

	/**
	 * GET /categories.
	 */
	public function categories(): \WP_REST_Response {
		return new \WP_REST_Response( $this->plugin->products->categories() );
	}

	/**
	 * POST /prompts/ad.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function ad_prompt( \WP_REST_Request $request ): \WP_REST_Response {
		$fields = array();
		foreach ( array( 'headline', 'subtitle', 'cta', 'style', 'format' ) as $key ) {
			$fields[ $key ] = sanitize_text_field( (string) $request->get_param( $key ) );
		}
		$fields['extra'] = sanitize_textarea_field( (string) $request->get_param( 'extra' ) );
		return new \WP_REST_Response( array( 'prompt' => $this->plugin->prompts->build_ad_prompt( $fields ) ) );
	}

	/**
	 * Extracts generation input from a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private function generation_input( \WP_REST_Request $request ): array {
		$input = array();
		foreach ( array( 'mode', 'size', 'aspect', 'output_format', 'background', 'scene', 'quick_edit', 'headline', 'subtitle', 'cta', 'ad_style', 'ad_format' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$input[ $key ] = sanitize_text_field( (string) $request->get_param( $key ) );
			}
		}
		$input['prompt'] = (string) $request->get_param( 'prompt' );
		foreach ( array( 'product_id', 'source_attachment_id', 'parent_job_id', 'max_images', 'images_per_product' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$input[ $key ] = absint( $request->get_param( $key ) );
			}
		}
		foreach ( array( 'use_reference', 'text_recognition', 'auto_featured' ) as $key ) {
			$input[ $key ] = rest_sanitize_boolean( $request->get_param( $key ) );
		}
		$ids = $request->get_param( 'product_ids' );
		if ( is_array( $ids ) ) {
			$input['product_ids'] = array_map( 'absint', $ids );
		}
		return $input;
	}

	/**
	 * POST /jobs: creates 1–4 pending jobs (one image per request on Seedream 5.5).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_jobs( \WP_REST_Request $request ) {
		$input = $this->generation_input( $request );
		$count = 'layers' === ( $input['mode'] ?? '' ) ? 1 : Settings::int_in_range( $request->get_param( 'count' ), 1, 4, (int) $this->plugin->settings->get( 'images_per_generation' ) );
		try {
			$data = $this->plugin->generator->normalize( $input );
			$this->plugin->generator->assert_daily_limit( (int) $data['requested_images'] * $count );
			$jobs = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$jobs[] = $this->job_payload( $this->plugin->generator->create_job( $input ) );
			}
		} catch ( Api_Exception $e ) {
			return $this->error( $e );
		}
		return new \WP_REST_Response( array( 'jobs' => $jobs ), 201 );
	}

	/**
	 * GET /jobs: history list.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function list_jobs( \WP_REST_Request $request ): \WP_REST_Response {
		$filters = History::filters( $request->get_params() );
		$page    = max( 1, absint( $request->get_param( 'page' ) ) );
		$result  = $this->plugin->jobs->query_jobs( $filters, $page, 20 );
		$items   = array();
		foreach ( $result['items'] as $job ) {
			if ( Capabilities::can_edit_product( (int) $job['product_id'] ) ) {
				$payload                 = $this->job_payload( $job );
				$product                 = wc_get_product( (int) $job['product_id'] );
				$payload['product_name'] = $product ? wp_strip_all_tags( $product->get_name() ) : '#' . $job['product_id'];
				$items[]                 = $payload;
			}
		}
		return new \WP_REST_Response(
			array(
				'items' => $items,
				'total' => $result['total'],
				'pages' => (int) ceil( $result['total'] / 20 ),
			)
		);
	}

	/**
	 * GET /jobs/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_job( \WP_REST_Request $request ) {
		$job = $this->accessible_job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		return new \WP_REST_Response( $this->job_payload( $job ) );
	}

	/**
	 * POST /jobs/{id}/run: executes a pending studio job synchronously.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run_job( \WP_REST_Request $request ) {
		$job = $this->accessible_job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		if ( (int) $job['batch_id'] > 0 ) {
			return $this->fail( __( 'Batch jobs are processed in the background.', 'seedream-studio-for-woocommerce' ), 400 );
		}
		if ( ! $this->plugin->jobs->claim_job( (int) $job['id'] ) ) {
			// Already running or finished: return the current state (prevents duplicate requests).
			return new \WP_REST_Response( $this->job_payload( (array) $this->plugin->jobs->get_job( (int) $job['id'] ) ) );
		}
		$job = $this->plugin->generator->execute( (int) $job['id'] );
		return new \WP_REST_Response( $this->job_payload( $job ) );
	}

	/**
	 * POST /jobs/{id}/retry: manual retry of a studio job.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function retry_job( \WP_REST_Request $request ) {
		$job = $this->accessible_job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		if ( (int) $job['batch_id'] > 0 ) {
			return $this->fail( __( 'Retry batch items from the Batch Processing page.', 'seedream-studio-for-woocommerce' ), 400 );
		}
		try {
			$this->plugin->generator->assert_daily_limit( (int) $job['requested_images'] );
			$job = $this->plugin->generator->reset_for_retry( (int) $job['id'] );
		} catch ( Api_Exception $e ) {
			return $this->error( $e );
		}
		return new \WP_REST_Response( $this->job_payload( $job ) );
	}

	/**
	 * POST /jobs/{id}/retry-downloads.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function retry_downloads( \WP_REST_Request $request ) {
		$job = $this->accessible_job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		try {
			$job = $this->plugin->generator->retry_downloads( (int) $job['id'] );
		} catch ( Api_Exception $e ) {
			return $this->error( $e );
		}
		return new \WP_REST_Response( $this->job_payload( $job ) );
	}

	/**
	 * GET /jobs/{id}/layers.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function job_layers( \WP_REST_Request $request ) {
		$job = $this->accessible_job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		return new \WP_REST_Response( $this->plugin->layers->for_ui( (int) $job['id'] ) );
	}

	/**
	 * GET /results.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function list_results( \WP_REST_Request $request ): \WP_REST_Response {
		$filters                   = History::filters( $request->get_params() );
		$filters['kind']           = sanitize_key( (string) $request->get_param( 'kind' ) );
		$filters['exclude_layers'] = ! $filters['kind'];
		$page                      = max( 1, absint( $request->get_param( 'page' ) ) );
		$result                    = $this->plugin->results->query( $filters, $page, 24 );
		$items                     = array();
		foreach ( $result['items'] as $row ) {
			if ( Capabilities::can_edit_product( (int) $row['product_id'] ) ) {
				$items[] = $this->result_payload( $row );
			}
		}
		return new \WP_REST_Response(
			array(
				'items' => $items,
				'total' => $result['total'],
				'pages' => (int) ceil( $result['total'] / 24 ),
			)
		);
	}

	/**
	 * POST /results/{id}/review {status}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function review_result( \WP_REST_Request $request ) {
		$row = $this->accessible_result( (int) $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		if ( ! in_array( $status, Result_Repository::REVIEW_STATUSES, true ) ) {
			return $this->fail( __( 'Invalid review status.', 'seedream-studio-for-woocommerce' ), 400 );
		}
		$this->plugin->results->update( (int) $row['id'], array( 'review_status' => $status ) );
		return new \WP_REST_Response( $this->result_payload( (array) $this->plugin->results->get( (int) $row['id'] ) ) );
	}

	/**
	 * POST /results/{id}/marketing {value}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function marketing_result( \WP_REST_Request $request ) {
		$row = $this->accessible_result( (int) $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$value = rest_sanitize_boolean( $request->get_param( 'value' ) );
		$this->plugin->results->update( (int) $row['id'], array( 'is_marketing' => $value ? 1 : 0 ) );
		update_post_meta( (int) $row['attachment_id'], Media_Manager::META_MARKETING, $value ? 1 : 0 );
		return new \WP_REST_Response( $this->result_payload( (array) $this->plugin->results->get( (int) $row['id'] ) ) );
	}

	/**
	 * POST /results/{id}/featured: explicit "set as main image".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function featured_result( \WP_REST_Request $request ) {
		$row = $this->accessible_result( (int) $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$result = $this->plugin->media->set_featured( (int) $row['product_id'], (int) $row['attachment_id'] );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		if ( 'pending' === $row['review_status'] ) {
			$this->plugin->results->update( (int) $row['id'], array( 'review_status' => 'approved' ) );
		}
		return new \WP_REST_Response( $this->result_payload( (array) $this->plugin->results->get( (int) $row['id'] ) ) );
	}

	/**
	 * POST /results/{id}/gallery {action: add|remove}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function gallery_result( \WP_REST_Request $request ) {
		$row = $this->accessible_result( (int) $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( 'remove' === $request->get_param( 'action' ) ) {
			$this->plugin->media->remove_from_gallery( (int) $row['product_id'], (int) $row['attachment_id'] );
		} else {
			$result = $this->plugin->media->add_to_gallery( (int) $row['product_id'], (int) $row['attachment_id'] );
			if ( is_wp_error( $result ) ) {
				$result->add_data( array( 'status' => 400 ) );
				return $result;
			}
			if ( 'pending' === $row['review_status'] ) {
				$this->plugin->results->update( (int) $row['id'], array( 'review_status' => 'approved' ) );
			}
		}
		return new \WP_REST_Response( $this->result_payload( (array) $this->plugin->results->get( (int) $row['id'] ) ) );
	}

	/**
	 * DELETE /results/{id}: deletes a generated image (never originals).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_result( \WP_REST_Request $request ) {
		$row = $this->accessible_result( (int) $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$result = $this->plugin->media->delete_generated( (int) $row['attachment_id'] );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		$this->plugin->results->delete( (int) $row['id'] );
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * GET /stats.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function stats( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( $this->plugin->history->stats( History::filters( $request->get_params() ) ) );
	}

	/**
	 * GET /batches.
	 */
	public function list_batches(): \WP_REST_Response {
		$items = array();
		foreach ( $this->plugin->jobs->list_batches( 20 ) as $batch ) {
			$items[] = $this->plugin->batches->payload( (int) $batch['id'] );
		}
		return new \WP_REST_Response( $items );
	}

	/**
	 * POST /batches.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_batch( \WP_REST_Request $request ) {
		try {
			$result = $this->plugin->batches->create( $this->generation_input( $request ) );
		} catch ( Api_Exception $e ) {
			return $this->error( $e );
		}
		return new \WP_REST_Response( $result, 201 );
	}

	/**
	 * GET /batches/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_batch( \WP_REST_Request $request ) {
		$payload = $this->plugin->batches->payload( (int) $request['id'], true );
		if ( ! $payload ) {
			return $this->fail( __( 'Batch not found.', 'seedream-studio-for-woocommerce' ), 404 );
		}
		return new \WP_REST_Response( $payload );
	}

	/**
	 * POST /batches/{id}/cancel.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function cancel_batch( \WP_REST_Request $request ) {
		try {
			$result = $this->plugin->batches->cancel( (int) $request['id'] );
		} catch ( Api_Exception $e ) {
			return $this->error( $e );
		}
		return new \WP_REST_Response( array_merge( $result, array( 'batch' => $this->plugin->batches->payload( (int) $request['id'], true ) ) ) );
	}

	/**
	 * POST /batches/{id}/resume.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function resume_batch( \WP_REST_Request $request ) {
		try {
			$this->plugin->batches->resume( (int) $request['id'] );
		} catch ( Api_Exception $e ) {
			return $this->error( $e );
		}
		return new \WP_REST_Response( $this->plugin->batches->payload( (int) $request['id'], true ) );
	}

	/**
	 * POST /batches/{id}/retry {job_id?}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function retry_batch( \WP_REST_Request $request ) {
		$job_id = absint( $request->get_param( 'job_id' ) );
		try {
			$count = $this->plugin->batches->retry( (int) $request['id'], $job_id ? $job_id : null );
		} catch ( Api_Exception $e ) {
			return $this->error( $e );
		}
		return new \WP_REST_Response(
			array(
				'requeued' => $count,
				'batch'    => $this->plugin->batches->payload( (int) $request['id'], true ),
			)
		);
	}

	/**
	 * GET /diagnostics.
	 */
	public function diagnostics(): \WP_REST_Response {
		$this->plugin->batches->recover();
		return new \WP_REST_Response( $this->plugin->batches->diagnostics() );
	}

	/**
	 * POST /settings/test-connection: GET /models, which generates nothing and consumes no images.
	 */
	public function test_connection(): \WP_REST_Response {
		$settings = $this->plugin->settings;
		$model    = $settings->effective_model();
		try {
			$models  = $this->plugin->api->list_models();
			$ids     = array_column( $models, 'id' );
			$visible = in_array( $model, $ids, true );
			$is_ep   = ! Model_Catalog::is_known_model( $model );
			$result  = array(
				'ok'            => true,
				'model'         => $model,
				'model_visible' => $visible,
				'models_count'  => count( $models ),
				'message'       => $visible
					? __( 'Connection OK. The API key is valid and the selected model is visible to your account. Activation is confirmed on the first generation.', 'seedream-studio-for-woocommerce' )
					: ( $is_ep
						? __( 'Connection OK. The API key is valid. Custom Endpoint IDs cannot be checked with the model list; they are verified on the first generation.', 'seedream-studio-for-woocommerce' )
						: __( 'Connection OK, but the selected model is not listed for your account. Activate it in the ModelArk console.', 'seedream-studio-for-woocommerce' ) ),
			);
		} catch ( Api_Exception $e ) {
			$result = array(
				'ok'       => false,
				'model'    => $model,
				'category' => $e->category,
				'message'  => $e->getMessage(),
				'detail'   => $e->detail,
			);
		}
		$settings->save_last_check( $result );
		return new \WP_REST_Response( $settings->last_check() );
	}
}
