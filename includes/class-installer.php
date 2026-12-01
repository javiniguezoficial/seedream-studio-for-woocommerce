<?php
/**
 * Activation, schema creation, versioned migrations and deactivation.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
final class Installer {

	public const DB_VERSION_OPTION = 'seedream_studio_db_version';

	/**
	 * Action Scheduler hooks owned by the plugin.
	 */
	public const AS_HOOKS = array(
		'seedream_studio_run_batch',
		'seedream_studio_maintenance',
	);

	/**
	 * Returns the table names.
	 *
	 * @return array{jobs:string,results:string,batches:string}
	 */
	public static function tables(): array {
		global $wpdb;
		return array(
			'jobs'    => $wpdb->prefix . 'seedream_jobs',
			'results' => $wpdb->prefix . 'seedream_results',
			'batches' => $wpdb->prefix . 'seedream_batches',
		);
	}

	/**
	 * Activation callback.
	 */
	public static function activate(): void {
		self::create_tables();
		update_option( self::DB_VERSION_OPTION, SEEDREAM_STUDIO_DB_VERSION, false );

		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', true );
		}
		// Batches paused by a previous deactivation stay paused until the user resumes them.
	}

	/**
	 * Deactivation callback: stop background work but keep all data.
	 */
	public static function deactivate(): void {
		global $wpdb;

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			// Hook-only form: cancels every action of these plugin-specific hooks, whatever their args.
			foreach ( self::AS_HOOKS as $hook ) {
				as_unschedule_all_actions( $hook );
			}
		}

		$tables = self::tables();
		if ( self::table_exists( $tables['batches'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
					"UPDATE {$tables['batches']} SET status = %s, updated_at = %s WHERE status IN ('queued','processing')",
					'paused',
					current_time( 'mysql', true )
				)
			);
		}
	}

	/**
	 * Runs migrations when the stored schema version is older than the code.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( self::DB_VERSION_OPTION, '0' );
		if ( version_compare( $installed, SEEDREAM_STUDIO_DB_VERSION, '>=' ) ) {
			return;
		}
		self::create_tables();
		self::run_migrations( $installed );
		update_option( self::DB_VERSION_OPTION, SEEDREAM_STUDIO_DB_VERSION, false );
	}

	/**
	 * Versioned data migrations (schema changes are handled by dbDelta).
	 *
	 * @param string $from Installed version.
	 */
	private static function run_migrations( string $from ): void {
		// Version 1 is the initial schema. Future migrations go here, e.g.:
		// if ( version_compare( $from, '2', '<' ) ) { self::migrate_to_2(); }.
		unset( $from );
	}

	/**
	 * Creates or updates tables with dbDelta.
	 */
	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = self::tables();

		$sql = "CREATE TABLE {$t['jobs']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  mode varchar(32) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'pending',
  model varchar(128) NOT NULL DEFAULT '',
  prompt longtext NULL,
  params longtext NULL,
  source_attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
  parent_job_id bigint(20) unsigned NOT NULL DEFAULT 0,
  requested_images smallint(5) unsigned NOT NULL DEFAULT 1,
  generated_images int(10) unsigned NOT NULL DEFAULT 0,
  saved_images int(10) unsigned NOT NULL DEFAULT 0,
  input_images int(10) unsigned NOT NULL DEFAULT 0,
  output_tokens bigint(20) unsigned NOT NULL DEFAULT 0,
  total_tokens bigint(20) unsigned NOT NULL DEFAULT 0,
  usage_reported tinyint(1) NOT NULL DEFAULT 0,
  cost_per_image decimal(12,4) NOT NULL DEFAULT 0,
  estimated_cost decimal(12,4) NOT NULL DEFAULT 0,
  error_code varchar(128) NOT NULL DEFAULT '',
  error_message text NULL,
  attempts smallint(5) unsigned NOT NULL DEFAULT 0,
  api_requests smallint(5) unsigned NOT NULL DEFAULT 0,
  api_failures smallint(5) unsigned NOT NULL DEFAULT 0,
  not_before datetime NULL DEFAULT NULL,
  pending_downloads longtext NULL,
  duration_ms int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  started_at datetime NULL DEFAULT NULL,
  finished_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY status (status),
  KEY product_id (product_id),
  KEY batch_id (batch_id),
  KEY created_at (created_at)
) $charset;
CREATE TABLE {$t['results']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  job_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(20) NOT NULL DEFAULT 'image',
  z_index int(10) NOT NULL DEFAULT 0,
  layer_name varchar(255) NOT NULL DEFAULT '',
  layer_description text NULL,
  bounding_box text NULL,
  text_recognition longtext NULL,
  width int(10) unsigned NOT NULL DEFAULT 0,
  height int(10) unsigned NOT NULL DEFAULT 0,
  output_format varchar(10) NOT NULL DEFAULT '',
  background varchar(20) NOT NULL DEFAULT '',
  has_alpha tinyint(1) NOT NULL DEFAULT 0,
  review_status varchar(20) NOT NULL DEFAULT 'pending',
  is_marketing tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY job_id (job_id),
  KEY product_id (product_id),
  KEY attachment_id (attachment_id),
  KEY review_status (review_status)
) $charset;
CREATE TABLE {$t['batches']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  mode varchar(32) NOT NULL DEFAULT '',
  prompt longtext NULL,
  params longtext NULL,
  status varchar(20) NOT NULL DEFAULT 'queued',
  total_items int(10) unsigned NOT NULL DEFAULT 0,
  images_per_product smallint(5) unsigned NOT NULL DEFAULT 1,
  last_error text NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  started_at datetime NULL DEFAULT NULL,
  finished_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY status (status)
) $charset;";

		dbDelta( $sql );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 */
	public static function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Drops tables and options. Only called from uninstall.php or the explicit cleanup tool.
	 * Never deletes media attachments, products or original images.
	 */
	public static function delete_plugin_data(): void {
		global $wpdb;

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			// Hook-only form: cancels every action of these plugin-specific hooks, whatever their args.
			foreach ( self::AS_HOOKS as $hook ) {
				as_unschedule_all_actions( $hook );
			}
		}

		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}

		foreach ( array( Settings::OPTION, Credentials::OPTION, Settings::LAST_CHECK_OPTION, self::DB_VERSION_OPTION, Batch_Processor::HEARTBEAT_OPTION ) as $option ) {
			delete_option( $option );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'seedream_studio_lock_' ) . '%' ) );
	}
}
