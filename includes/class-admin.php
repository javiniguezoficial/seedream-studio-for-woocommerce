<?php
/**
 * Admin menu, assets, views and file-download handlers.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Admin integration. Assets are only loaded on the plugin's own pages.
 */
class Admin {

	public const SLUG_STUDIO   = 'seedream-studio';
	public const SLUG_BATCH    = 'seedream-studio-batch';
	public const SLUG_HISTORY  = 'seedream-studio-history';
	public const SLUG_SETTINGS = 'seedream-studio-settings';

	public const CONSOLE_URL = 'https://console.byteplus.com/';
	public const DOCS_URL    = 'https://docs.byteplus.com/en/docs/ModelArk/seedream-5-5';
	public const API_DOCS    = 'https://docs.byteplus.com/en/docs/ModelArk/image-generation-api';

	/**
	 * Plugin service.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Hook suffixes of our pages.
	 *
	 * @var array<string,string>
	 */
	private array $hooks = array();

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
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_filter( 'plugin_action_links_' . SEEDREAM_STUDIO_BASENAME, array( $this, 'action_links' ) );
		add_action( 'admin_post_seedream_studio_layers_zip', array( $this, 'download_layers_zip' ) );
		add_action( 'admin_post_seedream_studio_export_csv', array( $this, 'export_csv' ) );
		add_action( 'admin_post_seedream_studio_cleanup', array( $this, 'cleanup' ) );
	}

	/**
	 * Menu icon (inline SVG, recolored by WordPress).
	 */
	private function icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1.5l1.9 4.6 4.6 1.9-4.6 1.9L10 14.5l-1.9-4.6L3.5 8l4.6-1.9L10 1.5zm5.5 10.5l.9 2.1 2.1.9-2.1.9-.9 2.1-.9-2.1-2.1-.9 2.1-.9.9-2.1zM4.5 13l.7 1.6 1.6.7-1.6.7-.7 1.6-.7-1.6-1.6-.7 1.6-.7.7-1.6z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Registers the top-level menu and sub-pages.
	 */
	public function menu(): void {
		$studio_cap = Capabilities::studio_cap();

		$this->hooks['studio']   = (string) add_menu_page(
			__( 'Seedream Studio', 'seedream-studio-for-woocommerce' ),
			__( 'Seedream Studio', 'seedream-studio-for-woocommerce' ),
			$studio_cap,
			self::SLUG_STUDIO,
			array( $this, 'render_studio' ),
			$this->icon(),
			56
		);
		$this->hooks['studio']   = (string) add_submenu_page( self::SLUG_STUDIO, __( 'Creative Studio', 'seedream-studio-for-woocommerce' ), __( 'Creative Studio', 'seedream-studio-for-woocommerce' ), $studio_cap, self::SLUG_STUDIO, array( $this, 'render_studio' ) );
		$this->hooks['batch']    = (string) add_submenu_page( self::SLUG_STUDIO, __( 'Batch Processing', 'seedream-studio-for-woocommerce' ), __( 'Batch Processing', 'seedream-studio-for-woocommerce' ), Capabilities::batch_cap(), self::SLUG_BATCH, array( $this, 'render_batch' ) );
		$this->hooks['history']  = (string) add_submenu_page( self::SLUG_STUDIO, __( 'History', 'seedream-studio-for-woocommerce' ), __( 'History', 'seedream-studio-for-woocommerce' ), $studio_cap, self::SLUG_HISTORY, array( $this, 'render_history' ) );
		$this->hooks['settings'] = (string) add_submenu_page( self::SLUG_STUDIO, __( 'Settings', 'seedream-studio-for-woocommerce' ), __( 'Settings', 'seedream-studio-for-woocommerce' ), Capabilities::settings_cap(), self::SLUG_SETTINGS, array( $this, 'render_settings' ) );
	}

	/**
	 * Which of our pages is being displayed.
	 *
	 * @param string $hook Hook suffix.
	 */
	private function page_for( string $hook ): ?string {
		$found = array_search( $hook, $this->hooks, true );
		return false === $found ? null : (string) $found;
	}

	/**
	 * Adds a body class on our pages.
	 *
	 * @param string $classes Classes.
	 */
	public function body_class( $classes ): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && $this->page_for( (string) $screen->id ) ) {
			$classes .= ' sdst-admin-page';
		}
		return (string) $classes;
	}

	/**
	 * Enqueues CSS/JS on our pages only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ): void {
		$page = $this->page_for( (string) $hook );
		if ( ! $page ) {
			return;
		}

		$ver = SEEDREAM_STUDIO_VERSION;
		$url = SEEDREAM_STUDIO_URL . 'admin/assets/';

		wp_enqueue_style( 'sdst-admin', $url . 'css/admin.css', array(), $ver );
		wp_register_script( 'sdst-common', $url . 'js/common.js', array( 'wp-api-fetch', 'wp-i18n' ), $ver, true );
		wp_set_script_translations( 'sdst-common', 'seedream-studio-for-woocommerce', SEEDREAM_STUDIO_DIR . 'languages' );
		wp_add_inline_script( 'sdst-common', 'window.sdstData = ' . wp_json_encode( $this->script_data( $page ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );

		$handle = 'sdst-' . $page;
		wp_enqueue_script( $handle, $url . 'js/' . $page . '.js', array( 'sdst-common' ), $ver, true );
		wp_set_script_translations( $handle, 'seedream-studio-for-woocommerce', SEEDREAM_STUDIO_DIR . 'languages' );
	}

	/**
	 * Data passed to JavaScript. Never contains the API key.
	 *
	 * @param string $page Page.
	 * @return array<string,mixed>
	 */
	private function script_data( string $page ): array {
		$settings = $this->plugin->settings;
		$profile  = Model_Catalog::profile( $settings->model_profile() );
		return array(
			'page'       => $page,
			'namespace'  => Rest_Controller::NS,
			'configured' => $this->plugin->credentials->has_key(),
			'model'      => $settings->effective_model(),
			'modelLabel' => Model_Catalog::is_known_model( $settings->effective_model() ) ? $profile['label'] : $settings->effective_model(),
			'profile'    => $profile,
			'defaults'   => array(
				'size'              => $settings->get( 'default_size' ),
				'outputFormat'      => $settings->get( 'default_output_format' ),
				'count'             => (int) $settings->get( 'images_per_generation' ),
				'layerMax'          => (int) $settings->get( 'layer_max_images' ),
				'layerHardLimit'    => (int) $settings->get( 'layer_hard_limit' ),
				'layerWarnAt'       => 10,
				'batchMax'          => (int) $settings->get( 'batch_max_products' ),
				'batchMaxImages'    => (int) $settings->get( 'batch_max_images_per_product' ),
				'dailyLimit'        => (int) $settings->get( 'daily_image_limit' ),
				'watermark'         => (bool) $settings->get( 'watermark' ),
				'allowAutoFeatured' => (bool) $settings->get( 'allow_auto_featured' ),
			),
			'cost'       => array(
				'perImage' => $settings->cost_per_image(),
				'currency' => (string) $settings->get( 'currency' ),
			),
			'modes'      => Generation_Manager::mode_labels(),
			'batchModes' => Batch_Processor::BATCH_MODES,
			'sizeTable'  => Model_Catalog::size_table(),
			'prompts'    => $this->plugin->prompts->for_ui(),
			'caps'       => array(
				'settings' => Capabilities::can_manage_settings(),
				'batch'    => Capabilities::can_batch(),
				'export'   => Capabilities::can_export(),
			),
			'urls'       => array(
				'studio'    => admin_url( 'admin.php?page=' . self::SLUG_STUDIO ),
				'batch'     => admin_url( 'admin.php?page=' . self::SLUG_BATCH ),
				'history'   => admin_url( 'admin.php?page=' . self::SLUG_HISTORY ),
				'settings'  => admin_url( 'admin.php?page=' . self::SLUG_SETTINGS ),
				'console'   => self::CONSOLE_URL,
				'docs'      => self::DOCS_URL,
				'exportCsv' => wp_nonce_url( admin_url( 'admin-post.php?action=seedream_studio_export_csv' ), 'sdst_export_csv' ),
			),
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array<int|string,string> $links Links.
	 * @return array<int|string,string>
	 */
	public function action_links( $links ): array {
		$links = (array) $links;
		if ( Capabilities::can_manage_settings() ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG_SETTINGS ) ) . '">' . esc_html__( 'Settings', 'seedream-studio-for-woocommerce' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Includes a view file.
	 *
	 * @param string              $view View name.
	 * @param array<string,mixed> $vars Variables.
	 */
	private function view( string $view, array $vars = array() ): void {
		$plugin = $this->plugin; // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- used in views.
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		include SEEDREAM_STUDIO_DIR . 'admin/views/' . $view . '.php';
	}

	/**
	 * Creative Studio page.
	 */
	public function render_studio(): void {
		if ( ! Capabilities::can_use_studio() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'seedream-studio-for-woocommerce' ) );
		}
		$this->view( 'studio' );
	}

	/**
	 * Batch page.
	 */
	public function render_batch(): void {
		if ( ! Capabilities::can_batch() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'seedream-studio-for-woocommerce' ) );
		}
		$this->view( 'batch' );
	}

	/**
	 * History page.
	 */
	public function render_history(): void {
		if ( ! Capabilities::can_use_studio() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'seedream-studio-for-woocommerce' ) );
		}
		$this->view( 'history' );
	}

	/**
	 * Settings page.
	 */
	public function render_settings(): void {
		if ( ! Capabilities::can_manage_settings() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'seedream-studio-for-woocommerce' ) );
		}
		$this->view(
			'settings',
			array(
				'settings'    => $this->plugin->settings,
				'credentials' => $this->plugin->credentials,
				'diagnostics' => $this->plugin->batches->diagnostics(),
			)
		);
	}

	/**
	 * Shared page header.
	 *
	 * @param string $title    Title.
	 * @param string $subtitle Subtitle.
	 */
	public static function header( string $title, string $subtitle ): void {
		$plugin     = Plugin::instance();
		$configured = $plugin->credentials->has_key();
		$model      = $plugin->settings->effective_model();
		$label      = Model_Catalog::is_known_model( $model ) ? Model_Catalog::profile( $model )['label'] : $model;
		$current    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs       = array(
			self::SLUG_STUDIO   => array( __( 'Creative Studio', 'seedream-studio-for-woocommerce' ), Capabilities::can_use_studio() ),
			self::SLUG_BATCH    => array( __( 'Batch Processing', 'seedream-studio-for-woocommerce' ), Capabilities::can_batch() ),
			self::SLUG_HISTORY  => array( __( 'History', 'seedream-studio-for-woocommerce' ), Capabilities::can_use_studio() ),
			self::SLUG_SETTINGS => array( __( 'Settings', 'seedream-studio-for-woocommerce' ), Capabilities::can_manage_settings() ),
		);
		?>
		<header class="sdst-topbar">
			<div class="sdst-brand">
				<span class="sdst-logo" aria-hidden="true">
					<svg viewBox="0 0 20 20" width="22" height="22"><path fill="currentColor" d="M10 1.5l1.9 4.6 4.6 1.9-4.6 1.9L10 14.5l-1.9-4.6L3.5 8l4.6-1.9L10 1.5zm5.5 10.5l.9 2.1 2.1.9-2.1.9-.9 2.1-.9-2.1-2.1-.9 2.1-.9.9-2.1zM4.5 13l.7 1.6 1.6.7-1.6.7-.7 1.6-.7-1.6-1.6-.7 1.6-.7.7-1.6z"/></svg>
				</span>
				<div>
					<h1 class="sdst-title"><?php echo esc_html( $title ); ?></h1>
					<p class="sdst-subtitle"><?php echo esc_html( $subtitle ); ?></p>
				</div>
			</div>
			<nav class="sdst-nav" aria-label="<?php esc_attr_e( 'Seedream Studio sections', 'seedream-studio-for-woocommerce' ); ?>">
				<?php foreach ( $tabs as $slug => [ $tab_label, $allowed ] ) : ?>
					<?php
					if ( ! $allowed ) {
						continue;
					}
					?>
					<a class="sdst-nav-link<?php echo $current === $slug ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" <?php echo $current === $slug ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $tab_label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="sdst-status">
				<?php
				$check = $plugin->settings->last_check();
				if ( ! $configured ) {
					$pill_class = 'is-warn';
					$pill_text  = __( 'API not configured', 'seedream-studio-for-woocommerce' );
				} elseif ( $check && empty( $check['ok'] ) ) {
					$pill_class = 'is-warn';
					$pill_text  = __( 'Last connection test failed', 'seedream-studio-for-woocommerce' );
				} elseif ( $check ) {
					$pill_class = 'is-ok';
					$pill_text  = __( 'API connected', 'seedream-studio-for-woocommerce' );
				} else {
					$pill_class = 'is-ok';
					$pill_text  = __( 'API key configured', 'seedream-studio-for-woocommerce' );
				}
				?>
				<span class="sdst-pill <?php echo esc_attr( $pill_class ); ?>">
					<span class="sdst-dot" aria-hidden="true"></span>
					<?php echo esc_html( $pill_text ); ?>
				</span>
				<span class="sdst-pill is-neutral" title="<?php echo esc_attr( $model ); ?>"><?php echo esc_html( $label ); ?></span>
			</div>
		</header>
		<?php
	}

	/**
	 * Streams the layers ZIP (admin-post, nonce + per-product capability).
	 */
	public function download_layers_zip(): void {
		$job_id = isset( $_GET['job'] ) ? absint( $_GET['job'] ) : 0;
		check_admin_referer( 'sdst_layers_zip_' . $job_id );
		$job = $this->plugin->jobs->get_job( $job_id );
		if ( ! $job || ! Capabilities::can_edit_product( (int) $job['product_id'] ) ) {
			wp_die( esc_html__( 'You are not allowed to download this file.', 'seedream-studio-for-woocommerce' ), 403 );
		}
		$zip = $this->plugin->layers->build_zip( $job_id );
		if ( is_wp_error( $zip ) ) {
			wp_die( esc_html( $zip->get_error_message() ) );
		}
		$name = sprintf( 'seedream-layers-product-%d-job-%d.zip', (int) $job['product_id'], $job_id );
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $zip ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $zip );
		exit;
	}

	/**
	 * Streams the CSV export.
	 */
	public function export_csv(): void {
		check_admin_referer( 'sdst_export_csv' );
		if ( ! Capabilities::can_export() ) {
			wp_die( esc_html__( 'You are not allowed to export this data.', 'seedream-studio-for-woocommerce' ), 403 );
		}
		$filters = History::filters( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in History::filters().
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="seedream-studio-history-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		$this->plugin->history->stream_csv( $filters );
		exit;
	}

	/**
	 * Explicit cleanup of settings, credentials and history (media is never deleted).
	 */
	public function cleanup(): void {
		check_admin_referer( 'sdst_cleanup' );
		if ( ! Capabilities::can_manage_settings() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seedream-studio-for-woocommerce' ), 403 );
		}
		if ( empty( $_POST['sdst_confirm_cleanup'] ) ) {
			wp_safe_redirect( add_query_arg( 'sdst_notice', 'cleanup_unconfirmed', admin_url( 'admin.php?page=' . self::SLUG_SETTINGS ) ) );
			exit;
		}
		Installer::delete_plugin_data();
		Installer::activate();
		wp_safe_redirect( add_query_arg( 'sdst_notice', 'cleanup_done', admin_url( 'admin.php?page=' . self::SLUG_SETTINGS ) ) );
		exit;
	}
}
