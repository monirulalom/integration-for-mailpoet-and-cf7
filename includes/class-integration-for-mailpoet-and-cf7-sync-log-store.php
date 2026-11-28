<?php

/**
 * Sync log database storage.
 *
 * @link       https://monirulalom.com
 * @since      1.0.0
 *
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 */

/**
 * Persists sync logs in a dedicated custom database table.
 *
 * @since      1.0.0
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 * @author     Md Monirul Alom <monirulalom@gmail.com>
 */
class Integration_For_MailPoet_And_CF7_Sync_Log_Store {
	/**
	 * Table suffix for sync logs.
	 */
	const TABLE_SUFFIX = "integration_for_mailpoet_and_cf7_sync_logs";

	/**
	 * Keep only the latest N log rows.
	 */
	const MAX_ROWS = 50;

	/**
	 * Object cache group.
	 */
	const CACHE_GROUP = "integration_for_mailpoet_and_cf7_sync_log_store";

	/**
	 * Runtime cache for table readiness.
	 *
	 * @var bool
	 */
	private static $table_ready = false;

	/**
	 * Insert one sync log row and trim old rows.
	 *
	 * @param int $form_id Form ID.
	 * @param string $status Machine-readable status.
	 * @param string $message Human-readable message.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function insert_log( $form_id, $status, $message ) {
		self::maybe_create_table();

		$inserted = self::db_insert(
			self::get_table_name(),
			[
				"form_id"    => absint( $form_id ),
				"status"     => sanitize_key( (string) $status ),
				"message"    => sanitize_text_field( (string) $message ),
				"created_at" => current_time( "mysql" ),
			],
			[ "%d", "%s", "%s", "%s" ],
		);

		if ( $inserted === false ) {
			return false;
		}

		self::trim_rows( self::MAX_ROWS );
		self::invalidate_cache();

		return true;
	}

	/**
	 * Create sync-log table when missing.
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
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            form_id bigint(20) unsigned NOT NULL DEFAULT 0,
            status varchar(100) NOT NULL,
            message text NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY form_id (form_id),
            KEY status (status),
            KEY created_at (created_at)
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
	 * Wrapper for wpdb::insert.
	 *
	 * @param string $table Table name.
	 * @param array $data Row data.
	 * @param array $format Data formats.
	 *
	 * @return int|false
	 * @since 1.0.0
	 */
	private static function db_insert( $table, $data, $format ) {
		return call_user_func( [ self::db(), "insert" ], $table, $data, $format );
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
	 * Delete all rows outside the latest max-size window.
	 *
	 * @param int $max_rows Number of rows to keep.
	 *
	 * @since 1.0.0
	 */
	private static function trim_rows( $max_rows ) {
		$max_rows = absint( $max_rows );
		if ( $max_rows < 1 ) {
			return;
		}

		$sql = self::db_prepare(
			"DELETE FROM %i
            WHERE id NOT IN (
                SELECT id FROM (
                    SELECT id FROM %i ORDER BY id DESC LIMIT %d
                ) AS keep_rows
            )",
			self::get_table_name(),
			self::get_table_name(),
			$max_rows,
		);

		self::db_query( $sql );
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
	 * Wrapper for wpdb::query.
	 *
	 * @param string $query SQL query.
	 *
	 * @return int|false
	 * @since 1.0.0
	 */
	private static function db_query( $query ) {
		return call_user_func( [ self::db(), "query" ], (string) $query );
	}

	/**
	 * Invalidate cached logs by rotating cache version.
	 *
	 * @since 1.0.0
	 */
	private static function invalidate_cache() {
		wp_cache_set(
			"cache_version",
			(string) microtime( true ),
			self::CACHE_GROUP,
		);
	}

	/**
	 * Drop sync-log table.
	 *
	 * @since 1.0.0
	 */
	public static function drop_table() {
		self::invalidate_cache();

		$sql = self::db_prepare( "DROP TABLE IF EXISTS %i", self::get_table_name() );
		self::db_query( $sql );

		self::$table_ready = false;
	}

	/**
	 * Fetch latest log rows for a form.
	 *
	 * @param int $form_id CF7 form ID.
	 * @param int $limit Max rows.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public static function get_logs_by_form( $form_id, $limit = 10 ) {
		self::maybe_create_table();

		$form_id = absint( $form_id );
		$limit   = absint( $limit );
		if ( $limit < 1 ) {
			$limit = 10;
		}

		$cache_key = self::get_logs_cache_key( $form_id, $limit );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$sql = self::db_prepare(
			"SELECT created_at AS time, form_id, status, message
            FROM %i
            WHERE form_id = %d
            ORDER BY id DESC
            LIMIT %d",
			self::get_table_name(),
			$form_id,
			$limit,
		);

		$rows = self::db_get_results( $sql, ARRAY_A );
		$rows = is_array( $rows ) ? $rows : [];
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, MINUTE_IN_SECONDS );

		return $rows;
	}

	/**
	 * Build cache key for one form and limit pair.
	 *
	 * @param int $form_id Form ID.
	 * @param int $limit Query limit.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function get_logs_cache_key( $form_id, $limit ) {
		$version = wp_cache_get( "cache_version", self::CACHE_GROUP );
		if ( ! is_string( $version ) || $version === "" ) {
			$version = "1";
		}

		return sprintf(
			"logs:%s:%d:%d",
			$version,
			absint( $form_id ),
			absint( $limit ),
		);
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
}
