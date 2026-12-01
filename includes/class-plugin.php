<?php
/**
 * Main plugin service container.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every service together. A single instance lives for the request.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	public Settings $settings;
	/**
	 * Credentials service.
	 *
	 * @var Credentials
	 */
	public Credentials $credentials;
	/**
	 * Catalog service.
	 *
	 * @var Model_Catalog
	 */
	public Model_Catalog $catalog;
	/**
	 * Api service.
	 *
	 * @var Api_Client
	 */
	public Api_Client $api;
	/**
	 * Jobs service.
	 *
	 * @var Job_Repository
	 */
	public Job_Repository $jobs;
	/**
	 * Results service.
	 *
	 * @var Result_Repository
	 */
	public Result_Repository $results;
	/**
	 * Products service.
	 *
	 * @var Product_Manager
	 */
	public Product_Manager $products;
	/**
	 * Media service.
	 *
	 * @var Media_Manager
	 */
	public Media_Manager $media;
	/**
	 * Preparer service.
	 *
	 * @var Image_Preparer
	 */
	public Image_Preparer $preparer;
	/**
	 * Downloader service.
	 *
	 * @var Safe_Downloader
	 */
	public Safe_Downloader $downloader;
	/**
	 * Prompts service.
	 *
	 * @var Prompt_Library
	 */
	public Prompt_Library $prompts;
	/**
	 * Layers service.
	 *
	 * @var Layer_Manager
	 */
	public Layer_Manager $layers;
	/**
	 * Generator service.
	 *
	 * @var Generation_Manager
	 */
	public Generation_Manager $generator;
	/**
	 * Batches service.
	 *
	 * @var Batch_Processor
	 */
	public Batch_Processor $batches;
	/**
	 * History service.
	 *
	 * @var History
	 */
	public History $history;

	/**
	 * Boots the plugin on plugins_loaded.
	 */
	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ), 1 );

		if ( ! self::woocommerce_active() ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		self::instance()->register_hooks();
	}

	/**
	 * Returns the shared instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Builds services (no side effects).
	 */
	private function __construct() {
		$this->credentials = new Credentials();
		$this->settings    = new Settings( $this->credentials );
		$this->catalog     = new Model_Catalog();
		$this->api         = new Api_Client( $this->settings, $this->credentials );
		$this->jobs        = new Job_Repository();
		$this->results     = new Result_Repository();
		$this->products    = new Product_Manager();
		$this->downloader  = new Safe_Downloader();
		$this->media       = new Media_Manager( $this->results );
		$this->preparer    = new Image_Preparer();
		$this->prompts     = new Prompt_Library();
		$this->layers      = new Layer_Manager( $this->results, $this->jobs );
		$this->generator   = new Generation_Manager(
			$this->settings,
			$this->catalog,
			$this->api,
			$this->jobs,
			$this->results,
			$this->preparer,
			$this->downloader,
			$this->media,
			$this->prompts
		);
		$this->batches     = new Batch_Processor( $this->settings, $this->jobs, $this->generator );
		$this->history     = new History( $this->jobs, $this->results, $this->settings );
	}

	/**
	 * Registers WordPress hooks.
	 */
	private function register_hooks(): void {
		Installer::maybe_upgrade();

		$this->settings->register_hooks();
		$this->batches->register_hooks();

		( new Rest_Controller( $this ) )->register_hooks();
		( new Privacy() )->register_hooks();

		if ( is_admin() ) {
			( new Admin( $this ) )->register_hooks();
		}
	}

	/**
	 * Loads translations (GitHub/ZIP installs do not get automatic language packs).
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'seedream-studio-for-woocommerce', false, dirname( SEEDREAM_STUDIO_BASENAME ) . '/languages' );
	}

	/**
	 * Whether WooCommerce is loaded.
	 */
	public static function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Admin notice when WooCommerce is missing or inactive.
	 */
	public static function missing_woocommerce_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Seedream Studio for WooCommerce', 'seedream-studio-for-woocommerce' ) . ':</strong> ' .
			esc_html__( 'WooCommerce is not installed or not active. Install and activate WooCommerce to use Seedream Studio. Your existing data is kept.', 'seedream-studio-for-woocommerce' ) .
			'</p></div>';
	}
}
