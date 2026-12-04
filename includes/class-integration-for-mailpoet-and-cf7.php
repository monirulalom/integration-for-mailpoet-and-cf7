<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://monirulalom.com
 * @since      1.0.0
 *
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 */

if ( ! defined( "ABSPATH" ) ) {
	exit();
}

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 * @author     Md Monirul Alom <monirulalom@gmail.com>
 */
class Integration_For_MailPoet_And_CF7 {
	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      Integration_For_MailPoet_And_CF7_Loader $loader Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string $plugin_name The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string $version The current version of the plugin.
	 */
	protected $version;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale
	 *
	 * @since    1.0.0
	 */
	public function __construct() {
		if ( defined( "INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION" ) ) {
			$this->version = INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION;
		} else {
			$this->version = "1.0.0";
		}
		$this->plugin_name = "integration-for-mailpoet-and-cf7";

		$this->load_dependencies();
		$this->define_admin_hooks();
		$this->define_signup_tag_hooks();
		$this->define_submission_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - Integration_For_MailPoet_And_CF7_Loader. Orchestrates the hooks of the plugin.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function load_dependencies() {
		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) .
		             "includes/class-integration-for-mailpoet-and-cf7-loader.php";

		/**
		 * The class responsible for admin settings and UI.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) .
		             "includes/class-integration-for-mailpoet-and-cf7-admin.php";

		/**
		 * The class responsible for form configuration table storage.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) .
		             "includes/class-integration-for-mailpoet-and-cf7-config-store.php";

		/**
		 * The class responsible for syncing submissions to MailPoet.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) .
		             "includes/class-integration-for-mailpoet-and-cf7-subscriber-sync.php";

		/**
		 * The class responsible for sync log table storage.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) .
		             "includes/class-integration-for-mailpoet-and-cf7-sync-log-store.php";

		/**
		 * The class responsible for CF7 signup checkbox tag generator.
		 */
		require_once plugin_dir_path( dirname( __FILE__ ) ) .
		             "includes/class-integration-for-mailpoet-and-cf7-signup-tag-generator.php";

		$this->loader = new Integration_For_MailPoet_And_CF7_Loader();
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_admin_hooks() {
		if ( ! is_admin() ) {
			return;
		}

		$plugin_admin = new Integration_For_MailPoet_And_CF7_Admin();
		$this->loader->add_action(
			"admin_menu",
			$plugin_admin,
			"register_submenu",
			99,
		);
		$this->loader->add_action(
			"wpcf7_admin_notices",
			$plugin_admin,
			"render_cf7_configuration_notice",
			20,
			3,
		);
		$this->loader->add_action(
			"wpcf7_save_contact_form",
			$plugin_admin,
			"track_new_consent_tag_on_save",
			10,
			3,
		);
		$this->loader->add_action(
			"wpcf7_after_create",
			$plugin_admin,
			"track_consent_tag_on_create",
			10,
			1,
		);
		$this->loader->add_action(
			"admin_enqueue_scripts",
			$plugin_admin,
			"enqueue_assets",
			20,
			1,
		);
		$plugin_basename = plugin_basename(
			dirname( __DIR__ ) . "/integration-for-mailpoet-and-cf7.php",
		);
		$this->loader->add_filter(
			"plugin_action_links_" . $plugin_basename,
			$plugin_admin,
			"add_plugin_action_links",
			10,
			1,
		);
		$this->loader->add_filter(
			"plugin_row_meta",
			$plugin_admin,
			"add_plugin_row_meta",
			10,
			2,
		);
	}

	/**
	 * Register hooks for custom CF7 signup consent tag.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_signup_tag_hooks() {
		$tag_generator = new Integration_For_MailPoet_And_CF7_Signup_Tag_Generator();
		$this->loader->add_action(
			"wpcf7_init",
			$tag_generator,
			"register_form_tag",
		);
		$this->loader->add_filter(
			"wpcf7_validate_mailpoet_signup_consent",
			$tag_generator,
			"validate_form_tag",
			10,
			2,
		);
		$this->loader->add_filter(
			"wpcf7_validate_mailpoet_signup_consent*",
			$tag_generator,
			"validate_form_tag",
			10,
			2,
		);
		$this->loader->add_filter(
			"wpcf7_validate",
			$tag_generator,
			"validate_form_tag_uniqueness",
			10,
			2,
		);
		$this->loader->add_filter(
			"wpcf7_config_validator_available_error_codes",
			$tag_generator,
			"register_config_validator_error_code",
			10,
			2,
		);
		$this->loader->add_action(
			"wpcf7_config_validator_validate",
			$tag_generator,
			"validate_config_structure",
			10,
			1,
		);

		if ( ! is_admin() ) {
			return;
		}

		$this->loader->add_action(
			"wpcf7_admin_init",
			$tag_generator,
			"register",
		);
		$this->loader->add_action(
			"admin_enqueue_scripts",
			$tag_generator,
			"enqueue_assets",
			20,
			1,
		);
	}

	/**
	 * Register hooks that process CF7 submissions.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_submission_hooks() {
		$subscriber_sync = new Integration_For_MailPoet_And_CF7_Subscriber_Sync();
		$this->loader->add_action(
			"wpcf7_submit",
			$subscriber_sync,
			"sync_submission",
			10,
			2,
		);
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    1.0.0
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @return    string    The name of the plugin.
	 * @since     1.0.0
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @return    Integration_For_MailPoet_And_CF7_Loader    Orchestrates the hooks of the plugin.
	 * @since     1.0.0
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @return    string    The version number of the plugin.
	 * @since     1.0.0
	 */
	public function get_version() {
		return $this->version;
	}
}
