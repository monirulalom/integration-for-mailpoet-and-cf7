<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://monirulalom.com
 * @since      1.0.0
 *
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 */

use MailPoet\API\API;

/**
 * Handles admin menu and settings UI for CF7 to MailPoet field mapping.
 *
 * @since      1.0.0
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 * @author     Md Monirul Alom <monirulalom@gmail.com>
 */
class Integration_For_MailPoet_And_CF7_Admin
{
	/**
	 * Submenu page slug.
	 */
	const MENU_SLUG = "integration-for-mailpoet-and-cf7-settings";
	/**
	 * User-meta key to store one-time config notices per form.
	 */
	const NOTICE_USER_META_KEY = "integration_for_mailpoet_and_cf7_config_notice_forms";
	/**
	 * Nonce action for selecting a form from the integration list.
	 */
	const SELECT_FORM_NONCE_ACTION = "integration_for_mailpoet_and_cf7_select_form";
	/**
	 * Last validation error during save.
	 *
	 * @var string
	 */
	private $last_error_message = "";

	/**
	 * Register the submenu under MailPoet.
	 *
	 * @since 1.0.0
	 */
	public function register_submenu()
	{
		add_submenu_page(
			$this->get_mailpoet_parent_slug(),
			__("CF7 Integration", "integration-for-mailpoet-and-cf7"),
			__("CF7 Integration", "integration-for-mailpoet-and-cf7"),
			"manage_options",
			self::MENU_SLUG,
			[$this, "render_page"],
		);
	}

	/**
	 * Resolve MailPoet parent menu slug with fallback for older versions.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function get_mailpoet_parent_slug()
	{
		$candidate_slugs = ["mailpoet-homepage", "mailpoet-newsletters"];
		foreach ($candidate_slugs as $candidate_slug) {
			if ($this->menu_slug_exists($candidate_slug)) {
				return $candidate_slug;
			}
		}

		return "mailpoet-homepage";
	}

	/**
	 * Check whether a top-level menu slug exists.
	 *
	 * @param string $menu_slug Menu slug to check.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function menu_slug_exists($menu_slug)
	{
		global $menu;

		if (!is_array($menu)) {
			return false;
		}

		foreach ($menu as $menu_item) {
			if (
				is_array($menu_item) &&
				isset($menu_item[2]) &&
				$menu_slug === $menu_item[2]
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Enqueue admin assets for CF7 edit screen and plugin settings page.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_assets($hook_suffix)
	{
		if (strpos($hook_suffix, self::MENU_SLUG) !== false) {
			wp_enqueue_style(
				"integration-for-mailpoet-and-cf7-admin-settings",
				plugins_url(
					"includes/css/admin-settings.css",
					dirname(__DIR__) . "/integration-for-mailpoet-and-cf7.php",
				),
				[],
				defined("INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION")
				? INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION
				: "1.0.0",
			);
		}

		if (strpos($hook_suffix, "wpcf7") === false) {
			return;
		}

		wp_enqueue_script(
			"integration-for-mailpoet-and-cf7-admin-config-link",
			plugins_url(
				"includes/js/admin-config-link.js",
				dirname(__DIR__) . "/integration-for-mailpoet-and-cf7.php",
			),
			["wpcf7-admin"],
			defined("INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION")
			? INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION
			: "1.0.0",
			true,
		);
	}

	/**
	 * Build the dokkho.dev agency URL with UTM tracking parameters.
	 *
	 * @param string $utm_medium Placement identifier for analytics.
	 *
	 * @return string
	 * @since 1.0.5
	 */
	private function get_agency_url($utm_medium)
	{
		return add_query_arg(
			[
				"utm_source" => "wp-plugin",
				"utm_medium" => sanitize_key($utm_medium),
				"utm_campaign" => "integration-for-mailpoet-and-cf7",
			],
			"https://dokkho.dev",
		);
	}

	/**
	 * Add Settings link on the Plugins list page.
	 *
	 * @param array $links Existing plugin action links.
	 *
	 * @return array
	 * @since 1.0.5
	 */
	public function add_plugin_action_links($links)
	{
		$settings_url = add_query_arg(
			[
				"page" => self::MENU_SLUG,
			],
			admin_url("admin.php"),
		);

		$settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url($settings_url),
			esc_html__("Settings", "integration-for-mailpoet-and-cf7"),
		);

		array_unshift($links, $settings_link);

		return $links;
	}

	/**
	 * Add custom development link to plugin row meta on the Plugins list page.
	 *
	 * @param array  $links Existing plugin row meta links.
	 * @param string $file  Plugin file path relative to the plugins directory.
	 *
	 * @return array
	 * @since 1.0.5
	 */
	public function add_plugin_row_meta($links, $file)
	{
		$plugin_basename = plugin_basename(
			dirname(__DIR__) . "/integration-for-mailpoet-and-cf7.php",
		);

		if ($file !== $plugin_basename) {
			return $links;
		}

		$links[] = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url($this->get_agency_url("plugin-row-meta")),
			esc_html__(
				"Web development service by dokkho.dev",
				"integration-for-mailpoet-and-cf7",
			),
		);

		return $links;
	}

	/**
	 * Show CF7 editor notice to configure MailPoet mapping when consent tag exists.
	 *
	 * @param string $page Current CF7 admin page slug.
	 * @param string $action Current CF7 admin action.
	 * @param mixed $object Current CF7 contact form object.
	 *
	 * @since 1.0.0
	 */
	public function render_cf7_configuration_notice($page, $action, $object)
	{
		if ($page !== "wpcf7") {
			return;
		}

		if (!is_object($object) || !method_exists($object, "id")) {
			return;
		}

		$form_id = absint($object->id());
		if ($form_id <= 0) {
			return;
		}

		if (method_exists($object, "initial") && $object->initial()) {
			return;
		}

		if (!$this->form_has_mailpoet_consent_tag_for_notice($form_id)) {
			return;
		}

		$configure_url = add_query_arg(
			[
				"page" => self::MENU_SLUG,
				"cf7_form_id" => $form_id,
			],
			admin_url("admin.php"),
		);
		$configure_url = wp_nonce_url(
			$configure_url,
			$this->get_select_form_nonce_action($form_id),
		);
		$show_first_time_notice = $this->consume_pending_config_notice(
			$form_id,
		);
		?>
		<?php if (current_user_can("manage_options")): ?>
			<a id="integration-mailpoet-config-link" class="page-title-action" href="<?php echo esc_url($configure_url); ?>"
				style="display:none;">
				<?php esc_html_e(
					"Configure in MailPoet",
					"integration-for-mailpoet-and-cf7",
				); ?>
			</a>
		<?php endif; ?>
		<?php if ($show_first_time_notice): ?>
			<div class="notice notice-info is-dismissible">
				<p><?php esc_html_e(
					"Consent tag added. Configure MailPoet mapping for this form.",
					"integration-for-mailpoet-and-cf7",
				); ?></p>
			</div>
		<?php endif; ?>
	<?php
	}

	/**
	 * Check whether a form has any supported MailPoet consent tag.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function form_has_mailpoet_consent_tag_for_notice($form_id)
	{
		$form_id = absint($form_id);
		if ($form_id <= 0) {
			return false;
		}

		$supported_types = [
			"mailpoet_signup_consent",
			"mailpoet_subscribe_consent",
			"mailpoets_subscribe_constent",
			"mailpoets_subscribe_consent",
		];

		$tags = $this->get_cf7_form_tags($form_id);
		foreach ($tags as $tag) {
			if (
				in_array(
					$this->extract_cf7_tag_type($tag),
					$supported_types,
					true,
				)
			) {
				return true;
			}
		}

		$form_post = get_post($form_id);
		if (
			!is_object($form_post) ||
			!isset($form_post->post_content) ||
			!is_string($form_post->post_content)
		) {
			return false;
		}

		return preg_match(
			"/\\[(mailpoet_signup_consent|mailpoet_subscribe_consent|mailpoets_subscribe_constent|mailpoets_subscribe_consent)\\*?(?:\\s|\\])/i",
			$form_post->post_content,
		) === 1;
	}

	/**
	 * Get scanned CF7 form tags.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_cf7_form_tags($form_id)
	{
		if (!class_exists("WPCF7_ContactForm")) {
			return [];
		}

		$form = WPCF7_ContactForm::get_instance($form_id);
		if (!$form || !method_exists($form, "scan_form_tags")) {
			return [];
		}

		$tags = $form->scan_form_tags();

		return is_array($tags) ? $tags : [];
	}

	/**
	 * Extract normalized tag type from CF7 form tag.
	 *
	 * @param mixed $tag CF7 form tag.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function extract_cf7_tag_type($tag)
	{
		$tag_type = "";

		if (is_object($tag)) {
			if (!empty($tag->basetype)) {
				$tag_type = (string) $tag->basetype;
			} elseif (!empty($tag->type)) {
				$tag_type = (string) $tag->type;
			}
		} elseif (is_array($tag)) {
			if (!empty($tag["basetype"])) {
				$tag_type = (string) $tag["basetype"];
			} elseif (!empty($tag["type"])) {
				$tag_type = (string) $tag["type"];
			}
		}

		$tag_type = strtolower($tag_type);
		$tag_type = rtrim($tag_type, "*");

		return sanitize_key($tag_type);
	}

	/**
	 * Build nonce action for selecting one form in integration settings.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function get_select_form_nonce_action($form_id)
	{
		return self::SELECT_FORM_NONCE_ACTION . "|" . absint($form_id);
	}

	/**
	 * Consume a pending one-time config notice for current user and form.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function consume_pending_config_notice($form_id)
	{
		$user_id = get_current_user_id();
		$form_id = absint($form_id);
		if ($user_id <= 0 || $form_id <= 0) {
			return false;
		}

		$pending = get_user_meta($user_id, self::NOTICE_USER_META_KEY, true);
		if (!is_array($pending) || empty($pending[(string) $form_id])) {
			return false;
		}

		unset($pending[(string) $form_id]);
		update_user_meta($user_id, self::NOTICE_USER_META_KEY, $pending);

		return true;
	}

	/**
	 * Track first-time addition of MailPoet consent tag during CF7 save.
	 *
	 * @param mixed $contact_form CF7 contact form object.
	 * @param array $data Submitted save data.
	 * @param string $context Save context.
	 *
	 * @since 1.0.0
	 */
	public function track_new_consent_tag_on_save(
		$contact_form,
		$data,
		$context,
	) {
		if ($context !== "save") {
			return;
		}

		if (
			!is_object($contact_form) ||
			!method_exists($contact_form, "id") ||
			!method_exists($contact_form, "prop")
		) {
			return;
		}

		$form_id = absint($contact_form->id());
		if ($form_id <= 0) {
			return;
		}

		$new_form_template = $contact_form->prop("form");
		$new_has_tag = $this->form_template_has_mailpoet_consent_tag(
			is_string($new_form_template) ? $new_form_template : "",
		);
		if (!$new_has_tag) {
			return;
		}

		$old_form_template = get_post_meta($form_id, "_form", true);
		$old_has_tag = $this->form_template_has_mailpoet_consent_tag(
			is_string($old_form_template) ? $old_form_template : "",
		);

		if (!$old_has_tag && $new_has_tag) {
			$this->mark_pending_config_notice($form_id);
		}
	}

	/**
	 * Check whether raw form template contains supported consent tag.
	 *
	 * @param string $form_template CF7 form template.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function form_template_has_mailpoet_consent_tag($form_template)
	{
		return preg_match(
			"/\\[(mailpoet_signup_consent|mailpoet_subscribe_consent|mailpoets_subscribe_constent|mailpoets_subscribe_consent)\\*?(?:\\s|\\])/i",
			(string) $form_template,
		) === 1;
	}

	/**
	 * Mark a one-time config notice for current user and form.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @since 1.0.0
	 */
	private function mark_pending_config_notice($form_id)
	{
		$user_id = get_current_user_id();
		$form_id = absint($form_id);
		if ($user_id <= 0 || $form_id <= 0) {
			return;
		}

		$pending = get_user_meta($user_id, self::NOTICE_USER_META_KEY, true);
		if (!is_array($pending)) {
			$pending = [];
		}

		$pending[(string) $form_id] = 1;
		update_user_meta($user_id, self::NOTICE_USER_META_KEY, $pending);
	}

	/**
	 * Track consent tag presence right after a brand-new CF7 form is created.
	 *
	 * @param mixed $contact_form CF7 contact form object.
	 *
	 * @since 1.0.0
	 */
	public function track_consent_tag_on_create($contact_form)
	{
		if (
			!is_object($contact_form) ||
			!method_exists($contact_form, "id") ||
			!method_exists($contact_form, "prop")
		) {
			return;
		}

		$form_id = absint($contact_form->id());
		if ($form_id <= 0) {
			return;
		}

		$form_template = $contact_form->prop("form");
		if (
			!$this->form_template_has_mailpoet_consent_tag(
				is_string($form_template) ? $form_template : "",
			)
		) {
			return;
		}

		$this->mark_pending_config_notice($form_id);
	}

	/**
	 * Render the admin page.
	 *
	 * @since 1.0.0
	 */
	public function render_page()
	{
		if (!current_user_can("manage_options")) {
			wp_die(
				esc_html__(
					"You are not allowed to access this page.",
					"integration-for-mailpoet-and-cf7",
				),
			);
		}

		$forms = $this->get_cf7_forms();
		$selected_form_id = $this->get_selected_form_id();
		$mailpoet_fields = $this->get_mailpoet_fields();
		$mailpoet_lists = $this->get_mailpoet_lists();
		$cf7_fields =
			$selected_form_id > 0
			? $this->get_cf7_form_fields($selected_form_id)
			: [];
		$selected_form_signup_consent_tag_count =
			$selected_form_id > 0
			? $this->get_signup_consent_tag_count($selected_form_id)
			: 0;
		$selected_form_has_single_consent_tag =
			$selected_form_signup_consent_tag_count === 1;
		$selected_form_edit_url =
			$selected_form_id > 0
			? $this->get_cf7_form_edit_url($selected_form_id)
			: "";

		$notice_message = "";
		$notice_type = "updated";

		if ($selected_form_id > 0 && $this->is_valid_save_mapping_request()) {
			if ($selected_form_signup_consent_tag_count < 1) {
				$notice_message = __(
					"Add a [mailpoet_signup_consent] tag to this form before saving MailPoet mapping.",
					"integration-for-mailpoet-and-cf7",
				);
				$notice_type = "error";
			} elseif ($selected_form_signup_consent_tag_count > 1) {
				$notice_message = __(
					"Only one [mailpoet_signup_consent] tag is allowed in a form. Remove extra tags before saving MailPoet mapping.",
					"integration-for-mailpoet-and-cf7",
				);
				$notice_type = "error";
			} elseif (
				$this->save_mapping(
					$selected_form_id,
					$mailpoet_fields,
					$cf7_fields,
					$mailpoet_lists,
				)
			) {
				$notice_message = __(
					"Field mapping saved.",
					"integration-for-mailpoet-and-cf7",
				);
			} else {
				$notice_message = !empty($this->last_error_message)
					? $this->last_error_message
					: __(
						"Could not save mapping. Please try again.",
						"integration-for-mailpoet-and-cf7",
					);
				$notice_type = "error";
			}
		}

		$all_mappings = $this->get_saved_mappings();
		$all_list_mappings = $this->get_saved_list_mappings();
		$current_mapping = [];
		$current_list_ids = [];

		if (
			$selected_form_id > 0 &&
			isset($all_mappings[(string) $selected_form_id]) &&
			is_array($all_mappings[(string) $selected_form_id])
		) {
			$current_mapping = $all_mappings[(string) $selected_form_id];
		}
		if (
			$selected_form_id > 0 &&
			isset($all_list_mappings[(string) $selected_form_id]) &&
			is_array($all_list_mappings[(string) $selected_form_id])
		) {
			$current_list_ids = array_map(
				"intval",
				$all_list_mappings[(string) $selected_form_id],
			);
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e(
				"CF7 Integration",
				"integration-for-mailpoet-and-cf7",
			); ?></h1>
			<p><?php esc_html_e(
				"Select a Contact Form 7 form and map its fields to MailPoet subscriber fields.",
				"integration-for-mailpoet-and-cf7",
			); ?></p>

			<?php if (!empty($notice_message)): ?>
				<div class="notice <?php echo esc_attr(
					$notice_type,
				); ?> is-dismissible">
					<p><?php echo esc_html($notice_message); ?></p>
				</div>
			<?php endif; ?>

			<div class="ifmc-admin-layout">
				<div class="ifmc-admin-main">
					<?php if ($selected_form_id <= 0): ?>
						<?php $this->render_forms_overview_table($forms, $selected_form_id); ?>
					<?php endif; ?>

					<?php if (empty($forms)): ?>
						<div class="notice notice-warning">
							<p><?php esc_html_e(
								"No Contact Form 7 forms found.",
								"integration-for-mailpoet-and-cf7",
							); ?></p>
						</div>
					<?php elseif ($selected_form_id > 0): ?>
						<?php $back_to_forms_url = add_query_arg(
							[
								"page" => self::MENU_SLUG,
							],
							admin_url("admin.php"),
						); ?>
						<?php $selected_form_label = isset($forms[$selected_form_id])
							? $forms[$selected_form_id]
							: "#" . (string) $selected_form_id; ?>
						<h2>
							<?php echo esc_html(
								sprintf(
									/* translators: %s: Contact Form 7 form title or fallback form identifier. */
									__("Configure: %s", "integration-for-mailpoet-and-cf7"),
									$selected_form_label,
								),
							); ?>
						</h2>
						<p>
							<a class="button" href="<?php echo esc_url(
								$back_to_forms_url,
							); ?>">
								<?php esc_html_e("Back to Form List", "integration-for-mailpoet-and-cf7"); ?>
							</a>
						</p>
						<?php if (!$selected_form_has_single_consent_tag): ?>
							<div class="notice notice-warning">
								<p>
									<?php if ($selected_form_signup_consent_tag_count < 1): ?>
										<?php esc_html_e(
											"This form does not contain a [mailpoet_signup_consent] tag. Add that tag in Contact Form 7 before configuring MailPoet mapping.",
											"integration-for-mailpoet-and-cf7",
										); ?>
									<?php else: ?>
										<?php esc_html_e(
											"This form has multiple [mailpoet_signup_consent] tags. Keep only one tag before configuring MailPoet mapping.",
											"integration-for-mailpoet-and-cf7",
										); ?>
									<?php endif; ?>
								</p>
								<?php if (!empty($selected_form_edit_url)): ?>
									<p>
										<a class="button button-secondary" href="<?php echo esc_url(
											$selected_form_edit_url,
										); ?>">
											<?php esc_html_e(
												"Edit Form in Contact Form 7",
												"integration-for-mailpoet-and-cf7",
											); ?>
										</a>
									</p>
								<?php endif; ?>
							</div>
						<?php else: ?>
							<?php if (empty($cf7_fields)): ?>
								<div class="notice notice-warning">
									<p><?php esc_html_e(
										"No mappable fields were found in the selected form.",
										"integration-for-mailpoet-and-cf7",
									); ?></p>
								</div>
							<?php endif; ?>

							<form method="post">
								<?php wp_nonce_field(
									"integration_for_mailpoet_and_cf7_save_mapping",
									"integration_for_mailpoet_and_cf7_nonce",
								); ?>
								<input type="hidden" name="cf7_form_id" value="<?php echo esc_attr(
									$selected_form_id,
								); ?>" />

								<table class="form-table" role="presentation">
									<tbody>
										<tr>
											<th scope="row"><?php esc_html_e(
												"MailPoet Lists",
												"integration-for-mailpoet-and-cf7",
											); ?></th>
											<td>
												<?php if (empty($mailpoet_lists)): ?>
													<p><?php esc_html_e(
														"No MailPoet lists found. Create a list first in MailPoet.",
														"integration-for-mailpoet-and-cf7",
													); ?></p>
												<?php else: ?>
													<?php foreach ($mailpoet_lists as $list_id => $list_name): ?>
														<label style="display:block;margin-bottom:6px;">
															<input type="checkbox" name="mailpoet_lists[]" value="<?php echo esc_attr(
																$list_id,
															); ?>" <?php checked(
															 	in_array((int) $list_id, $current_list_ids, true),
															 ); ?> />
															<?php echo esc_html($list_name); ?>
														</label>
													<?php endforeach; ?>
												<?php endif; ?>
											</td>
										</tr>
									</tbody>
								</table>

								<table class="widefat striped">
									<thead>
										<tr>
											<th><?php esc_html_e(
												"MailPoet Field",
												"integration-for-mailpoet-and-cf7",
											); ?></th>
											<th><?php esc_html_e(
												"CF7 Field",
												"integration-for-mailpoet-and-cf7",
											); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach (
											$mailpoet_fields
											as $mailpoet_field_key => $mailpoet_field_label
										): ?>
											<tr>
												<td><strong><?php echo esc_html(
													$mailpoet_field_label,
												); ?></strong></td>
												<td>
													<select name="field_mapping[<?php echo esc_attr(
														$mailpoet_field_key,
													); ?>]">
														<option value=""><?php esc_html_e(
															"Not mapped",
															"integration-for-mailpoet-and-cf7",
														); ?></option>
														<?php foreach ($cf7_fields as $cf7_field_name => $cf7_field_label): ?>
															<option value="<?php echo esc_attr(
																$cf7_field_name,
															); ?>" <?php selected(
															 	isset($current_mapping[$mailpoet_field_key])
															 	? $current_mapping[$mailpoet_field_key]
															 	: "",
															 	$cf7_field_name,
															 ); ?>>
																<?php echo esc_html($cf7_field_label); ?>
															</option>
														<?php endforeach; ?>
													</select>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>

								<?php submit_button(
									__("Save Mapping", "integration-for-mailpoet-and-cf7"),
									"primary",
									"integration_for_mailpoet_and_cf7_save_mapping",
								); ?>
							</form>

							<?php $this->render_error_logs($selected_form_id); ?>
						<?php endif; ?>
					<?php else: ?>
						<p>
							<?php esc_html_e(
								"Select a form from the table above to configure integration.",
								"integration-for-mailpoet-and-cf7",
							); ?>
						</p>
					<?php endif; ?>
				</div>
				<aside class="ifmc-admin-sidebar">
					<?php $this->render_agency_sidebar(); ?>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the dokkho.dev agency services sidebar card.
	 *
	 * @since 1.0.5
	 */
	private function render_agency_sidebar()
	{
		$agency_url = $this->get_agency_url("admin-sidebar");
		?>
		<div class="ifmc-agency-card">
			<span class="ifmc-agency-badge"><?php esc_html_e(
				"Software & Web Agency",
				"integration-for-mailpoet-and-cf7",
			); ?></span>
			<h2><?php esc_html_e(
				"Need Custom Software, eCommerce, or AI Help?",
				"integration-for-mailpoet-and-cf7",
			); ?></h2>
			<p><?php esc_html_e(
				"Built by dokkho.dev — we build custom software, eCommerce platforms, POS systems, and AI integrations tailored to your business.",
				"integration-for-mailpoet-and-cf7",
			); ?></p>
			<ul class="ifmc-agency-list">
				<li><?php esc_html_e(
					"Custom software & web app development",
					"integration-for-mailpoet-and-cf7",
				); ?></li>
				<li><?php esc_html_e(
					"eCommerce, WooCommerce & POS systems",
					"integration-for-mailpoet-and-cf7",
				); ?></li>
				<li><?php esc_html_e(
					"AI integrations & workflow automation",
					"integration-for-mailpoet-and-cf7",
				); ?></li>
				<li><?php esc_html_e(
					"WordPress Website Development and maintenance",
					"integration-for-mailpoet-and-cf7",
				); ?></li>
			</ul>
			<a href="<?php echo esc_url(
				$agency_url,
			); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary ifmc-agency-cta">
				<?php esc_html_e(
					"Get in Touch with dokkho.dev",
					"integration-for-mailpoet-and-cf7",
				); ?>
			</a>
			<div class="ifmc-agency-footer">
				<?php
				printf(
					/* translators: %s: link to dokkho.dev */
					esc_html__(
						"Maintained by %s",
						"integration-for-mailpoet-and-cf7",
					),
					'<a href="' .
					esc_url($agency_url) .
					'" target="_blank" rel="noopener noreferrer">dokkho.dev</a>',
				);
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Get all available CF7 forms.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_cf7_forms()
	{
		$forms = get_posts([
			"post_type" => "wpcf7_contact_form",
			"post_status" => "publish",
			"posts_per_page" => -1,
			"orderby" => "title",
			"order" => "ASC",
		]);

		$form_options = [];
		foreach ($forms as $form) {
			$form_options[(int) $form->ID] = $form->post_title
				? $form->post_title
				: sprintf(
					/* translators: %d: Contact Form 7 form ID. */
					__("Form #%d", "integration-for-mailpoet-and-cf7"),
					(int) $form->ID,
				);
		}

		return $form_options;
	}

	/**
	 * Get the selected CF7 form ID from request.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private function get_selected_form_id()
	{
		if ($this->is_valid_save_mapping_request()) {
			$posted_form_id = filter_input(
				INPUT_POST,
				"cf7_form_id",
				FILTER_SANITIZE_NUMBER_INT,
			);

			return absint((string) $posted_form_id);
		}

		$requested_form_id = filter_input(
			INPUT_GET,
			"cf7_form_id",
			FILTER_SANITIZE_NUMBER_INT,
		);
		$requested_form_id = absint((string) $requested_form_id);
		if ($requested_form_id <= 0) {
			return 0;
		}

		$nonce = filter_input(INPUT_GET, "_wpnonce", FILTER_DEFAULT);
		$nonce = is_string($nonce) ? sanitize_text_field($nonce) : "";
		if (
			$nonce === "" ||
			!wp_verify_nonce(
				$nonce,
				$this->get_select_form_nonce_action($requested_form_id),
			)
		) {
			return 0;
		}

		return $requested_form_id;
	}

	/**
	 * Verify save request nonce from mapping form submission.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function is_valid_save_mapping_request()
	{
		$nonce = filter_input(
			INPUT_POST,
			"integration_for_mailpoet_and_cf7_nonce",
			FILTER_DEFAULT,
		);
		if (!is_string($nonce) || $nonce === "") {
			return false;
		}

		$form_id = filter_input(
			INPUT_POST,
			"cf7_form_id",
			FILTER_SANITIZE_NUMBER_INT,
		);
		if (absint((string) $form_id) <= 0) {
			return false;
		}

		return (bool) wp_verify_nonce(
			sanitize_text_field($nonce),
			"integration_for_mailpoet_and_cf7_save_mapping",
		);
	}

	/**
	 * Get available MailPoet fields for mapping.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_mailpoet_fields()
	{
		$field_definitions = $this->get_mailpoet_field_definitions();
		$fields = [];
		foreach ($field_definitions as $field_id => $field_definition) {
			if (
				!is_array($field_definition) ||
				empty($field_definition["label"])
			) {
				continue;
			}

			$field_label = (string) $field_definition["label"];
			if (!empty($field_definition["required"])) {
				$field_label .=
					" " . __(" (Required)", "integration-for-mailpoet-and-cf7");
			}

			$fields[$field_id] = $field_label;
		}

		$filtered_fields = apply_filters(
			"integration_for_mailpoet_and_cf7_mailpoet_fields",
			$fields,
		);

		return is_array($filtered_fields) ? $filtered_fields : $fields;
	}

	/**
	 * Get available MailPoet field definitions.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_mailpoet_field_definitions()
	{
		$fields = [];

		if (class_exists("\\MailPoet\\API\\API")) {
			try {
				$api = API::MP("v1");
				$subscriber_fields = $api->getSubscriberFields();
				if (is_array($subscriber_fields)) {
					foreach ($subscriber_fields as $subscriber_field) {
						if (
							!is_array($subscriber_field) ||
							empty($subscriber_field["id"]) ||
							empty($subscriber_field["name"])
						) {
							continue;
						}

						$field_id = sanitize_key(
							(string) $subscriber_field["id"],
						);
						if ($field_id === "") {
							continue;
						}

						$field_label = sanitize_text_field(
							(string) $subscriber_field["name"],
						);
						$is_required = !empty(
							$subscriber_field["params"]["required"]
						);

						$fields[$field_id] = [
							"label" => $field_label,
							"required" => (bool) $is_required,
						];
					}
				}
			} catch (Exception $e) {
				$fields = [];
			}
		}

		if (empty($fields)) {
			$fields = [
				"email" => [
					"label" => __("Email", "integration-for-mailpoet-and-cf7"),
					"required" => true,
				],
				"first_name" => [
					"label" => __(
						"First Name",
						"integration-for-mailpoet-and-cf7",
					),
					"required" => false,
				],
				"last_name" => [
					"label" => __(
						"Last Name",
						"integration-for-mailpoet-and-cf7",
					),
					"required" => false,
				],
			];
		}

		return $fields;
	}

	/**
	 * Get available MailPoet lists.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_mailpoet_lists()
	{
		if (!class_exists("\\MailPoet\\API\\API")) {
			return [];
		}

		try {
			$api = API::MP("v1");
			$lists = $api->getLists();
		} catch (Exception $e) {
			return [];
		}

		if (!is_array($lists)) {
			return [];
		}

		$list_options = [];
		foreach ($lists as $list) {
			if (
				!is_array($list) ||
				empty($list["id"]) ||
				empty($list["name"])
			) {
				continue;
			}

			if (
				isset($list["type"]) &&
				$list["type"] !== "default" &&
				!apply_filters(
					"integration_for_mailpoet_and_cf7_allow_non_default_lists",
					false,
					$list,
				)
			) {
				continue;
			}

			$list_id = absint($list["id"]);
			if ($list_id <= 0) {
				continue;
			}

			$list_options[$list_id] = wp_strip_all_tags((string) $list["name"]);
		}

		return $list_options;
	}

	/**
	 * Get mappable fields from a CF7 form.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_cf7_form_fields($form_id)
	{
		$tags = $this->get_cf7_form_tags($form_id);
		$fields = [];

		foreach ($tags as $tag) {
			$field_name = $this->extract_cf7_tag_name($tag);
			$field_type = $this->extract_cf7_tag_type($tag);

			$field_name = sanitize_text_field((string) $field_name);
			if (empty($field_name) || isset($fields[$field_name])) {
				continue;
			}

			$field_label = $field_name;
			if ($field_type === "email") {
				$field_label .=
					" " . __("(email)", "integration-for-mailpoet-and-cf7");
			}

			$fields[$field_name] = $field_label;
		}

		return $fields;
	}

	/**
	 * Extract tag name from CF7 form tag.
	 *
	 * @param mixed $tag CF7 form tag.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function extract_cf7_tag_name($tag)
	{
		if (is_object($tag) && !empty($tag->name)) {
			return (string) $tag->name;
		}

		if (is_array($tag) && !empty($tag["name"])) {
			return (string) $tag["name"];
		}

		return "";
	}

	/**
	 * Count MailPoet signup consent tags in a CF7 form.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private function get_signup_consent_tag_count($form_id)
	{
		$form_id = absint($form_id);
		if ($form_id <= 0) {
			return 0;
		}

		$tags = $this->get_cf7_form_tags($form_id);
		$count = 0;
		foreach ($tags as $tag) {
			if (
				$this->extract_cf7_tag_type($tag) === "mailpoet_signup_consent"
			) {
				$count++;
			}
		}

		if ($count > 0) {
			return $count;
		}

		$form_post = get_post($form_id);
		if (
			is_object($form_post) &&
			isset($form_post->post_content) &&
			is_string($form_post->post_content)
		) {
			$matches = [];
			$matched = preg_match_all(
				"/\\[mailpoet_signup_consent\\*?(?:\\s|\\])/i",
				$form_post->post_content,
				$matches,
			);
			if (is_int($matched) && $matched > 0) {
				return $matched;
			}
		}

		return 0;
	}

	/**
	 * Get Contact Form 7 edit URL for a form.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function get_cf7_form_edit_url($form_id)
	{
		$form_id = absint($form_id);
		if ($form_id <= 0) {
			return "";
		}

		return add_query_arg(
			[
				"page" => "wpcf7",
				"post" => $form_id,
				"action" => "edit",
			],
			admin_url("admin.php"),
		);
	}

	/**
	 * Save mapping for a single form.
	 *
	 * @param int $form_id CF7 form ID.
	 * @param array $mailpoet_fields Allowed MailPoet fields.
	 * @param array $cf7_fields Allowed CF7 fields.
	 * @param array $mailpoet_lists Allowed MailPoet lists.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function save_mapping(
		$form_id,
		$mailpoet_fields,
		$cf7_fields,
		$mailpoet_lists,
	) {
		if (!$this->is_valid_save_mapping_request()) {
			return false;
		}

		$submitted_mapping = filter_input(
			INPUT_POST,
			"field_mapping",
			FILTER_DEFAULT,
			FILTER_REQUIRE_ARRAY,
		);
		if (!is_array($submitted_mapping)) {
			$submitted_mapping = [];
		}

		$mailpoet_field_keys = array_fill_keys(
			array_keys($mailpoet_fields),
			true,
		);
		$cf7_field_keys = array_fill_keys(array_keys($cf7_fields), true);
		$sanitized_mapping = [];

		foreach ($submitted_mapping as $mailpoet_field => $cf7_field) {
			$mailpoet_field = sanitize_key($mailpoet_field);
			$cf7_field = sanitize_text_field((string) $cf7_field);

			if (
				isset($mailpoet_field_keys[$mailpoet_field]) &&
				isset($cf7_field_keys[$cf7_field])
			) {
				$sanitized_mapping[$mailpoet_field] = $cf7_field;
			}
		}

		$mailpoet_field_definitions = $this->get_mailpoet_field_definitions();
		$required_field_ids = [];
		$missing_required_labels = [];
		foreach (
			$mailpoet_field_definitions
			as $field_id => $field_definition
		) {
			if (empty($field_definition["required"])) {
				continue;
			}
			$required_field_ids[] = $field_id;
			if (
				!isset($sanitized_mapping[$field_id]) ||
				$sanitized_mapping[$field_id] === ""
			) {
				$missing_required_labels[] = isset($field_definition["label"])
					? $field_definition["label"]
					: $field_id;
			}
		}

		if (!empty($missing_required_labels)) {
			$this->last_error_message = sprintf(
				/* translators: %s: comma-separated required fields */
				__(
					"Please map all required MailPoet fields: %s.",
					"integration-for-mailpoet-and-cf7",
				),
				implode(", ", $missing_required_labels),
			);

			return false;
		}

		if (
			in_array("email", $required_field_ids, true) &&
			(empty($sanitized_mapping["email"]) ||
				!is_string($sanitized_mapping["email"]))
		) {
			$this->last_error_message = __(
				"MailPoet Email is required and must be mapped to a CF7 email field.",
				"integration-for-mailpoet-and-cf7",
			);

			return false;
		}

		if (!empty($sanitized_mapping["email"])) {
			$cf7_email_field_names = $this->get_cf7_email_field_names($form_id);
			if (empty($cf7_email_field_names)) {
				$this->last_error_message = __(
					"This CF7 form has no email field tag. Add an [email] or [email*] field and map MailPoet Email to it.",
					"integration-for-mailpoet-and-cf7",
				);

				return false;
			}

			if (
				!in_array(
					$sanitized_mapping["email"],
					$cf7_email_field_names,
					true,
				)
			) {
				$this->last_error_message = __(
					"MailPoet Email must be mapped to a CF7 email-type field.",
					"integration-for-mailpoet-and-cf7",
				);

				return false;
			}
		}

		$submitted_lists = filter_input(
			INPUT_POST,
			"mailpoet_lists",
			FILTER_DEFAULT,
			FILTER_REQUIRE_ARRAY,
		);
		if (!is_array($submitted_lists)) {
			$submitted_lists = [];
		}

		$allowed_list_ids = array_fill_keys(
			array_map("intval", array_keys($mailpoet_lists)),
			true,
		);
		$sanitized_list_ids = [];
		foreach ($submitted_lists as $list_id) {
			$list_id = absint($list_id);
			if ($list_id > 0 && isset($allowed_list_ids[$list_id])) {
				$sanitized_list_ids[] = $list_id;
			}
		}
		$sanitized_list_ids = array_values(array_unique($sanitized_list_ids));

		if (!class_exists("Integration_For_MailPoet_And_CF7_Config_Store")) {
			$this->last_error_message = __(
				"Configuration store is not available.",
				"integration-for-mailpoet-and-cf7",
			);

			return false;
		}

		$saved = Integration_For_MailPoet_And_CF7_Config_Store::save_form_config(
			$form_id,
			$sanitized_mapping,
			$sanitized_list_ids,
		);
		if (!$saved) {
			$this->last_error_message = __(
				"Could not persist form configuration in database table.",
				"integration-for-mailpoet-and-cf7",
			);
		}

		return $saved;
	}

	/**
	 * Get CF7 field names that are email-type tags.
	 *
	 * @param int $form_id CF7 form ID.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_cf7_email_field_names($form_id)
	{
		$tags = $this->get_cf7_form_tags($form_id);
		$email_fields = [];

		foreach ($tags as $tag) {
			$field_name = $this->extract_cf7_tag_name($tag);
			$field_type = $this->extract_cf7_tag_type($tag);

			$field_name = sanitize_text_field((string) $field_name);
			if (empty($field_name) || $field_type !== "email") {
				continue;
			}

			if (!in_array($field_name, $email_fields, true)) {
				$email_fields[] = $field_name;
			}
		}

		return $email_fields;
	}

	/**
	 * Return all saved mappings.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_saved_mappings()
	{
		if (!class_exists("Integration_For_MailPoet_And_CF7_Config_Store")) {
			return [];
		}

		$mappings = Integration_For_MailPoet_And_CF7_Config_Store::get_all_field_mappings();

		return is_array($mappings) ? $mappings : [];
	}

	/**
	 * Return all saved list mappings.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_saved_list_mappings()
	{
		if (!class_exists("Integration_For_MailPoet_And_CF7_Config_Store")) {
			return [];
		}

		$mappings = Integration_For_MailPoet_And_CF7_Config_Store::get_all_list_mappings();

		return is_array($mappings) ? $mappings : [];
	}

	/**
	 * Render forms overview table with integration status.
	 *
	 * @param array $forms CF7 forms.
	 * @param int $selected_form_id Selected form ID.
	 *
	 * @since 1.0.0
	 */
	private function render_forms_overview_table($forms, $selected_form_id)
	{
		if (empty($forms)) {
			return;
		} ?>
		<h2><?php esc_html_e(
			"CF7 Forms",
			"integration-for-mailpoet-and-cf7",
		); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e(
						"Form",
						"integration-for-mailpoet-and-cf7",
					); ?></th>
					<th><?php esc_html_e(
						"Action",
						"integration-for-mailpoet-and-cf7",
					); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($forms as $form_id => $form_title): ?>
					<?php
					$signup_consent_tag_count = $this->get_signup_consent_tag_count(
						(int) $form_id,
					);
					$can_configure = $signup_consent_tag_count === 1;
					$configure_url = add_query_arg(
						[
							"page" => self::MENU_SLUG,
							"cf7_form_id" => (int) $form_id,
						],
						admin_url("admin.php"),
					);
					$configure_url = wp_nonce_url(
						$configure_url,
						$this->get_select_form_nonce_action((int) $form_id),
					);
					$edit_form_url = $this->get_cf7_form_edit_url((int) $form_id);
					?>
					<tr>
						<td>
							<?php echo esc_html($form_title); ?>
							<code>#<?php echo esc_html((string) $form_id); ?></code>
						</td>
						<td>
							<?php if ($can_configure): ?>
								<a class="button <?php echo esc_attr(
									(int) $selected_form_id === (int) $form_id
									? "button-primary"
									: "",
								); ?>" href="<?php echo esc_url(
								 	$configure_url,
								 ); ?>">
									<?php echo esc_html(
										(int) $selected_form_id === (int) $form_id
										? __("Editing", "integration-for-mailpoet-and-cf7")
										: __("Configure", "integration-for-mailpoet-and-cf7"),
									); ?>
								</a>
							<?php else: ?>
								<button type="button" class="button" disabled="disabled">
									<?php esc_html_e("Configure", "integration-for-mailpoet-and-cf7"); ?>
								</button>
								<p class="description">
									<?php if ($signup_consent_tag_count < 1): ?>
										<?php esc_html_e(
											"Add a [mailpoet_signup_consent] tag to this form first.",
											"integration-for-mailpoet-and-cf7",
										); ?>
									<?php else: ?>
										<?php esc_html_e(
											"Only one [mailpoet_signup_consent] tag is allowed. Remove extra consent tags.",
											"integration-for-mailpoet-and-cf7",
										); ?>
									<?php endif; ?>
									<?php if (!empty($edit_form_url)): ?>
										<a href="<?php echo esc_url(
											$edit_form_url,
										); ?>">
											<?php esc_html_e("Edit Form", "integration-for-mailpoet-and-cf7"); ?>
										</a>
									<?php endif; ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render recent error logs for the selected form.
	 *
	 * @param int $selected_form_id Selected CF7 form ID.
	 *
	 * @since 1.0.0
	 */
	private function render_error_logs($selected_form_id)
	{
		if (!class_exists("Integration_For_MailPoet_And_CF7_Sync_Log_Store")) {
			return;
		}

		$logs = Integration_For_MailPoet_And_CF7_Sync_Log_Store::get_logs_by_form(
			(int) $selected_form_id,
			10,
		);

		$non_error_statuses = apply_filters(
			"integration_for_mailpoet_and_cf7_non_error_statuses",
			["synced"],
		);
		if (!is_array($non_error_statuses)) {
			$non_error_statuses = ["synced"];
		}
		$non_error_statuses = array_map("sanitize_key", $non_error_statuses);

		$logs = array_values(
			array_filter($logs, function ($log) use ($non_error_statuses) {
				if (!is_array($log)) {
					return false;
				}

				$status = isset($log["status"])
					? sanitize_key((string) $log["status"])
					: "";

				if ($status === "") {
					return false;
				}

				return !in_array($status, $non_error_statuses, true);
			}),
		);

		if (empty($logs)) {
			return;
		}
		?>
		<h2><?php esc_html_e(
			"Last Error Logs",
			"integration-for-mailpoet-and-cf7",
		); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e(
						"Time",
						"integration-for-mailpoet-and-cf7",
					); ?></th>
					<th><?php esc_html_e(
						"Status",
						"integration-for-mailpoet-and-cf7",
					); ?></th>
					<th><?php esc_html_e(
						"Details",
						"integration-for-mailpoet-and-cf7",
					); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($logs as $log): ?>
					<tr>
						<td><?php echo esc_html(
							isset($log["time"]) ? $log["time"] : "",
						); ?></td>
						<td><?php echo esc_html(
							isset($log["status"]) ? $log["status"] : "",
						); ?></td>
						<td><?php echo esc_html(
							isset($log["message"]) ? $log["message"] : "",
						); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="ifmc-error-help">
			<?php
			printf(
				/* translators: %s: link to dokkho.dev */
				esc_html__(
					"Need help troubleshooting or building a custom sync workflow? Contact %s.",
					"integration-for-mailpoet-and-cf7",
				),
				'<a href="' .
				esc_url($this->get_agency_url("error-logs")) .
				'" target="_blank" rel="noopener noreferrer">dokkho.dev</a>',
			);
			?>
		</p>
		<?php
	}
}
