<?php
/**
 * Batch processing on top of WooCommerce Action Scheduler.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Persistent, sequential queue. Each Action Scheduler run processes exactly one job and
 * re-schedules itself, so no single PHP request has to process the whole catalog.
 */
class Batch_Processor {

	public const HOOK             = 'seedream_studio_run_batch';
	public const MAINTENANCE_HOOK = 'seedream_studio_maintenance';
	public const GROUP            = 'seedream-studio';
	public const HEARTBEAT_OPTION = 'seedream_studio_heartbeat';

	/** Modes available in batches (edit chains and layer decomposition are interactive only). */
	public const BATCH_MODES = array( 'commercial', 'lifestyle', 'transparent', 'ad', 'free' );

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private Settings $settings;
	/**
	 * Jobs service.
	 *
	 * @var Job_Repository
	 */
	private Job_Repository $jobs;
	/**
	 * Generator service.
	 *
	 * @var Generation_Manager
	 */
	private Generation_Manager $generator;

	/**
	 * Constructor.
	 *
	 * @param Settings           $settings  Settings.
	 * @param Job_Repository     $jobs      Jobs.
	 * @param Generation_Manager $generator Generator.
	 */
	public function __construct( Settings $settings, Job_Repository $jobs, Generation_Manager $generator ) {
		$this->settings  = $settings;
		$this->jobs      = $jobs;
		$this->generator = $generator;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( self::HOOK, array( $this, 'run_batch' ), 10, 1 );
		add_action( self::MAINTENANCE_HOOK, array( $this, 'maintenance' ) );
		add_action( 'action_scheduler_init', array( $this, 'schedule_maintenance' ) );
	}

	/**
	 * Whether Action Scheduler is available.
	 */
	public static function scheduler_available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_schedule_single_action' );
	}

	/**
	 * Ensures the recurring maintenance action exists (admin requests only, to save queries).
	 */
	public function schedule_maintenance(): void {
		if ( ! is_admin() || wp_doing_ajax() || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::MAINTENANCE_HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 300, 15 * MINUTE_IN_SECONDS, self::MAINTENANCE_HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Creates a batch and its jobs, then enqueues the runner.
	 *
	 * @param array<string,mixed> $input Input: product_ids, mode, prompt, images_per_product, size, output_format, etc.
	 * @return array{batch:array<string,mixed>,skipped:array<int,array{product_id:int,reason:string}>}
	 * @throws Api_Exception On validation failure.
	 */
	public function create( array $input ): array {
		if ( ! self::scheduler_available() ) {
			throw new Api_Exception( __( 'Action Scheduler (bundled with WooCommerce) is not available, so batches cannot run.', 'seedream-studio-for-woocommerce' ), 'config' );
		}
		if ( ! Plugin::instance()->credentials->has_key() ) {
			throw new Api_Exception( __( 'No BytePlus API key is configured. An administrator must add it in Seedream Studio → Settings.', 'seedream-studio-for-woocommerce' ), 'config' );
		}

		$mode = (string) ( $input['mode'] ?? '' );
		if ( ! in_array( $mode, self::BATCH_MODES, true ) ) {
			throw new Api_Exception( __( 'This mode is not available for batch processing.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}

		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $input['product_ids'] ?? array() ) ) ) ) );
		$max = (int) $this->settings->get( 'batch_max_products' );
		if ( ! $ids ) {
			throw new Api_Exception( __( 'Select at least one product.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}
		if ( count( $ids ) > $max ) {
			/* translators: %d: maximum products per batch. */
			throw new Api_Exception( sprintf( __( 'A batch can include at most %d products (see Settings).', 'seedream-studio-for-woocommerce' ), $max ), 'limit' );
		}

		$per_product = Settings::int_in_range( $input['images_per_product'] ?? 1, 1, (int) $this->settings->get( 'batch_max_images_per_product' ), 1 );

		$jobs    = array();
		$skipped = array();
		foreach ( $ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product || ! Capabilities::can_edit_product( $product_id ) ) {
				$skipped[] = array(
					'product_id' => $product_id,
					'reason'     => __( 'Product not found or not editable.', 'seedream-studio-for-woocommerce' ),
				);
				continue;
			}
			$job_input                         = $input;
			$job_input['product_id']           = $product_id;
			$job_input['source_attachment_id'] = (int) $product->get_image_id();
			if ( in_array( $mode, array( 'transparent', 'free' ), true ) ) {
				$job_input['use_reference'] = $job_input['source_attachment_id'] > 0 && ! empty( $input['use_reference'] );
			}
			try {
				$data = $this->generator->normalize( $job_input );
			} catch ( Api_Exception $e ) {
				$skipped[] = array(
					'product_id' => $product_id,
					'reason'     => $product->get_image_id() ? $e->getMessage() : __( 'The product has no main image to use as reference.', 'seedream-studio-for-woocommerce' ),
				);
				continue;
			}
			if ( ! empty( $input['auto_featured'] ) && $this->settings->get( 'allow_auto_featured' ) ) {
				$data['params']['auto_featured'] = true;
			}
			for ( $i = 0; $i < $per_product; $i++ ) {
				$jobs[] = $data;
			}
		}

		if ( ! $jobs ) {
			throw new Api_Exception( __( 'None of the selected products can be processed.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}

		$requested = array_sum( array_map( static fn( $j ) => (int) $j['requested_images'], $jobs ) );
		$this->generator->assert_daily_limit( $requested );

		$batch_id = $this->jobs->create_batch(
			array(
				'mode'               => $mode,
				'prompt'             => (string) $jobs[0]['prompt'],
				'params'             => $jobs[0]['params'],
				'total_items'        => count( $jobs ),
				'images_per_product' => $per_product,
			)
		);
		foreach ( $jobs as $data ) {
			$data['batch_id'] = $batch_id;
			$this->jobs->create_job( $data );
		}

		$this->enqueue( $batch_id );

		return array(
			'batch'   => $this->payload( $batch_id ),
			'skipped' => $skipped,
		);
	}

	/**
	 * Enqueues the runner unless a runner for this batch is already pending (not counting the
	 * action currently running, so a runner can always schedule its successor).
	 *
	 * @param int $batch_id Batch.
	 * @param int $delay    Delay in seconds.
	 */
	public function enqueue( int $batch_id, int $delay = 0 ): void {
		if ( ! self::scheduler_available() ) {
			return;
		}
		$args = array( 'batch_id' => $batch_id );
		if ( $this->has_pending_runner( $batch_id ) ) {
			return;
		}
		if ( $delay > 0 ) {
			as_schedule_single_action( time() + $delay, self::HOOK, $args, self::GROUP );
		} else {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP );
		}
	}

	/**
	 * Whether a pending (not yet started) runner exists for the batch.
	 *
	 * @param int $batch_id Batch.
	 */
	private function has_pending_runner( int $batch_id ): bool {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return false;
		}
		$ids = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'args'     => array( 'batch_id' => $batch_id ),
				'group'    => self::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			),
			'ids'
		);
		return ! empty( $ids );
	}

	/**
	 * Cancels every scheduled action of the plugin (hooks are unique to this plugin).
	 */
	public static function unschedule_all(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		foreach ( array( self::HOOK, self::MAINTENANCE_HOOK ) as $hook ) {
			as_unschedule_all_actions( $hook );
		}
	}

	/**
	 * Action Scheduler callback: processes ONE job of the batch.
	 *
	 * @param int|array $batch_id Batch ID (Action Scheduler passes the args positionally).
	 */
	public function run_batch( $batch_id ): void {
		$batch_id = is_array( $batch_id ) ? (int) ( $batch_id['batch_id'] ?? 0 ) : (int) $batch_id;
		update_option( self::HEARTBEAT_OPTION, time(), false );

		$ttl = (int) $this->settings->get( 'request_timeout' ) + 600;
		if ( ! $batch_id || ! $this->acquire_lock( $batch_id, $ttl ) ) {
			return; // Another runner is already working on this batch.
		}

		$reschedule = 0;
		try {
			$batch = $this->jobs->get_batch( $batch_id );
			if ( ! $batch ) {
				return;
			}

			if ( 'cancelling' === $batch['status'] ) {
				$this->finish_cancel( $batch_id );
				return;
			}
			if ( ! in_array( $batch['status'], array( 'queued', 'processing' ), true ) ) {
				return;
			}
			if ( 'queued' === $batch['status'] ) {
				$this->jobs->update_batch(
					$batch_id,
					array_filter(
						array(
							'status'     => 'processing',
							'started_at' => $batch['started_at'] ? null : Job_Repository::now(),
						)
					)
				);
			}

			$job_id = $this->jobs->claim_next_batch_job( $batch_id );
			if ( ! $job_id ) {
				$delayed = $this->jobs->next_delayed_time( $batch_id );
				if ( $delayed ) {
					$reschedule = max( 5, $delayed - time() );
					return;
				}
				$this->finalize( $batch_id );
				return;
			}

			$job = $this->generator->execute( $job_id );
			if ( 'failed' === ( $job['status'] ?? '' ) && in_array( $job['error_code'] ?? '', array( 'AuthenticationError', 'AccountOverdueError', 'OperationDenied.ServiceOverdue', 'ModelNotOpen', 'OperationDenied.ServiceNotOpen', 'config', 'limit', 'SetLimitExceeded', 'QuotaExceeded' ), true ) ) {
				// Account-level problems would fail every remaining item: pause instead of wasting requests.
				$this->jobs->update_batch(
					$batch_id,
					array(
						'status'     => 'paused',
						'last_error' => (string) $job['error_message'],
					)
				);
				return;
			}

			$fresh = $this->jobs->get_batch( $batch_id );
			if ( $fresh && 'processing' === $fresh['status'] ) {
				$counts = $this->jobs->batch_counts( $batch_id );
				if ( 0 === $counts['pending'] && 0 === $counts['processing'] ) {
					$this->finalize( $batch_id );
					return;
				}
			}
			if ( $fresh && in_array( $fresh['status'], array( 'queued', 'processing', 'cancelling' ), true ) ) {
				$reschedule = 'pending' === ( $job['status'] ?? '' ) ? max( 5, (int) strtotime( (string) $job['not_before'] . ' UTC' ) - time() ) : 1;
			}
		} finally {
			$this->release_lock( $batch_id );
		}

		if ( $reschedule > 0 ) {
			$this->enqueue( $batch_id, $reschedule );
		}
	}

	/**
	 * Marks a batch completed when no jobs remain pending or processing.
	 *
	 * @param int $batch_id Batch.
	 */
	private function finalize( int $batch_id ): void {
		$counts = $this->jobs->batch_counts( $batch_id );
		if ( $counts['pending'] > 0 || $counts['processing'] > 0 ) {
			return;
		}
		$this->jobs->update_batch(
			$batch_id,
			array(
				'status'      => 'completed',
				'finished_at' => Job_Repository::now(),
			)
		);
	}

	/**
	 * Completes a cancellation once no request is in flight.
	 *
	 * @param int $batch_id Batch.
	 */
	private function finish_cancel( int $batch_id ): void {
		$this->jobs->cancel_pending_batch_jobs( $batch_id );
		$counts = $this->jobs->batch_counts( $batch_id );
		if ( 0 === $counts['processing'] ) {
			$this->jobs->update_batch(
				$batch_id,
				array(
					'status'      => 'cancelled',
					'finished_at' => Job_Repository::now(),
				)
			);
		}
	}

	/**
	 * Cancels a batch. Pending jobs are cancelled locally (never sent, not billed); a request
	 * already sent to BytePlus cannot be cancelled and its result will still be saved.
	 *
	 * @param int $batch_id Batch.
	 * @return array{cancelled:int,in_flight:int}
	 * @throws Api_Exception When the batch cannot be cancelled.
	 */
	public function cancel( int $batch_id ): array {
		if ( ! $this->jobs->transition_batch( $batch_id, array( 'queued', 'processing', 'paused' ), 'cancelling' ) ) {
			throw new Api_Exception( __( 'This batch is not running.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}
		$cancelled = $this->jobs->cancel_pending_batch_jobs( $batch_id );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array( 'batch_id' => $batch_id ), self::GROUP );
		}
		// The runner for an in-flight job will complete the cancellation.
		$counts = $this->jobs->batch_counts( $batch_id );
		if ( 0 === $counts['processing'] ) {
			$this->finish_cancel( $batch_id );
		} else {
			// Let the in-flight job finish; the runner or maintenance completes the cancellation.
			$this->enqueue( $batch_id, 30 );
		}
		return array(
			'cancelled' => $cancelled,
			'in_flight' => $counts['processing'],
		);
	}

	/**
	 * Resumes a paused batch.
	 *
	 * @param int $batch_id Batch.
	 * @throws Api_Exception When not paused.
	 */
	public function resume( int $batch_id ): void {
		if ( ! $this->jobs->transition_batch( $batch_id, array( 'paused' ), 'queued' ) ) {
			throw new Api_Exception( __( 'Only paused batches can be resumed.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}
		$this->jobs->update_batch( $batch_id, array( 'last_error' => null ) );
		$this->enqueue( $batch_id );
	}

	/**
	 * Manually retries failed / interrupted / cancelled jobs of a batch.
	 *
	 * @param int      $batch_id Batch.
	 * @param int|null $job_id   Single job, or null for all retryable jobs.
	 * @return int Number of jobs re-queued.
	 * @throws Api_Exception On invalid state.
	 */
	public function retry( int $batch_id, ?int $job_id = null ): int {
		$batch = $this->jobs->get_batch( $batch_id );
		if ( ! $batch ) {
			throw new Api_Exception( __( 'Batch not found.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}
		if ( 'cancelling' === $batch['status'] ) {
			throw new Api_Exception( __( 'Wait until the cancellation finishes.', 'seedream-studio-for-woocommerce' ), 'invalid' );
		}
		$count     = 0;
		$requested = 0;
		foreach ( $this->jobs->batch_jobs( $batch_id ) as $job ) {
			if ( null !== $job_id && (int) $job['id'] !== $job_id ) {
				continue;
			}
			if ( in_array( $job['status'], array( 'failed', 'interrupted', 'cancelled' ), true ) ) {
				$requested += (int) $job['requested_images'];
				$this->generator->reset_for_retry( (int) $job['id'] );
				++$count;
			}
		}
		if ( $count ) {
			$this->jobs->update_batch(
				$batch_id,
				array(
					'status'      => 'queued',
					'finished_at' => null,
					'last_error'  => null,
				)
			);
			$this->enqueue( $batch_id );
		}
		return $count;
	}

	/**
	 * Recurring maintenance: recover interrupted jobs, revive stalled batches, purge history.
	 */
	public function maintenance(): void {
		update_option( self::HEARTBEAT_OPTION, time(), false );
		$this->recover();

		$days = (int) $this->settings->get( 'history_retention_days' );
		if ( $days > 0 ) {
			$this->jobs->purge_older_than( $days );
		}
	}

	/**
	 * Marks stale processing jobs as interrupted and makes sure active batches have a runner.
	 */
	public function recover(): void {
		$threshold = (int) $this->settings->get( 'request_timeout' ) + 900;
		foreach ( $this->jobs->stale_processing_jobs( $threshold ) as $job_id ) {
			$this->jobs->mark_interrupted( $job_id );
		}
		foreach ( $this->jobs->active_batch_ids() as $batch_id ) {
			$this->enqueue( $batch_id );
		}
	}

	/**
	 * Batch representation for the UI.
	 *
	 * @param int  $batch_id  Batch.
	 * @param bool $with_jobs Include items.
	 * @return array<string,mixed>
	 */
	public function payload( int $batch_id, bool $with_jobs = false ): array {
		$batch = $this->jobs->get_batch( $batch_id );
		if ( ! $batch ) {
			return array();
		}
		$counts   = $this->jobs->batch_counts( $batch_id );
		$done     = $counts['completed'] + $counts['failed'] + $counts['cancelled'] + $counts['interrupted'];
		$progress = $counts['total'] > 0 ? (int) floor( $done / $counts['total'] * 100 ) : 0;
		$labels   = Generation_Manager::mode_labels();

		$out = array(
			'id'          => $batch_id,
			'status'      => $batch['status'],
			'mode'        => $batch['mode'],
			'mode_label'  => $labels[ $batch['mode'] ] ?? $batch['mode'],
			'prompt'      => $batch['prompt'],
			'total'       => $counts['total'],
			'counts'      => $counts,
			'progress'    => $progress,
			'last_error'  => (string) $batch['last_error'],
			'created_at'  => mysql_to_rfc3339( $batch['created_at'] ),
			'started_at'  => $batch['started_at'] ? mysql_to_rfc3339( $batch['started_at'] ) : null,
			'finished_at' => $batch['finished_at'] ? mysql_to_rfc3339( $batch['finished_at'] ) : null,
		);

		if ( $with_jobs ) {
			$out['jobs'] = array();
			$results     = Plugin::instance()->results;
			foreach ( $this->jobs->batch_jobs( $batch_id ) as $job ) {
				$product = wc_get_product( (int) $job['product_id'] );
				$images  = array();
				foreach ( $results->for_job( (int) $job['id'] ) as $row ) {
					$img = Media_Manager::image_payload( (int) $row['attachment_id'], 'generated' );
					if ( $img ) {
						$img['result_id']     = (int) $row['id'];
						$img['review_status'] = $row['review_status'];
						$images[]             = $img;
					}
				}
				$out['jobs'][] = array(
					'id'                 => (int) $job['id'],
					'product_id'         => (int) $job['product_id'],
					'product_name'       => $product ? wp_strip_all_tags( $product->get_name() ) : '#' . $job['product_id'],
					'sku'                => $product ? (string) $product->get_sku() : '',
					'thumb'              => $product && $product->get_image_id() ? (string) wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ) : '',
					'status'             => $job['status'],
					'error_message'      => (string) $job['error_message'],
					'attempts'           => (int) $job['attempts'],
					'not_before'         => $job['not_before'] ? mysql_to_rfc3339( (string) $job['not_before'] ) : null,
					'images'             => $images,
					'can_retry_download' => ! empty( $job['pending_downloads'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Health information about background processing.
	 *
	 * @return array<string,mixed>
	 */
	public function diagnostics(): array {
		$heartbeat = (int) get_option( self::HEARTBEAT_OPTION, 0 );
		$past_due  = 0;
		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			$past_due = count(
				(array) as_get_scheduled_actions(
					array(
						'group'        => self::GROUP,
						'status'       => \ActionScheduler_Store::STATUS_PENDING,
						'date'         => gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS ),
						'date_compare' => '<=',
						'per_page'     => 10,
					),
					'ids'
				)
			);
		}
		$wp_cron_disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		return array(
			'scheduler_available'   => self::scheduler_available(),
			'wp_cron_disabled'      => $wp_cron_disabled,
			'heartbeat'             => $heartbeat ? gmdate( 'c', $heartbeat ) : null,
			'past_due_actions'      => $past_due,
			'healthy'               => self::scheduler_available() && 0 === $past_due,
			'scheduled_actions_url' => admin_url( 'admin.php?page=wc-status&tab=action-scheduler&s=seedream_studio' ),
		);
	}

	/**
	 * Option-based atomic lock (add_option fails when the row exists).
	 *
	 * @param int $batch_id Batch.
	 * @param int $ttl      Seconds before the lock is considered stale.
	 */
	private function acquire_lock( int $batch_id, int $ttl ): bool {
		$name = 'seedream_studio_lock_batch_' . $batch_id;
		if ( add_option( $name, time() + $ttl, '', false ) ) {
			return true;
		}
		$expires = (int) get_option( $name, 0 );
		if ( $expires && $expires < time() ) {
			delete_option( $name );
			return add_option( $name, time() + $ttl, '', false );
		}
		return false;
	}

	/**
	 * Releases the lock.
	 *
	 * @param int $batch_id Batch.
	 */
	private function release_lock( int $batch_id ): void {
		delete_option( 'seedream_studio_lock_batch_' . $batch_id );
	}
}
