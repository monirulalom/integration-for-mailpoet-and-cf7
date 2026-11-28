<?php

/**
 * Fired during plugin activation
 *
 * @link       https://monirulalom.com
 * @since      1.0.0
 *
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 * @author     Md Monirul Alom <monirulalom@gmail.com>
 */
class Integration_For_MailPoet_And_CF7_Activator {
	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function activate() {
		require_once plugin_dir_path( dirname( __FILE__ ) ) .
		             "includes/class-integration-for-mailpoet-and-cf7-config-store.php";
		require_once plugin_dir_path( dirname( __FILE__ ) ) .
		             "includes/class-integration-for-mailpoet-and-cf7-sync-log-store.php";

		Integration_For_MailPoet_And_CF7_Config_Store::maybe_create_table();
		Integration_For_MailPoet_And_CF7_Sync_Log_Store::maybe_create_table();
	}
}
