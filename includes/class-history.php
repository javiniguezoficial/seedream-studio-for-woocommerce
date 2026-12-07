<?php
/**
 * Statistics and CSV export.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Aggregates local history. Clearly separates usage reported by BytePlus, local estimates
 * (user-configured price) and billed cost (not available through the API).
 */
class History {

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
	 * Settings service.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Job_Repository    $jobs     Jobs.
	 * @param Result_Repository $results  Results.
	 * @param Settings          $settings Settings.
	 */
	public function __construct( Job_Repository $jobs, Result_Repository $results, Settings $settings ) {
		$this->jobs     = $jobs;
		$this->results  = $results;
		$this->settings = $settings;
	}

	/**
	 * Sanitizes filter input.
	 *
	 * @param array<string,mixed> $raw Raw.
	 * @return array<string,mixed>
	 */
	public static function filters( array $raw ): array {
		$date = static fn( $v ) => is_string( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
		return array(
			'product_id'    => absint( $raw['product_id'] ?? 0 ),
			'status'        => sanitize_key( (string) ( $raw['status'] ?? '' ) ),
			'review_status' => sanitize_key( (string) ( $raw['review_status'] ?? '' ) ),
			'mode'          => sanitize_key( (string) ( $raw['mode'] ?? '' ) ),
			'from'          => $date( $raw['from'] ?? '' ),
			'to'            => $date( $raw['to'] ?? '' ),
			'marketing'     => ! empty( $raw['marketing'] ),
		);
	}

	/**
	 * Statistics.
	 *
	 * @param array<string,mixed> $filters Filters.
	 * @return array<string,mixed>
	 */
	public function stats( array $filters ): array {
		$job_filters    = array_intersect_key( $filters, array_flip( array( 'product_id', 'status', 'mode', 'from', 'to' ) ) );
		$result_filters = array_intersect_key( $filters, array_flip( array( 'product_id', 'mode', 'from', 'to' ) ) );

		$j = $this->jobs->job_stats( $job_filters );
		$r = $this->results->stats( $result_filters );

		$price       = $this->settings->cost_per_image();
		$estimated   = (float) $j['estimated_cost'] + ( null !== $price ? (int) $j['unpriced_images'] * $price : 0.0 );
		$approved    = (int) $r['approved'];
		$cost_per_ok = ( null !== $price && $approved > 0 ) ? round( $estimated / $approved, 4 ) : null;

		return array(
			'products_processed' => (int) $j['products'],
			'api_requests'       => (int) $j['requests'],
			'requests_succeeded' => (int) $j['succeeded'],
			'requests_failed'    => (int) $j['requests_failed'],
			'jobs_interrupted'   => (int) $j['interrupted'],
			'jobs_active'        => (int) $j['active'],
			'images_generated'   => (int) $j['generated_images'],
			'images_saved'       => (int) $r['saved'] - (int) $r['layers'],
			'files_saved'        => (int) $r['saved'],
			'layers_generated'   => (int) $r['layers'],
			'transparent_images' => (int) $r['transparent'],
			'processing_seconds' => round( (int) $j['duration_ms'] / 1000, 1 ),
			'reported_usage'     => array(
				'responses_with_usage' => (int) $j['usage_reports'],
				'generated_images'     => (int) $j['generated_images'],
				'output_tokens'        => (int) $j['output_tokens'],
				'total_tokens'         => (int) $j['total_tokens'],
			),
			'estimate'           => array(
				'configured'         => null !== $price,
				'price_per_image'    => $price,
				'currency'           => (string) $this->settings->get( 'currency' ),
				'total'              => round( $estimated, 4 ),
				'per_approved_image' => $cost_per_ok,
			),
			'billed'             => null, // Not available through the ModelArk API: check the BytePlus Billing Center.
			'review'             => array(
				'approved'     => $approved,
				'pending'      => (int) $r['pending_review'],
				'needs_review' => (int) $r['needs_review'],
				'discarded'    => (int) $r['discarded'],
				'marketing'    => (int) $r['marketing'],
			),
		);
	}

	/**
	 * Neutralizes spreadsheet formula injection (CSV injection).
	 *
	 * @param mixed $value Cell value.
	 */
	public static function csv_cell( $value ): string {
		$value = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r", '|', '%' ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Streams the CSV to the output buffer.
	 *
	 * @param array<string,mixed> $filters Filters.
	 */
	public function stream_csv( array $filters ): void {
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $out ) {
			return;
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for spreadsheet apps.

		$labels   = Generation_Manager::mode_labels();
		$currency = (string) $this->settings->get( 'currency' );
		$header   = array(
			'job_id',
			'created_at',
			'product_id',
			'product_name',
			'sku',
			'mode',
			'model',
			'status',
			'prompt',
			'api_requests',
			'reported_generated_images',
			'saved_images',
			'reported_output_tokens',
			'estimated_cost',
			'currency',
			'processing_seconds',
			'result_attachment_ids',
			'review_statuses',
			'error',
		);
		fputcsv( $out, $header, ',', '"', '' );

		$job_filters = array_intersect_key( $filters, array_flip( array( 'product_id', 'status', 'mode', 'from', 'to' ) ) );
		$page        = 1;
		do {
			$chunk = $this->jobs->query_jobs( $job_filters, $page, 200 );
			foreach ( $chunk['items'] as $job ) {
				$product = wc_get_product( (int) $job['product_id'] );
				$rows    = $this->results->for_job( (int) $job['id'] );
				$cost    = $this->settings->estimated_job_cost( $job );
				fputcsv(
					$out,
					array_map(
						array( __CLASS__, 'csv_cell' ),
						array(
							$job['id'],
							get_date_from_gmt( (string) $job['created_at'], 'Y-m-d H:i:s' ),
							$job['product_id'],
							$product ? wp_strip_all_tags( $product->get_name() ) : '',
							$product ? $product->get_sku() : '',
							$labels[ $job['mode'] ] ?? $job['mode'],
							$job['model'],
							$job['status'],
							$job['prompt'],
							$job['api_requests'],
							$job['usage_reported'] ? $job['generated_images'] : '',
							$job['saved_images'],
							$job['usage_reported'] ? $job['output_tokens'] : '',
							null !== $cost ? number_format( $cost, 4, '.', '' ) : '',
							null !== $cost ? $currency : '',
							round( (int) $job['duration_ms'] / 1000, 1 ),
							implode( ' ', array_map( static fn( $r ) => (string) $r['attachment_id'], $rows ) ),
							implode( ' ', array_map( static fn( $r ) => (string) $r['review_status'], $rows ) ),
							(string) $job['error_message'],
						)
					),
					',',
					'"',
					''
				);
			}
			++$page;
			$fetched = count( $chunk['items'] );
		} while ( 200 === $fetched );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}
}
