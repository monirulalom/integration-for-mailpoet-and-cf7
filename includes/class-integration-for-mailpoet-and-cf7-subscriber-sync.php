<?php

/**
 * Handles syncing CF7 submissions to MailPoet subscribers.
 *
 * @link       https://monirulalom.com
 * @since      1.0.0
 *
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 */

use MailPoet\API\API;
use MailPoet\API\MP\v1\APIException;

/**
 * Syncs mapped CF7 fields to MailPoet subscribers.
 *
 * @since      1.0.0
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 * @author     Md Monirul Alom <monirulalom@gmail.com>
 */
class Integration_For_MailPoet_And_CF7_Subscriber_Sync {
	/**
	 * Process a successful CF7 submission and sync to MailPoet.
	 *
	 * @param WPCF7_ContactForm $contact_form Submitted CF7 form object.
	 * @param array $result CF7 submission result.
	 *
	 * @since 1.0.0
	 */
	public function sync_submission( $contact_form, $result = [] ) {
		$form_id =
			is_object( $contact_form ) && method_exists( $contact_form, "id" )
				? absint( $contact_form->id() )
				: 0;

		if (
			! class_exists( "\\MailPoet\\API\\API" ) ||
			! class_exists( "WPCF7_Submission" ) ||
			! is_object( $contact_form ) ||
			! method_exists( $contact_form, "id" )
		) {
			$this->record_sync_log(
				$form_id,
				"skipped_dependencies",
				"Missing MailPoet API or CF7 submission context.",
			);

			return;
		}

		if ( ! $this->should_sync_submission( $result ) ) {
			$status = isset( $result["status"] )
				? sanitize_key( $result["status"] )
				: "unknown";
			$this->record_sync_log(
				$form_id,
				"skipped_status",
				"Submission status not allowed: " . $status,
			);

			return;
		}

		if ( $form_id <= 0 ) {
			$this->record_sync_log(
				$form_id,
				"skipped_form_id",
				"Invalid form ID.",
			);

			return;
		}

		$field_mappings = $this->get_field_mappings();
		$form_mapping   =
			isset( $field_mappings[ (string) $form_id ] ) &&
			is_array( $field_mappings[ (string) $form_id ] )
				? $field_mappings[ (string) $form_id ]
				: [];

		if ( empty( $form_mapping ) ) {
			$this->record_sync_log(
				$form_id,
				"skipped_no_mapping",
				"No field mapping found for this form.",
			);

			return;
		}

		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission || ! method_exists( $submission, "get_posted_data" ) ) {
			$this->record_sync_log(
				$form_id,
				"skipped_no_submission",
				"CF7 submission instance not available.",
			);

			return;
		}

		$posted_data = $submission->get_posted_data();
		if ( ! is_array( $posted_data ) || empty( $posted_data ) ) {
			$this->record_sync_log(
				$form_id,
				"skipped_no_posted_data",
				"No posted data found in submission.",
			);

			return;
		}

		if ( ! $this->is_signup_consent_checked( $posted_data ) ) {
			$this->record_sync_log(
				$form_id,
				"skipped_no_consent",
				"mailpoet_signup_consent was not checked.",
			);

			return;
		}

		$subscriber_data = $this->build_subscriber_data(
			$form_mapping,
			$posted_data,
		);

		$subscriber_data = $this->populate_required_custom_fields(
			$subscriber_data,
			$posted_data,
		);

		if (
			empty( $subscriber_data["email"] ) ||
			! is_email( $subscriber_data["email"] )
		) {
			$this->record_sync_log(
				$form_id,
				"skipped_invalid_email",
				"Mapped email is missing or invalid.",
			);

			return;
		}

		$list_ids = $this->get_form_list_ids( $form_id );

		try {
			$api        = API::MP( "v1" );
			$subscriber = $this->upsert_subscriber( $api, $subscriber_data );
			if ( ! is_array( $subscriber ) || empty( $subscriber["id"] ) ) {
				$subscriber = $this->fetch_subscriber_by_email(
					$api,
					$subscriber_data["email"],
				);
			}

			if (
				! empty( $list_ids ) &&
				is_array( $subscriber ) &&
				! empty( $subscriber["id"] )
			) {
				$api->subscribeToLists( absint( $subscriber["id"] ), $list_ids );
			}

			$this->record_sync_log(
				$form_id,
				"synced",
				sprintf(
					"Subscriber synced for %s. Lists: %d.",
					$subscriber_data["email"],
					count( $list_ids ),
				),
			);
		} catch ( APIException $e ) {
			$this->log_error( $e->getMessage(), $form_id );
		} catch ( Exception $e ) {
			$this->log_error( $e->getMessage(), $form_id );
		}
	}

	/**
	 * Persist one error sync log row in custom log table.
	 *
	 * @param int $form_id Form ID.
	 * @param string $status Machine-readable status.
	 * @param string $message Human-readable details.
	 *
	 * @since 1.0.0
	 */
	private function record_sync_log( $form_id, $status, $message ) {
		$status = sanitize_key( $status );
		if ( ! $this->is_error_status( $status ) ) {
			return;
		}
		if (
			! class_exists( "Integration_For_MailPoet_And_CF7_Sync_Log_Store" )
		) {
			return;
		}

		Integration_For_MailPoet_And_CF7_Sync_Log_Store::insert_log(
			(int) $form_id,
			$status,
			$message,
		);
	}

	/**
	 * Check if a status should be stored in logs.
	 *
	 * @param string $status Machine-readable status.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function is_error_status( $status ) {
		$status = sanitize_key( (string) $status );
		if ( $status === "" ) {
			return false;
		}

		$non_error_statuses = apply_filters(
			"integration_for_mailpoet_and_cf7_non_error_statuses",
			[ "synced" ],
		);
		if ( ! is_array( $non_error_statuses ) ) {
			$non_error_statuses = [ "synced" ];
		}
		$non_error_statuses = array_map( "sanitize_key", $non_error_statuses );

		return ! in_array( $status, $non_error_statuses, true );
	}

	/**
	 * Decide whether this CF7 submission should sync.
	 *
	 * @param mixed $result CF7 submit result.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function should_sync_submission( $result ) {
		if ( ! is_array( $result ) ) {
			return true;
		}

		$status = isset( $result["status"] )
			? sanitize_key( $result["status"] )
			: "";

		if ( $status === "" ) {
			return true;
		}

		$allowed_statuses = apply_filters(
			"integration_for_mailpoet_and_cf7_allowed_submission_statuses",
			[ "mail_sent", "mail_failed", "aborted" ],
		);
		if ( ! is_array( $allowed_statuses ) ) {
			$allowed_statuses = [ "mail_sent", "mail_failed", "aborted" ];
		}

		return in_array( $status, $allowed_statuses, true );
	}

	/**
	 * Get all saved field mappings.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_field_mappings() {
		if ( ! class_exists( "Integration_For_MailPoet_And_CF7_Config_Store" ) ) {
			return [];
		}

		$mappings = Integration_For_MailPoet_And_CF7_Config_Store::get_all_field_mappings();

		return is_array( $mappings ) ? $mappings : [];
	}

	/**
	 * Check whether the signup consent checkbox is checked.
	 *
	 * @param array $posted_data Submitted form data.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function is_signup_consent_checked( $posted_data ) {
		if (
			! is_array( $posted_data ) ||
			! array_key_exists( "mailpoet_signup_consent", $posted_data )
		) {
			return false;
		}

		$value = $this->normalize_submitted_value(
			$posted_data["mailpoet_signup_consent"],
		);

		if ( $value === "" ) {
			return false;
		}

		return ! in_array( strtolower( $value ), [ "0", "false", "off" ], true );
	}

	/**
	 * Normalize submitted value into a scalar string.
	 *
	 * @param mixed $value Submitted value.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function normalize_submitted_value( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( ", ", array_map( "sanitize_text_field", $value ) );
		} else {
			$value = sanitize_text_field( (string) $value );
		}

		return trim( $value );
	}

	/**
	 * Build MailPoet subscriber payload from mapping and submission values.
	 *
	 * @param array $form_mapping Mapped MailPoet to CF7 fields.
	 * @param array $posted_data Submitted form values.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function build_subscriber_data( $form_mapping, $posted_data ) {
		$subscriber_data = [];

		foreach ( $form_mapping as $mailpoet_key => $cf7_key ) {
			$mailpoet_key = sanitize_key( $mailpoet_key );
			$cf7_key      = sanitize_text_field( (string) $cf7_key );

			if ( empty( $mailpoet_key ) || empty( $cf7_key ) ) {
				continue;
			}

			if ( ! array_key_exists( $cf7_key, $posted_data ) ) {
				$resolved_key = $this->resolve_posted_data_key(
					$cf7_key,
					$posted_data,
				);
				if ( $resolved_key === "" ) {
					continue;
				}

				$cf7_key = $resolved_key;
			}

			$value = $posted_data[ $cf7_key ];
			$value = $this->normalize_submitted_value( $value );

			if ( $mailpoet_key === "email" ) {
				$value = sanitize_email( $value );
			}

			if ( $value === "" ) {
				continue;
			}

			$subscriber_data[ $mailpoet_key ] = $value;
		}

		return $subscriber_data;
	}

	/**
	 * Resolve posted-data key using case-insensitive fallback.
	 *
	 * @param string $target_key Expected posted key.
	 * @param array $posted_data Posted data array.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function resolve_posted_data_key( $target_key, $posted_data ) {
		if ( ! is_array( $posted_data ) || $target_key === "" ) {
			return "";
		}

		$target_key_lc = strtolower( $target_key );
		foreach ( $posted_data as $posted_key => $posted_value ) {
			if ( ! is_string( $posted_key ) ) {
				continue;
			}

			if ( strtolower( $posted_key ) === $target_key_lc ) {
				return $posted_key;
			}
		}

		return "";
	}

	/**
	 * Populate missing required MailPoet custom fields from submitted CF7 values.
	 *
	 * @param array $subscriber_data Current subscriber data.
	 * @param array $posted_data Submitted CF7 values.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function populate_required_custom_fields(
		$subscriber_data,
		$posted_data,
	) {
		if ( ! is_array( $subscriber_data ) || ! is_array( $posted_data ) ) {
			return is_array( $subscriber_data ) ? $subscriber_data : [];
		}

		$required_fields = $this->get_required_custom_fields();
		if ( empty( $required_fields ) ) {
			return $subscriber_data;
		}

		foreach ( $required_fields as $field_id => $field_label ) {
			if ( ! empty( $subscriber_data[ $field_id ] ) ) {
				continue;
			}

			if ( array_key_exists( $field_id, $posted_data ) ) {
				$value = $this->normalize_submitted_value(
					$posted_data[ $field_id ],
				);
				if ( $value !== "" ) {
					$subscriber_data[ $field_id ] = $value;
					continue;
				}
			}

			$resolved_key = $this->resolve_posted_data_key_by_label(
				$field_label,
				$posted_data,
			);
			if ( $resolved_key !== "" ) {
				$value = $this->normalize_submitted_value(
					$posted_data[ $resolved_key ],
				);
				if ( $value !== "" ) {
					$subscriber_data[ $field_id ] = $value;
					continue;
				}
			}

			$default_value = apply_filters(
				"integration_for_mailpoet_and_cf7_required_field_default",
				"",
				$field_id,
				$field_label,
				$subscriber_data,
				$posted_data,
			);
			$default_value = $this->normalize_submitted_value( $default_value );
			if ( $default_value !== "" ) {
				$subscriber_data[ $field_id ] = $default_value;
			}
		}

		return $subscriber_data;
	}

	/**
	 * Return required MailPoet custom fields keyed by API field id (e.g. cf_3).
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_required_custom_fields() {
		if ( ! class_exists( "\\MailPoet\\API\\API" ) ) {
			return [];
		}

		try {
			$api               = API::MP( "v1" );
			$subscriber_fields = $api->getSubscriberFields();
		} catch ( Exception $e ) {
			return [];
		}

		if ( ! is_array( $subscriber_fields ) ) {
			return [];
		}

		$required = [];
		foreach ( $subscriber_fields as $subscriber_field ) {
			if (
				! is_array( $subscriber_field ) ||
				empty( $subscriber_field["id"] ) ||
				empty( $subscriber_field["name"] )
			) {
				continue;
			}

			$field_id = sanitize_key( (string) $subscriber_field["id"] );
			if ( strpos( $field_id, "cf_" ) !== 0 ) {
				continue;
			}

			$is_required = ! empty( $subscriber_field["params"]["required"] );
			if ( ! $is_required ) {
				continue;
			}

			$required[ $field_id ] = sanitize_text_field(
				(string) $subscriber_field["name"],
			);
		}

		return $required;
	}

	/**
	 * Resolve posted-data key by comparing normalized key to a human field label.
	 *
	 * @param string $field_label Field label from MailPoet.
	 * @param array $posted_data Posted data array.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function resolve_posted_data_key_by_label(
		$field_label,
		$posted_data,
	) {
		if ( ! is_array( $posted_data ) || $field_label === "" ) {
			return "";
		}

		$target = $this->normalize_identifier( $field_label );
		if ( $target === "" ) {
			return "";
		}

		foreach ( $posted_data as $posted_key => $posted_value ) {
			if ( ! is_string( $posted_key ) ) {
				continue;
			}

			if ( $this->normalize_identifier( $posted_key ) === $target ) {
				return $posted_key;
			}
		}

		return "";
	}

	/**
	 * Normalize an identifier by keeping only lowercase alpha-numeric chars.
	 *
	 * @param string $value Input identifier.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function normalize_identifier( $value ) {
		$value = strtolower( (string) $value );
		$value = preg_replace( "/[^a-z0-9]+/", "", $value );

		return is_string( $value ) ? $value : "";
	}

	/**
	 * Get selected MailPoet list IDs for a form.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_form_list_ids( $form_id ) {
		if ( ! class_exists( "Integration_For_MailPoet_And_CF7_Config_Store" ) ) {
			return [];
		}

		$form_list_ids = Integration_For_MailPoet_And_CF7_Config_Store::get_form_list_ids(
			$form_id,
		);
		if ( ! is_array( $form_list_ids ) ) {
			return [];
		}

		$sanitized = [];
		foreach ( $form_list_ids as $list_id ) {
			$list_id = absint( $list_id );
			if ( $list_id > 0 ) {
				$sanitized[] = $list_id;
			}
		}

		return array_values( array_unique( $sanitized ) );
	}

	/**
	 * Create or update subscriber by email and return subscriber payload.
	 *
	 * @param object $api MailPoet API instance.
	 * @param array $subscriber_data Subscriber payload.
	 *
	 * @return array
	 * @throws Exception
	 * @since 1.0.0
	 */
	private function upsert_subscriber( $api, $subscriber_data ) {
		$existing_subscriber = $this->fetch_subscriber_by_email(
			$api,
			$subscriber_data["email"],
		);

		if (
			is_array( $existing_subscriber ) &&
			! empty( $existing_subscriber["id"] )
		) {
			return $api->updateSubscriber(
				$subscriber_data["email"],
				$subscriber_data,
			);
		}

		return $api->addSubscriber( $subscriber_data, [] );
	}

	/**
	 * Fetch subscriber by email. Returns empty array when not found.
	 *
	 * @param object $api MailPoet API instance.
	 * @param string $email Subscriber email.
	 *
	 * @return array
	 * @throws Exception
	 * @since 1.0.0
	 */
	private function fetch_subscriber_by_email( $api, $email ) {
		try {
			$subscriber = $api->getSubscriber( $email );

			return is_array( $subscriber ) ? $subscriber : [];
		} catch ( APIException $e ) {
			if (
				(int) $e->getCode() ===
				APIException::SUBSCRIBER_NOT_EXISTS
			) {
				return [];
			}

			throw $e;
		}
	}

	/**
	 * Log sync issues in debug mode.
	 *
	 * @param string $message Error message.
	 * @param int $form_id CF7 form ID.
	 *
	 * @since 1.0.0
	 */
	private function log_error( $message, $form_id ) {
		$this->record_sync_log(
			$form_id,
			"api_error",
			wp_strip_all_tags( (string) $message ),
		);
	}
}
