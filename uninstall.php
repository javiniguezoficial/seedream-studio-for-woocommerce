<?php
/**
 * Uninstall handler.
 *
 * Deletes plugin data ONLY when the administrator enabled "Delete settings, API key and history
 * when the plugin is uninstalled". Products, original photos and generated images in the media
 * library are never deleted.
 *
 * @package SeedreamStudio
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$sdst_settings = get_option( 'seedream_studio_settings', array() );

if ( ! is_array( $sdst_settings ) || empty( $sdst_settings['delete_data_on_uninstall'] ) ) {
	// Keep data, but stop background work.
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'seedream_studio_run_batch' );
		as_unschedule_all_actions( 'seedream_studio_maintenance' );
	}
	return;
}

if ( ! defined( 'SEEDREAM_STUDIO_DIR' ) ) {
	define( 'SEEDREAM_STUDIO_DIR', __DIR__ . '/' );
}
require_once __DIR__ . '/includes/class-installer.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-credentials.php';
require_once __DIR__ . '/includes/class-batch-processor.php';

\SeedreamStudio\Installer::delete_plugin_data();
