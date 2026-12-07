<?php
/**
 * Jobs and batches persistence.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom tables, table names are internal constants, values are always prepared.

/**
 * Repository for the jobs and batches tables. All values go through $wpdb->prepare().
 */
class Job_Repository {

	public const JOB_STATUSES   = array( 'pending', 'processing', 'completed', 'failed', 'cancelled', 'interrupted' );
	public const BATCH_STATUSES = array( 'queued', 'processing', 'paused', 'cancelling', 'cancelled', 'completed' );

	/**
	 * Table names.
	 *
	 * @var array{jobs:string,results:string,batches:string}
	 */
	private array $t;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->t = Installer::tables();
	}

	/**
	 * Current UTC datetime.
	 */
	public static function now(): string {
		return current_time( 'mysql', true );
	}

	/* ---------------------------------------------------------------- Jobs */

	/**
	 * Inserts a job.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	public function create_job( array $data ): int {
		global $wpdb;
		$row = array(
			'batch_id'             => (int) ( $data['batch_id'] ?? 0 ),
			'product_id'           => (int) ( $data['product_id'] ?? 0 ),
			'user_id'              => (int) ( $data['user_id'] ?? get_current_user_id() ),
			'mode'                 => (string) ( $data['mode'] ?? '' ),
			'status'               => 'pending',
			'model'                => (string) ( $data['model'] ?? '' ),
			'prompt'               => (string) ( $data['prompt'] ?? '' ),
			'params'               => wp_json_encode( $data['params'] ?? array() ),
			'source_attachment_id' => (int) ( $data['source_attachment_id'] ?? 0 ),
			'parent_job_id'        => (int) ( $data['parent_job_id'] ?? 0 ),
			'requested_images'     => max( 1, (int) ( $data['requested_images'] ?? 1 ) ),
			'cost_per_image'       => (float) ( $data['cost_per_image'] ?? 0 ),
			'created_at'           => self::now(),
		);
		$wpdb->insert( $this->t['jobs'], $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetches a job.
	 *
	 * @param int $id Job ID.
	 * @return array<string,mixed>|null
	 */
	public function get_job( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->t['jobs']} WHERE id = %d", $id ), ARRAY_A );
		return $row ? $this->hydrate_job( $row ) : null;
	}

	/**
	 * Updates job columns.
	 *
	 * @param int                 $id     Job ID.
	 * @param array<string,mixed> $fields Columns.
	 */
	public function update_job( int $id, array $fields ): void {
		global $wpdb;
		foreach ( array( 'params', 'pending_downloads' ) as $json ) {
			if ( array_key_exists( $json, $fields ) && null !== $fields[ $json ] && ! is_string( $fields[ $json ] ) ) {
				$fields[ $json ] = wp_json_encode( $fields[ $json ] );
			}
		}
		$wpdb->update( $this->t['jobs'], $fields, array( 'id' => $id ) );
	}

	/**
	 * Atomically moves a job from pending to processing. Prevents duplicate execution.
	 *
	 * @param int $id Job ID.
	 */
	public function claim_job( int $id ): bool {
		global $wpdb;
		$affected = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->t['jobs']} SET status = 'processing', started_at = %s, attempts = attempts + 1, error_code = '', error_message = NULL WHERE id = %d AND status = 'pending'",
				self::now(),
				$id
			)
		);
		return 1 === (int) $affected;
	}

	/**
	 * Claims the next runnable job of a batch.
	 *
	 * @param int $batch_id Batch.
	 * @return int|null Claimed job ID.
	 */
	public function claim_next_batch_job( int $batch_id ): ?int {
		global $wpdb;
		for ( $i = 0; $i < 3; $i++ ) {
			$id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$this->t['jobs']} WHERE batch_id = %d AND status = 'pending' AND ( not_before IS NULL OR not_before <= %s ) ORDER BY id ASC LIMIT 1",
					$batch_id,
					self::now()
				)
			);
			if ( ! $id ) {
				return null;
			}
			if ( $this->claim_job( $id ) ) {
				return $id;
			}
		}
		return null;
	}

	/**
	 * Earliest not_before timestamp among delayed pending jobs of a batch.
	 *
	 * @param int $batch_id Batch.
	 */
	public function next_delayed_time( int $batch_id ): ?int {
		global $wpdb;
		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(not_before) FROM {$this->t['jobs']} WHERE batch_id = %d AND status = 'pending' AND not_before > %s",
				$batch_id,
				self::now()
			)
		);
		return $value ? (int) strtotime( $value . ' UTC' ) : null;
	}

	/**
	 * Counts jobs of a batch per status.
	 *
	 * @param int $batch_id Batch.
	 * @return array<string,int>
	 */
	public function batch_counts( int $batch_id ): array {
		global $wpdb;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS c FROM {$this->t['jobs']} WHERE batch_id = %d GROUP BY status", $batch_id ), ARRAY_A );
		$counts = array_fill_keys( self::JOB_STATUSES, 0 );
		foreach ( (array) $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['c'];
		}
		$counts['total'] = array_sum( $counts );
		return $counts;
	}

	/**
	 * Jobs of a batch.
	 *
	 * @param int $batch_id Batch.
	 * @return array<int,array<string,mixed>>
	 */
	public function batch_jobs( int $batch_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->t['jobs']} WHERE batch_id = %d ORDER BY id ASC", $batch_id ), ARRAY_A );
		return array_map( array( $this, 'hydrate_job' ), (array) $rows );
	}

	/**
	 * Cancels pending jobs of a batch (never touches jobs already sent to BytePlus).
	 *
	 * @param int $batch_id Batch.
	 */
	public function cancel_pending_batch_jobs( int $batch_id ): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->t['jobs']} SET status = 'cancelled', finished_at = %s, error_message = %s WHERE batch_id = %d AND status = 'pending'",
				self::now(),
				__( 'Cancelled before being sent to BytePlus. Not billed.', 'seedream-studio-for-woocommerce' ),
				$batch_id
			)
		);
	}

	/**
	 * Jobs stuck in processing for longer than $seconds.
	 *
	 * @param int $seconds Threshold.
	 * @return int[]
	 */
	public function stale_processing_jobs( int $seconds ): array {
		global $wpdb;
		$threshold = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$this->t['jobs']} WHERE status = 'processing' AND started_at < %s", $threshold ) ) );
	}

	/**
	 * Marks a job as interrupted, without automatic retry.
	 *
	 * @param int $id Job ID.
	 */
	public function mark_interrupted( int $id ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->t['jobs']} SET status = 'interrupted', finished_at = %s, error_code = 'interrupted', error_message = %s WHERE id = %d AND status = 'processing'",
				self::now(),
				__( 'The process stopped while waiting for BytePlus. The request may have been sent and billed, so it is not retried automatically. Retry it manually if no result appears.', 'seedream-studio-for-woocommerce' ),
				$id
			)
		);
	}

	/**
	 * Images consumed or reserved since the start of the current site day (daily limit).
	 */
	public function images_used_today(): int {
		global $wpdb;
		$start = get_gmt_from_date( wp_date( 'Y-m-d 00:00:00' ) );
		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE( SUM( CASE
					WHEN status IN ('pending','processing','interrupted') THEN requested_images
					WHEN status = 'completed' THEN GREATEST( generated_images, saved_images )
					ELSE generated_images END ), 0 )
				FROM {$this->t['jobs']} WHERE created_at >= %s AND status <> 'cancelled'",
				$start
			)
		);
		return (int) $value;
	}

	/**
	 * Paginated job list with filters.
	 *
	 * @param array<string,mixed> $filters  product_id, status, mode, from, to, batch_id.
	 * @param int                 $page     Page.
	 * @param int                 $per_page Per page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public function query_jobs( array $filters, int $page = 1, int $per_page = 20 ): array {
		global $wpdb;
		[ $where, $args ] = $this->job_where( $filters );
		$offset           = max( 0, ( $page - 1 ) * $per_page );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->t['jobs']} WHERE {$where}", $args ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->t['jobs']} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, $offset ) ) ),
			ARRAY_A
		);
		return array(
			'items' => array_map( array( $this, 'hydrate_job' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Builds a WHERE clause for job filters.
	 *
	 * @param array<string,mixed> $filters Filters.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	public function job_where( array $filters ): array {
		$where = array( '1 = %d' );
		$args  = array( 1 );
		if ( ! empty( $filters['product_id'] ) ) {
			$where[] = 'product_id = %d';
			$args[]  = (int) $filters['product_id'];
		}
		if ( ! empty( $filters['batch_id'] ) ) {
			$where[] = 'batch_id = %d';
			$args[]  = (int) $filters['batch_id'];
		}
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::JOB_STATUSES, true ) ) {
			$where[] = 'status = %s';
			$args[]  = (string) $filters['status'];
		}
		if ( ! empty( $filters['mode'] ) && in_array( $filters['mode'], Generation_Manager::MODES, true ) ) {
			$where[] = 'mode = %s';
			$args[]  = (string) $filters['mode'];
		}
		if ( ! empty( $filters['from'] ) ) {
			$where[] = 'created_at >= %s';
			$args[]  = get_gmt_from_date( $filters['from'] . ' 00:00:00' );
		}
		if ( ! empty( $filters['to'] ) ) {
			$where[] = 'created_at <= %s';
			$args[]  = get_gmt_from_date( $filters['to'] . ' 23:59:59' );
		}
		return array( implode( ' AND ', $where ), $args );
	}

	/**
	 * Aggregated job statistics.
	 *
	 * @param array<string,mixed> $filters Filters.
	 * @return array<string,float|int>
	 */
	public function job_stats( array $filters ): array {
		global $wpdb;
		[ $where, $args ] = $this->job_where( $filters );
		$row              = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS jobs,
					COUNT(DISTINCT CASE WHEN product_id > 0 AND status = 'completed' THEN product_id END) AS products,
					COALESCE( SUM( api_requests ), 0 ) AS requests,
					COALESCE( SUM( api_failures ), 0 ) AS requests_failed,
					SUM( CASE WHEN status = 'completed' THEN 1 ELSE 0 END ) AS succeeded,
					SUM( CASE WHEN status = 'failed' THEN 1 ELSE 0 END ) AS failed,
					SUM( CASE WHEN status = 'interrupted' THEN 1 ELSE 0 END ) AS interrupted,
					SUM( CASE WHEN status IN ('pending','processing') THEN 1 ELSE 0 END ) AS active,
					COALESCE( SUM( generated_images ), 0 ) AS generated_images,
					COALESCE( SUM( saved_images ), 0 ) AS saved_images,
					COALESCE( SUM( output_tokens ), 0 ) AS output_tokens,
					COALESCE( SUM( total_tokens ), 0 ) AS total_tokens,
					COALESCE( SUM( CASE WHEN usage_reported = 1 THEN 1 ELSE 0 END ), 0 ) AS usage_reports,
					COALESCE( SUM( estimated_cost ), 0 ) AS estimated_cost,
					COALESCE( SUM( CASE WHEN cost_per_image <= 0 THEN generated_images ELSE 0 END ), 0 ) AS unpriced_images,
					COALESCE( SUM( duration_ms ), 0 ) AS duration_ms
				FROM {$this->t['jobs']} WHERE {$where}",
				$args
			),
			ARRAY_A
		);
		$out              = array();
		foreach ( (array) $row as $key => $value ) {
			$out[ $key ] = 'estimated_cost' === $key ? (float) $value : (int) $value;
		}
		return $out;
	}

	/**
	 * Deletes job and result rows older than N days (media files are never deleted).
	 *
	 * @param int $days Days.
	 */
	public function purge_older_than( int $days ): int {
		global $wpdb;
		if ( $days <= 0 ) {
			return 0;
		}
		$threshold = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "DELETE r FROM {$this->t['results']} r INNER JOIN {$this->t['jobs']} j ON r.job_id = j.id WHERE j.created_at < %s AND j.status NOT IN ('pending','processing')", $threshold ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$this->t['jobs']} WHERE created_at < %s AND status NOT IN ('pending','processing')", $threshold ) );
	}

	/**
	 * Decodes JSON columns and casts numbers.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public function hydrate_job( array $row ): array {
		$row['params']            = $row['params'] ? (array) json_decode( (string) $row['params'], true ) : array();
		$row['pending_downloads'] = ! empty( $row['pending_downloads'] ) ? (array) json_decode( (string) $row['pending_downloads'], true ) : array();
		foreach ( array( 'id', 'batch_id', 'product_id', 'user_id', 'source_attachment_id', 'parent_job_id', 'requested_images', 'generated_images', 'saved_images', 'input_images', 'output_tokens', 'total_tokens', 'usage_reported', 'attempts', 'api_requests', 'api_failures', 'duration_ms' ) as $int ) {
			$row[ $int ] = (int) $row[ $int ];
		}
		$row['estimated_cost'] = (float) $row['estimated_cost'];
		$row['cost_per_image'] = (float) $row['cost_per_image'];
		return $row;
	}

	/* ------------------------------------------------------------- Batches */

	/**
	 * Inserts a batch.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	public function create_batch( array $data ): int {
		global $wpdb;
		$now = self::now();
		$wpdb->insert(
			$this->t['batches'],
			array(
				'user_id'            => get_current_user_id(),
				'mode'               => (string) $data['mode'],
				'prompt'             => (string) $data['prompt'],
				'params'             => wp_json_encode( $data['params'] ?? array() ),
				'status'             => 'queued',
				'total_items'        => (int) $data['total_items'],
				'images_per_product' => (int) $data['images_per_product'],
				'created_at'         => $now,
				'updated_at'         => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetches a batch.
	 *
	 * @param int $id Batch ID.
	 * @return array<string,mixed>|null
	 */
	public function get_batch( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->t['batches']} WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['params'] = $row['params'] ? (array) json_decode( (string) $row['params'], true ) : array();
		foreach ( array( 'id', 'user_id', 'total_items', 'images_per_product' ) as $int ) {
			$row[ $int ] = (int) $row[ $int ];
		}
		return $row;
	}

	/**
	 * Updates batch columns.
	 *
	 * @param int                 $id     Batch.
	 * @param array<string,mixed> $fields Columns.
	 */
	public function update_batch( int $id, array $fields ): void {
		global $wpdb;
		$fields['updated_at'] = self::now();
		$wpdb->update( $this->t['batches'], $fields, array( 'id' => $id ) );
	}

	/**
	 * Atomic status transition for a batch.
	 *
	 * @param int      $id   Batch.
	 * @param string[] $from Allowed current statuses.
	 * @param string   $to   New status.
	 */
	public function transition_batch( int $id, array $from, string $to ): bool {
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		$affected     = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->t['batches']} SET status = %s, updated_at = %s WHERE id = %d AND status IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				array_merge( array( $to, self::now(), $id ), $from )
			)
		);
		return (int) $affected > 0;
	}

	/**
	 * Lists batches, newest first.
	 *
	 * @param int $limit Limit.
	 * @return array<int,array<string,mixed>>
	 */
	public function list_batches( int $limit = 20 ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$this->t['batches']} ORDER BY id DESC LIMIT %d", $limit ) );
		return array_values( array_filter( array_map( fn( $id ) => $this->get_batch( (int) $id ), (array) $ids ) ) );
	}

	/**
	 * IDs of batches that should be running.
	 *
	 * @return int[]
	 */
	public function active_batch_ids(): array {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$this->t['batches']} WHERE status IN ('queued','processing','cancelling')" ) );
	}
}
