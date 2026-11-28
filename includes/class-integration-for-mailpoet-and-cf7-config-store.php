<?php

/**
 * Configuration database storage.
 *
 * @link       https://monirulalom.com
 * @since      1.0.0
 *
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 */

/**
 * Persists form configuration in a dedicated custom database table.
 *
 * @since      1.0.0
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 * @author     Md Monirul Alom <monirulalom@gmail.com>
 */
class Integration_For_MailPoet_And_CF7_Config_Store {
	/**
	 * Table suffix for form configuration.
	 */
	const TABLE_SUFFIX = "integration_for_mailpoet_and_cf7_form_configs";

	/**
	 * Object cache group.
	 */
	const CACHE_GROUP = "integration_for_mailpoet_and_cf7_config_store";

	/**
	 * Runtime cache for table readiness.
	 *
	 * @var bool
	 */
	private static $table_ready = false;

	/**
	 * Save one form config row.
	 *
	 * @param int $form_id CF7 form ID.
	 * @param array $field_mapping MailPoet to CF7 map.
	 * @param array $list_ids MailPoet list IDs.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function save_form_config( $form_id, $field_mapping, $list_ids ) {
		self::maybe_create_table();

		$form_id = absint( $form_id );
		if ( $form_id <= 0 ) {
			return false;
		}

		$field_mapping = self::sanitize_field_mapping( $field_mapping );
		$list_ids      = self::sanitize_list_ids( $list_ids );

		if ( empty( $field_mapping ) && empty( $list_ids ) ) {
			return self::delete_form_config( $form_id );
		}

		$now      = current_time( "mysql" );
		$inserted = self::db_replace(
			self::get_table_name(),
			[
				"form_id"       => $form_id,
				"field_mapping" => wp_json_encode( $field_mapping ),
				"list_ids"      => wp_json_encode( $list_ids ),
				"created_at"    => $now,
				"updated_at"    => $now,
			],
			[ "%d", "%s", "%s", "%s", "%s" ],
		);

		self::invalidate_cache();

		return $inserted !== false;
	}

	/**
	 * Create configuration table when missing.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_create_table() {
		if ( self::$table_ready ) {
			return;
		}

		global $wpdb;
		$table_name = self::get_table_name();
		require_once ABSPATH . "wp-admin/includes/upgrade.php";

		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table_name} (
            form_id bigint(20) unsigned NOT NULL,
            field_mapping longtext NOT NULL,
            list_ids longtext NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (form_id),
            KEY updated_at (updated_at)
        ) {$charset_collate};";

		dbDelta( $sql );
		self::$table_ready = true;
	}

	/**
	 * Return fully-qualified table name.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Sanitize saved field mapping structure.
	 *
	 * @param mixed $field_mapping Mapping payload.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private static function sanitize_field_mapping( $field_mapping ) {
		if ( ! is_array( $field_mapping ) ) {
			return [];
		}

		$sanitized = [];
		foreach ( $field_mapping as $mailpoet_field => $cf7_field ) {
			$mailpoet_field = sanitize_key( (string) $mailpoet_field );
			$cf7_field      = sanitize_text_field( (string) $cf7_field );
			if ( $mailpoet_field === "" || $cf7_field === "" ) {
				continue;
			}

			$sanitized[ $mailpoet_field ] = $cf7_field;
		}

		return $sanitized;
	}

	/**
	 * Sanitize list IDs.
	 *
	 * @param mixed $list_ids List IDs payload.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private static function sanitize_list_ids( $list_ids ) {
		if ( ! is_array( $list_ids ) ) {
			return [];
		}

		$sanitized = [];
		foreach ( $list_ids as $list_id ) {
			$list_id = absint( $list_id );
			if ( $list_id > 0 ) {
				$sanitized[] = $list_id;
			}
		}

		return array_values( array_unique( $sanitized ) );
	}

	/**
	 * Delete one form config row.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function delete_form_config( $form_id ) {
		self::maybe_create_table();

		$deleted = self::db_delete(
			self::get_table_name(),
			[ "form_id" => absint( $form_id ) ],
			[ "%d" ],
		);

		self::invalidate_cache();

		return $deleted !== false;
	}

	/**
	 * Wrapper for wpdb::delete.
	 *
	 * @param string $table Table name.
	 * @param array $where Where conditions.
	 * @param array $where_format Where formats.
	 *
	 * @return int|false
	 * @since 1.0.0
	 */
	private static function db_delete( $table, $where, $where_format ) {
		return call_user_func(
			[ self::db(), "delete" ],
			$table,
			$where,
			$where_format,
		);
	}

	/**
	 * Return WordPress database connection.
	 *
	 * @return wpdb
	 * @since 1.0.0
	 */
	private static function db() {
		return $GLOBALS["wpdb"];
	}

	/**
	 * Invalidate cached config payloads.
	 *
	 * @since 1.0.0
	 */
	private static function invalidate_cache() {
		wp_cache_delete( "all_field_mappings", self::CACHE_GROUP );
		wp_cache_delete( "all_list_mappings", self::CACHE_GROUP );
	}

	/**
	 * Wrapper for wpdb::replace.
	 *
	 * @param string $table Table name.
	 * @param array $data Row data.
	 * @param array $format Data formats.
	 *
	 * @return int|false
	 * @since 1.0.0
	 */
	private static function db_replace( $table, $data, $format ) {
		return call_user_func( [ self::db(), "replace" ], $table, $data, $format );
	}

	/**
	 * Drop configuration table.
	 *
	 * @since 1.0.0
	 */
	public static function drop_table() {
		self::invalidate_cache();

		$sql = self::db_prepare( "DROP TABLE IF EXISTS %i", self::get_table_name() );
		self::db()->query( $sql );

		self::$table_ready = false;
	}

	/**
	 * Wrapper for wpdb::prepare.
	 *
	 * @param string $query SQL query.
	 * @param mixed ...$args Placeholder args.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function db_prepare( $query, ...$args ) {
		return (string) call_user_func_array(
			[ self::db(), "prepare" ],
			array_merge( [ (string) $query ], $args ),
		);
	}

	/**
	 * Get all field mappings keyed by form ID.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public static function get_all_field_mappings() {
		self::maybe_create_table();

		$cache_key = "all_field_mappings";
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$sql  = self::db_prepare(
			"SELECT form_id, field_mapping FROM %i",
			self::get_table_name(),
		);
		$rows = self::db_get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			wp_cache_set( $cache_key, [], self::CACHE_GROUP, HOUR_IN_SECONDS );

			return [];
		}

		$mappings = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row["form_id"] ) ) {
				continue;
			}

			$form_id = absint( $row["form_id"] );
			if ( $form_id <= 0 ) {
				continue;
			}

			$decoded = self::decode_json_assoc(
				isset( $row["field_mapping"] ) ? $row["field_mapping"] : "",
			);
			if ( ! empty( $decoded ) ) {
				$mappings[ (string) $form_id ] = $decoded;
			}
		}

		wp_cache_set( $cache_key, $mappings, self::CACHE_GROUP, HOUR_IN_SECONDS );

		return $mappings;
	}

	/**
	 * Wrapper for wpdb::get_results.
	 *
	 * @param string $query SQL query.
	 * @param string $output Output type.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private static function db_get_results( $query, $output = ARRAY_A ) {
		$rows = call_user_func(
			[ self::db(), "get_results" ],
			(string) $query,
			$output,
		);

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Decode JSON string to assoc array safely.
	 *
	 * @param mixed $json JSON string.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private static function decode_json_assoc( $json ) {
		if ( ! is_string( $json ) || $json === "" ) {
			return [];
		}

		$decoded = json_decode( $json, true );

		return is_array( $decoded ) ? $decoded : [];
	}

	/**
	 * Get list IDs for one form.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public static function get_form_list_ids( $form_id ) {
		$all     = self::get_all_list_mappings();
		$form_id = absint( $form_id );

		return isset( $all[ (string) $form_id ] ) &&
		       is_array( $all[ (string) $form_id ] )
			? $all[ (string) $form_id ]
			: [];
	}

	/**
	 * Get all list mappings keyed by form ID.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public static function get_all_list_mappings() {
		self::maybe_create_table();

		$cache_key = "all_list_mappings";
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$sql  = self::db_prepare(
			"SELECT form_id, list_ids FROM %i",
			self::get_table_name(),
		);
		$rows = self::db_get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			wp_cache_set( $cache_key, [], self::CACHE_GROUP, HOUR_IN_SECONDS );

			return [];
		}

		$mappings = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row["form_id"] ) ) {
				continue;
			}

			$form_id = absint( $row["form_id"] );
			if ( $form_id <= 0 ) {
				continue;
			}

			$decoded = self::decode_json_assoc(
				isset( $row["list_ids"] ) ? $row["list_ids"] : "",
			);
			if ( ! empty( $decoded ) ) {
				$mappings[ (string) $form_id ] = self::sanitize_list_ids(
					$decoded,
				);
			}
		}

		wp_cache_set( $cache_key, $mappings, self::CACHE_GROUP, HOUR_IN_SECONDS );

		return $mappings;
	}
}
