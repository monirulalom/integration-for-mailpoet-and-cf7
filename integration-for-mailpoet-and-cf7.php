<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://monirulalom.com
 * @since             1.0.0
 * @package           Integration_For_MailPoet_And_CF7
 *
 * @wordpress-plugin
 * Plugin Name:       Integration for MailPoet and CF7
 * Plugin URI:        https://monirulalom.com
 * Description:       Connect Contact Form 7 with MailPoet. Map form fields, capture newsletter consent, and add subscribers to selected lists from your CF7 forms.
 * Version:           1.0.2
 * Author:            Md Monirul Alom
 * Author URI:        https://monirulalom.com/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       integration-for-mailpoet-and-cf7
 * Domain Path:       /languages
 * Requires Plugins:  contact-form-7, mailpoet
 */

// If this file is called directly, abort.
if ( ! defined( "WPINC" ) ) {
	die();
}

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( "INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION", "1.0.2" );

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-integration-for-mailpoet-and-cf7-activator.php
 */
function integration_for_mailpoet_and_cf7_activate() {
	require_once plugin_dir_path( __FILE__ ) .
	             "includes/class-integration-for-mailpoet-and-cf7-activator.php";
	Integration_For_MailPoet_And_CF7_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-integration-for-mailpoet-and-cf7-deactivator.php
 */
function integration_for_mailpoet_and_cf7_deactivate() {
	require_once plugin_dir_path( __FILE__ ) .
	             "includes/class-integration-for-mailpoet-and-cf7-deactivator.php";
	Integration_For_MailPoet_And_CF7_Deactivator::deactivate();
}

register_activation_hook(
	__FILE__,
	"integration_for_mailpoet_and_cf7_activate",
);
register_deactivation_hook(
	__FILE__,
	"integration_for_mailpoet_and_cf7_deactivate",
);

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) .
        "includes/class-integration-for-mailpoet-and-cf7.php";

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function integration_for_mailpoet_and_cf7_run() {
	if ( ! defined( "WPCF7_VERSION" ) || ! defined( "MAILPOET_VERSION" ) ) {
		return;
	}

	$plugin = new Integration_For_MailPoet_And_CF7();
	$plugin->run();
}

add_action( "plugins_loaded", "integration_for_mailpoet_and_cf7_run" );
