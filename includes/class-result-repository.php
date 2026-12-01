<?php
/**
 * Results persistence (one row per saved image / layer).
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table, internal name, values prepared.

/**
 * Repository for the results table.
 */
class Result_Repository {

	public const REVIEW_STATUSES = array( 'pending', 'approved', 'needs_review', 'discarded' );
	public const KINDS           = array( 'image', 'layer_base', 'layer' );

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
	 * Inserts a result.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	public function create( array $data ): int {
		global $wpdb;
		$now = Job_Repository::now();
		$wpdb->insert(
			$this->t['results'],
			array(
				'job_id'            => (int) $data['job_id'],
				'product_id'        => (int) $data['product_id'],
				'attachment_id'     => (int) $data['attachment_id'],
				'kind'              => in_array( $data['kind'] ?? 'image', self::KINDS, true ) ? $data['kind'] : 'image',
				'z_index'           => (int) ( $data['z_index'] ?? 0 ),
				'layer_name'        => mb_substr( (string) ( $data['layer_name'] ?? '' ), 0, 255 ),
				'layer_description' => (string) ( $data['layer_description'] ?? '' ),
				'bounding_box'      => isset( $data['bounding_box'] ) ? wp_json_encode( $data['bounding_box'] ) : null,
				'text_recognition'  => isset( $data['text_recognition'] ) ? wp_json_encode( $data['text_recognition'] ) : null,
				'width'             => (int) ( $data['width'] ?? 0 ),
				'height'            => (int) ( $data['height'] ?? 0 ),
				'output_format'     => (string) ( $data['output_format'] ?? '' ),
				'background'        => (string) ( $data['background'] ?? '' ),
				'has_alpha'         => ! empty( $data['has_alpha'] ) ? 1 : 0,
				'review_status'     => 'pending',
				'is_marketing'      => 0,
				'created_at'        => $now,
				'updated_at'        => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetches one result.
	 *
	 * @param int $id Result ID.
	 * @return array<string,mixed>|null
	 */
	public function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->t['results']} WHERE id = %d", $id ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Updates columns.
	 *
	 * @param int                 $id     Result ID.
	 * @param array<string,mixed> $fields Columns.
	 */
	public function update( int $id, array $fields ): void {
		global $wpdb;
		$fields['updated_at'] = Job_Repository::now();
		$wpdb->update( $this->t['results'], $fields, array( 'id' => $id ) );
	}

	/**
	 * Deletes a row.
	 *
	 * @param int $id Result ID.
	 */
	public function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( $this->t['results'], array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Deletes rows pointing to an attachment (when media is deleted elsewhere).
	 *
	 * @param int $attachment_id Attachment.
	 */
	public function delete_by_attachment( int $attachment_id ): void {
		global $wpdb;
		$wpdb->delete( $this->t['results'], array( 'attachment_id' => $attachment_id ), array( '%d' ) );
	}

	/**
	 * Results of a job, ordered by z_index.
	 *
	 * @param int $job_id Job.
	 * @return array<int,array<string,mixed>>
	 */
	public function for_job( int $job_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->t['results']} WHERE job_id = %d ORDER BY z_index ASC, id ASC", $job_id ), ARRAY_A );
		return array_map( array( $this, 'hydrate' ), (array) $rows );
	}

	/**
	 * Result row for an attachment.
	 *
	 * @param int $attachment_id Attachment.
	 * @return array<string,mixed>|null
	 */
	public function by_attachment( int $attachment_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->t['results']} WHERE attachment_id = %d ORDER BY id DESC LIMIT 1", $attachment_id ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Paginated results with filters, joined with job info.
	 *
	 * @param array<string,mixed> $filters  product_id, review_status, mode, kind, from, to, marketing, job_id.
	 * @param int                 $page     Page.
	 * @param int                 $per_page Per page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public function query( array $filters, int $page = 1, int $per_page = 24 ): array {
		global $wpdb;
		[ $where, $args ] = $this->where( $filters );
		$offset           = max( 0, ( $page - 1 ) * $per_page );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->t['results']} r INNER JOIN {$this->t['jobs']} j ON r.job_id = j.id WHERE {$where}", $args ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*, j.mode, j.model, j.prompt, j.status AS job_status, j.source_attachment_id, j.parent_job_id, j.batch_id
				FROM {$this->t['results']} r INNER JOIN {$this->t['jobs']} j ON r.job_id = j.id
				WHERE {$where} ORDER BY r.id DESC LIMIT %d OFFSET %d",
				array_merge( $args, array( $per_page, $offset ) )
			),
			ARRAY_A
		);
		return array(
			'items' => array_map( array( $this, 'hydrate' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Counts by review status and kind for statistics.
	 *
	 * @param array<string,mixed> $filters Filters.
	 * @return array<string,int>
	 */
	public function stats( array $filters ): array {
		global $wpdb;
		[ $where, $args ] = $this->where( $filters );
		$row              = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS saved,
					SUM( CASE WHEN r.kind = 'layer' THEN 1 ELSE 0 END ) AS layers,
					SUM( CASE WHEN r.kind <> 'layer' AND r.review_status = 'approved' THEN 1 ELSE 0 END ) AS approved,
					SUM( CASE WHEN r.kind <> 'layer' AND r.review_status IN ('pending','needs_review') THEN 1 ELSE 0 END ) AS pending_review,
					SUM( CASE WHEN r.kind <> 'layer' AND r.review_status = 'needs_review' THEN 1 ELSE 0 END ) AS needs_review,
					SUM( CASE WHEN r.kind <> 'layer' AND r.review_status = 'discarded' THEN 1 ELSE 0 END ) AS discarded,
					SUM( CASE WHEN r.is_marketing = 1 THEN 1 ELSE 0 END ) AS marketing,
					SUM( CASE WHEN r.has_alpha = 1 THEN 1 ELSE 0 END ) AS transparent
				FROM {$this->t['results']} r INNER JOIN {$this->t['jobs']} j ON r.job_id = j.id WHERE {$where}",
				$args
			),
			ARRAY_A
		);
		return array_map( 'intval', (array) $row );
	}

	/**
	 * WHERE builder (aliases: r = results, j = jobs).
	 *
	 * @param array<string,mixed> $filters Filters.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private function where( array $filters ): array {
		$where = array( '1 = %d' );
		$args  = array( 1 );
		if ( ! empty( $filters['product_id'] ) ) {
			$where[] = 'r.product_id = %d';
			$args[]  = (int) $filters['product_id'];
		}
		if ( ! empty( $filters['job_id'] ) ) {
			$where[] = 'r.job_id = %d';
			$args[]  = (int) $filters['job_id'];
		}
		if ( ! empty( $filters['review_status'] ) && in_array( $filters['review_status'], self::REVIEW_STATUSES, true ) ) {
			$where[] = 'r.review_status = %s';
			$args[]  = (string) $filters['review_status'];
		}
		if ( ! empty( $filters['kind'] ) && in_array( $filters['kind'], self::KINDS, true ) ) {
			$where[] = 'r.kind = %s';
			$args[]  = (string) $filters['kind'];
		}
		if ( ! empty( $filters['exclude_layers'] ) ) {
			$where[] = "r.kind <> 'layer'";
		}
		if ( ! empty( $filters['marketing'] ) ) {
			$where[] = 'r.is_marketing = 1';
		}
		if ( ! empty( $filters['mode'] ) && in_array( $filters['mode'], Generation_Manager::MODES, true ) ) {
			$where[] = 'j.mode = %s';
			$args[]  = (string) $filters['mode'];
		}
		if ( ! empty( $filters['from'] ) ) {
			$where[] = 'r.created_at >= %s';
			$args[]  = get_gmt_from_date( $filters['from'] . ' 00:00:00' );
		}
		if ( ! empty( $filters['to'] ) ) {
			$where[] = 'r.created_at <= %s';
			$args[]  = get_gmt_from_date( $filters['to'] . ' 23:59:59' );
		}
		return array( implode( ' AND ', $where ), $args );
	}

	/**
	 * Decodes JSON columns and casts numbers.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public function hydrate( array $row ): array {
		$row['bounding_box']     = ! empty( $row['bounding_box'] ) ? json_decode( (string) $row['bounding_box'], true ) : null;
		$row['text_recognition'] = ! empty( $row['text_recognition'] ) ? json_decode( (string) $row['text_recognition'], true ) : null;
		foreach ( array( 'id', 'job_id', 'product_id', 'attachment_id', 'z_index', 'width', 'height', 'has_alpha', 'is_marketing', 'source_attachment_id', 'parent_job_id', 'batch_id' ) as $int ) {
			if ( isset( $row[ $int ] ) ) {
				$row[ $int ] = (int) $row[ $int ];
			}
		}
		return $row;
	}
}
