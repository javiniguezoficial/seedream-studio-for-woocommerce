<?php
/**
 * Layer decomposition results: manifest, reconstruction data and ZIP export.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Works with the layers saved by Generation_Manager. Exports PNG files + a JSON manifest; no
 * PSD or Photoshop compatibility is claimed.
 */
class Layer_Manager {

	/**
	 * Results service.
	 *
	 * @var Result_Repository
	 */
	private Result_Repository $results;
	/**
	 * Jobs service.
	 *
	 * @var Job_Repository
	 */
	private Job_Repository $jobs;

	/**
	 * Constructor.
	 *
	 * @param Result_Repository $results Results.
	 * @param Job_Repository    $jobs    Jobs.
	 */
	public function __construct( Result_Repository $results, Job_Repository $jobs ) {
		$this->results = $results;
		$this->jobs    = $jobs;
	}

	/**
	 * Layer data for the UI (base first, then layers by ascending z_index).
	 *
	 * @param int $job_id Job.
	 * @return array<string,mixed>
	 */
	public function for_ui( int $job_id ): array {
		$base   = null;
		$layers = array();
		foreach ( $this->results->for_job( $job_id ) as $row ) {
			$payload = Media_Manager::image_payload( (int) $row['attachment_id'], 'generated' );
			if ( ! $payload ) {
				continue;
			}
			// Coordinates refer to the original output size, so expose the unscaled original URL.
			$original = wp_get_original_image_url( (int) $row['attachment_id'] );
			$entry    = array(
				'result_id'        => (int) $row['id'],
				'attachment_id'    => (int) $row['attachment_id'],
				'z_index'          => (int) $row['z_index'],
				'name'             => (string) $row['layer_name'],
				'description'      => (string) $row['layer_description'],
				'bounding_box'     => $row['bounding_box'],
				'text_recognition' => $row['text_recognition'],
				'width'            => (int) $row['width'],
				'height'           => (int) $row['height'],
				'url'              => $original ? $original : $payload['full'],
				'thumb'            => $payload['thumb'],
			);
			if ( 'layer_base' === $row['kind'] ) {
				$base = $entry;
			} else {
				$layers[] = $entry;
			}
		}
		usort( $layers, static fn( $a, $b ) => $a['z_index'] <=> $b['z_index'] );
		return array(
			'base'   => $base,
			'layers' => $layers,
		);
	}

	/**
	 * Manifest describing every file in the export.
	 *
	 * @param int $job_id Job.
	 * @return array<string,mixed>
	 */
	public function manifest( int $job_id ): array {
		$job  = $this->jobs->get_job( $job_id );
		$data = $this->for_ui( $job_id );

		$layers = array();
		foreach ( $data['layers'] as $layer ) {
			$layers[] = array(
				'file'             => self::layer_filename( $layer ),
				'z_index'          => $layer['z_index'],
				'name'             => $layer['name'],
				'description'      => $layer['description'],
				'width'            => $layer['width'],
				'height'           => $layer['height'],
				'bounding_box'     => $layer['bounding_box'],
				'text_recognition' => $layer['text_recognition'],
			);
		}

		return array(
			'generator'        => 'Seedream Studio for WooCommerce ' . SEEDREAM_STUDIO_VERSION,
			'format_version'   => 1,
			'job_id'           => $job_id,
			'product_id'       => (int) ( $job['product_id'] ?? 0 ),
			'model'            => (string) ( $job['model'] ?? '' ),
			'prompt'           => (string) ( $job['prompt'] ?? '' ),
			'created_at_utc'   => (string) ( $job['created_at'] ?? '' ),
			'coordinate_space' => 'bounding_box.absolute = [left, top, right, bottom] in base image pixels; bounding_box.normalized = same on a 0-1000 grid. Stack layers by ascending z_index over the base image.',
			'base'             => $data['base'] ? array(
				'file'   => self::base_filename( $data['base'] ),
				'width'  => $data['base']['width'],
				'height' => $data['base']['height'],
			) : null,
			'layers'           => $layers,
		);
	}

	/**
	 * Builds a ZIP in a temp file and returns its path.
	 *
	 * @param int $job_id Job.
	 * @return string|\WP_Error
	 */
	public function build_zip( int $job_id ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return new \WP_Error( 'sdst_no_zip', __( 'The PHP Zip extension is not available on this server, so the ZIP cannot be created. Download the layers individually from the media library.', 'seedream-studio-for-woocommerce' ) );
		}
		$data = $this->for_ui( $job_id );
		if ( ! $data['base'] && ! $data['layers'] ) {
			return new \WP_Error( 'sdst_no_layers', __( 'This job has no saved layers.', 'seedream-studio-for-woocommerce' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_tempnam() is not loaded in REST/cron requests.
		$tmp = wp_tempnam( 'sdst-layers' );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			return new \WP_Error( 'sdst_zip_open', __( 'The ZIP file could not be created.', 'seedream-studio-for-woocommerce' ) );
		}

		$entries = array();
		if ( $data['base'] ) {
			$entries[ self::base_filename( $data['base'] ) ] = (int) $data['base']['attachment_id'];
		}
		foreach ( $data['layers'] as $layer ) {
			$entries[ self::layer_filename( $layer ) ] = (int) $layer['attachment_id'];
		}
		foreach ( $entries as $name => $attachment_id ) {
			$path = wp_get_original_image_path( $attachment_id );
			if ( ! $path ) {
				$path = get_attached_file( $attachment_id );
			}
			if ( $path && is_readable( $path ) ) {
				$zip->addFile( $path, $name );
			}
		}
		$zip->addFromString( 'manifest.json', (string) wp_json_encode( $this->manifest( $job_id ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$zip->close();

		return $tmp;
	}

	/**
	 * Base image filename inside the ZIP.
	 *
	 * @param array<string,mixed> $base Base entry.
	 */
	private static function base_filename( array $base ): string {
		$ext = strtolower( pathinfo( (string) wp_parse_url( (string) $base['url'], PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		return 'base.' . ( in_array( $ext, array( 'png', 'jpg', 'jpeg', 'webp' ), true ) ? $ext : 'png' );
	}

	/**
	 * Layer filename inside the ZIP.
	 *
	 * @param array<string,mixed> $layer Layer entry.
	 */
	private static function layer_filename( array $layer ): string {
		$slug = sanitize_title( (string) $layer['name'] );
		$slug = '' !== $slug ? substr( $slug, 0, 40 ) : 'layer';
		return sprintf( 'layers/%02d-%s.png', (int) $layer['z_index'], $slug );
	}
}
