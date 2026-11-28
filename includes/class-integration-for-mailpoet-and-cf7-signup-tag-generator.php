<?php

/**
 * Contact Form 7 tag generator for MailPoet signup consent checkbox.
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
 * Registers a CF7 form-tag generator for privacy-policy consent.
 *
 * @since      1.0.0
 * @package    Integration_For_MailPoet_And_CF7
 * @subpackage Integration_For_MailPoet_And_CF7/includes
 * @author     Md Monirul Alom <monirulalom@gmail.com>
 */
class Integration_For_MailPoet_And_CF7_Signup_Tag_Generator {
	/**
	 * Register generator in the CF7 form editor.
	 *
	 * @since 1.0.0
	 */
	public function register() {
		if ( ! class_exists( "WPCF7_TagGenerator" ) ) {
			return;
		}

		$tag_generator = WPCF7_TagGenerator::get_instance();
		$tag_generator->add(
			"integration_mailpoet_signup",
			__( "MailPoet signup checkbox", "integration-for-mailpoet-and-cf7" ),
			[ $this, "render" ],
			[ "version" => "2" ],
		);
	}

	/**
	 * Register custom CF7 form-tags for MailPoet consent.
	 *
	 * @since 1.0.0
	 */
	public function register_form_tag() {
		if ( ! function_exists( "wpcf7_add_form_tag" ) ) {
			return;
		}

		wpcf7_add_form_tag(
			[ "mailpoet_signup_consent", "mailpoet_signup_consent*" ],
			[ $this, "render_form_tag" ],
			[
				"name-attr"         => true,
				"selectable-values" => true,
			],
		);
	}

	/**
	 * Render custom MailPoet consent form-tag.
	 *
	 * @param WPCF7_FormTag $tag Parsed form-tag.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function render_form_tag( $tag ) {
		if ( empty( $tag->name ) ) {
			return "";
		}

		$validation_error = function_exists( "wpcf7_get_validation_error" )
			? wpcf7_get_validation_error( $tag->name )
			: "";
		$class            = function_exists( "wpcf7_form_controls_class" )
			? wpcf7_form_controls_class( $tag->type )
			: "wpcf7-form-control";

		if ( $validation_error ) {
			$class .= " wpcf7-not-valid";
		}

		$atts       = [ "class" => trim( $class ) ];
		$input_atts = [
			"type"     => "checkbox",
			"name"     => $tag->name,
			"value"    => "1",
			"tabindex" => $tag->get_option( "tabindex", "signed_int", true ),
			"checked"  => $tag->has_option( "default:on" ),
			"class"    => $tag->get_class_option()
				? $tag->get_class_option()
				: null,
			"id"       => $tag->get_id_option(),
		];

		if ( $validation_error ) {
			$input_atts["aria-invalid"] = "true";
			if ( function_exists( "wpcf7_get_validation_error_reference" ) ) {
				$input_atts["aria-describedby"] = wpcf7_get_validation_error_reference( $tag->name );
			}
		} else {
			$input_atts["aria-invalid"] = "false";
		}

		$item_atts = function_exists( "wpcf7_format_atts" )
			? wpcf7_format_atts( $input_atts )
			: "";
		$content   = empty( $tag->content )
			? (string) reset( $tag->values )
			: (string) $tag->content;
		$content   = trim( $content );
		$content   = wp_kses( $content, $this->get_allowed_label_html() );

		if ( $content !== "" ) {
			if ( $tag->has_option( "label_first" ) ) {
				$item = sprintf(
					'<span class="wpcf7-list-item-label">%2$s</span><input %1$s />',
					$item_atts,
					$content,
				);
			} else {
				$item = sprintf(
					'<input %1$s /><span class="wpcf7-list-item-label">%2$s</span>',
					$item_atts,
					$content,
				);
			}

			$item = sprintf(
				'<span class="wpcf7-list-item"><label>%s</label></span>',
				$item,
			);
		} else {
			$item = sprintf(
				'<span class="wpcf7-list-item"><input %s /></span>',
				$item_atts,
			);
		}

		return sprintf(
			'<span class="wpcf7-form-control-wrap" data-name="%1$s"><span %2$s>%3$s</span>%4$s</span>',
			esc_attr( $tag->name ),
			function_exists( "wpcf7_format_atts" )
				? wpcf7_format_atts( $atts )
				: "",
			$item,
			$validation_error,
		);
	}

	/**
	 * Allowed HTML tags for checkbox label content.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_allowed_label_html() {
		return [
			"a"      => [
				"href"   => true,
				"target" => true,
				"rel"    => true,
				"class"  => true,
			],
			"strong" => [],
			"em"     => [],
			"span"   => [
				"class" => true,
			],
			"br"     => [],
		];
	}

	/**
	 * Validate custom MailPoet consent tag when required variant is used.
	 *
	 * Plain `mailpoet_signup_consent` is optional.
	 * `mailpoet_signup_consent*` is required.
	 *
	 * @param WPCF7_Validation $result Validation result.
	 * @param WPCF7_FormTag $tag Parsed form-tag.
	 *
	 * @return WPCF7_Validation
	 * @since 1.0.0
	 */
	public function validate_form_tag( $result, $tag ) {
		$signup_consent_tag_count = $this->get_signup_consent_tag_count();
		if ( $signup_consent_tag_count > 1 ) {
			$result->invalidate(
				$tag,
				__(
					"Only one [mailpoet_signup_consent] tag is allowed in a form.",
					"integration-for-mailpoet-and-cf7",
				),
			);

			return $result;
		}

		$is_required = method_exists( $tag, "is_required" )
			? (bool) $tag->is_required()
			: substr( (string) $tag->type, - 1 ) === "*";

		if (
			empty( $tag->name ) ||
			! $is_required ||
			$tag->has_option( "optional" )
		) {
			return $result;
		}

		$value = function_exists( "wpcf7_superglobal_post" )
			? wpcf7_superglobal_post( $tag->name )
			: null;
		if ( $value ) {
			return $result;
		}

		$message = function_exists( "wpcf7_get_message" )
			? wpcf7_get_message( "accept_terms" )
			: __(
				"You must agree before submitting.",
				"integration-for-mailpoet-and-cf7",
			);
		$result->invalidate( $tag, $message );

		return $result;
	}

	/**
	 * Count MailPoet signup consent tags in the current CF7 form.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private function get_signup_consent_tag_count() {
		$contact_form = $this->resolve_current_contact_form();
		if ( ! $contact_form || ! method_exists( $contact_form, "scan_form_tags" ) ) {
			return 0;
		}

		$tags = $contact_form->scan_form_tags();
		if ( ! is_array( $tags ) ) {
			return 0;
		}

		$count = 0;
		foreach ( $tags as $tag ) {
			if (
				$this->extract_cf7_tag_type( $tag ) === "mailpoet_signup_consent"
			) {
				$count ++;
			}
		}

		return $count;
	}

	/**
	 * Resolve the current CF7 contact form during validation.
	 *
	 * @return mixed|null
	 * @since 1.0.0
	 */
	private function resolve_current_contact_form() {
		if (
			class_exists( "WPCF7_ContactForm" ) &&
			method_exists( "WPCF7_ContactForm", "get_current" )
		) {
			$contact_form = WPCF7_ContactForm::get_current();
			if ( is_object( $contact_form ) ) {
				return $contact_form;
			}
		}

		if (
			class_exists( "WPCF7_Submission" ) &&
			method_exists( "WPCF7_Submission", "get_instance" )
		) {
			$submission = WPCF7_Submission::get_instance();
			if (
				$submission &&
				is_object( $submission ) &&
				method_exists( $submission, "get_contact_form" )
			) {
				$contact_form = $submission->get_contact_form();
				if ( is_object( $contact_form ) ) {
					return $contact_form;
				}
			}
		}

		$form_id = 0;
		if ( function_exists( "wpcf7_superglobal_post" ) ) {
			$form_id = absint( wpcf7_superglobal_post( "_wpcf7" ) );
		} else {
			$submitted_form_id = filter_input(
				INPUT_POST,
				"_wpcf7",
				FILTER_SANITIZE_NUMBER_INT,
			);
			$form_id           = absint( (string) $submitted_form_id );
		}

		if (
			$form_id > 0 &&
			class_exists( "WPCF7_ContactForm" ) &&
			method_exists( "WPCF7_ContactForm", "get_instance" )
		) {
			$contact_form = WPCF7_ContactForm::get_instance( $form_id );
			if ( is_object( $contact_form ) ) {
				return $contact_form;
			}
		}

		return null;
	}

	/**
	 * Extract normalized CF7 tag type.
	 *
	 * @param mixed $tag CF7 form tag.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function extract_cf7_tag_type( $tag ) {
		$tag_type = "";

		if ( is_object( $tag ) ) {
			if ( ! empty( $tag->basetype ) ) {
				$tag_type = (string) $tag->basetype;
			} elseif ( ! empty( $tag->type ) ) {
				$tag_type = (string) $tag->type;
			}
		} elseif ( is_array( $tag ) ) {
			if ( ! empty( $tag["basetype"] ) ) {
				$tag_type = (string) $tag["basetype"];
			} elseif ( ! empty( $tag["type"] ) ) {
				$tag_type = (string) $tag["type"];
			}
		}

		$tag_type = strtolower( $tag_type );
		$tag_type = rtrim( $tag_type, "*" );

		return sanitize_key( $tag_type );
	}

	/**
	 * Validate form structure: only one MailPoet signup consent tag is allowed.
	 *
	 * @param WPCF7_Validation $result Validation result.
	 * @param array $tags All parsed form tags.
	 *
	 * @return WPCF7_Validation
	 * @since 1.0.0
	 */
	public function validate_form_tag_uniqueness( $result, $tags ) {
		$signup_consent_tag_count = $this->count_signup_consent_tags( $tags );
		if ( $signup_consent_tag_count <= 1 ) {
			return $result;
		}

		$target_tag = $this->find_first_signup_consent_tag( $tags );
		if ( ! $target_tag ) {
			return $result;
		}

		$result->invalidate(
			$target_tag,
			__(
				"Only one [mailpoet_signup_consent] tag is allowed in a form.",
				"integration-for-mailpoet-and-cf7",
			),
		);

		return $result;
	}

	/**
	 * Count MailPoet signup consent tags from parsed form tags.
	 *
	 * @param array $tags Parsed CF7 form tags.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private function count_signup_consent_tags( $tags ) {
		if ( ! is_array( $tags ) || empty( $tags ) ) {
			return 0;
		}

		$count = 0;
		foreach ( $tags as $tag ) {
			if (
				$this->extract_cf7_tag_type( $tag ) === "mailpoet_signup_consent"
			) {
				$count ++;
			}
		}

		return $count;
	}

	/**
	 * Find the first MailPoet signup consent tag from parsed tags.
	 *
	 * @param array $tags Parsed CF7 form tags.
	 *
	 * @return mixed|null
	 * @since 1.0.0
	 */
	private function find_first_signup_consent_tag( $tags ) {
		if ( ! is_array( $tags ) || empty( $tags ) ) {
			return null;
		}

		foreach ( $tags as $tag ) {
			if (
				$this->extract_cf7_tag_type( $tag ) === "mailpoet_signup_consent"
			) {
				return $tag;
			}
		}

		return null;
	}

	/**
	 * Register custom config-validator error code.
	 *
	 * @param array $error_codes Existing error codes.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public function register_config_validator_error_code(
		$error_codes,
		$contact_form = null,
	) {
		if ( ! is_array( $error_codes ) ) {
			$error_codes = [];
		}

		$error_code = "multiple_mailpoet_signup_consent_tags";
		if ( ! in_array( $error_code, $error_codes, true ) ) {
			$error_codes[] = $error_code;
		}

		return $error_codes;
	}

	/**
	 * Validate config structure and report duplicate signup consent tags.
	 *
	 * @param mixed $validator CF7 config validator instance.
	 *
	 * @since 1.0.0
	 */
	public function validate_config_structure( $validator ) {
		if (
			! is_object( $validator ) ||
			! method_exists( $validator, "contact_form" ) ||
			! method_exists( $validator, "add_error" ) ||
			! method_exists( $validator, "remove_error" )
		) {
			return;
		}

		$contact_form = $validator->contact_form();
		if (
			! is_object( $contact_form ) ||
			! method_exists( $contact_form, "prop" )
		) {
			return;
		}

		$form_template            = $contact_form->prop( "form" );
		$signup_consent_tag_count = $this->count_signup_consent_tags_in_template(
			is_string( $form_template ) ? $form_template : "",
		);

		$section    = "form.body";
		$error_code = "multiple_mailpoet_signup_consent_tags";

		if ( $signup_consent_tag_count > 1 ) {
			$validator->add_error( $section, $error_code, [
				"message" => __(
					"Only one [mailpoet_signup_consent] tag is allowed in a form.",
					"integration-for-mailpoet-and-cf7",
				),
				"link"    => "",
			] );

			return;
		}

		$validator->remove_error( $section, $error_code );
	}

	/**
	 * Count MailPoet signup consent tags in raw form-template markup.
	 *
	 * @param string $form_template CF7 form template.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private function count_signup_consent_tags_in_template( $form_template ) {
		$form_template = (string) $form_template;
		if ( $form_template === "" ) {
			return 0;
		}

		if ( class_exists( "WPCF7_FormTagsManager" ) ) {
			$manager = WPCF7_FormTagsManager::get_instance();
			if ( is_object( $manager ) && method_exists( $manager, "scan" ) ) {
				return $this->count_signup_consent_tags(
					$manager->scan( $form_template ),
				);
			}
		}

		$matches = [];
		$matched = preg_match_all(
			"/\\[mailpoet_signup_consent\\*?(?=\\s|\\])/i",
			$form_template,
			$matches,
		);

		return is_int( $matched ) && $matched > 0 ? $matched : 0;
	}

	/**
	 * Enqueue helper JavaScript for the signup tag generator panel.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( $hook_suffix !== "toplevel_page_wpcf7" ) {
			return;
		}

		wp_enqueue_script(
			"integration-for-mailpoet-and-cf7-signup-tag-generator",
			plugins_url(
				"includes/js/signup-tag-generator.js",
				dirname( __DIR__ ) . "/integration-for-mailpoet-and-cf7.php",
			),
			[ "wpcf7-admin" ],
			defined( "INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION" )
				? INTEGRATION_FOR_MAILPOET_AND_CF7_VERSION
				: "1.0.0",
			true,
		);
	}

	/**
	 * Render generator panel.
	 *
	 * @param WPCF7_ContactForm $contact_form Contact form instance.
	 * @param array $options Tag generator options.
	 *
	 * @since 1.0.0
	 */
	public function render( $contact_form, $options ) {
		if (
			! class_exists( "WPCF7_TagGeneratorGenerator" ) ||
			! class_exists( "WPCF7_HTMLFormatter" )
		) {
			return;
		}

		$tgg         = new WPCF7_TagGeneratorGenerator( $options["content"] );
		$formatter   = new WPCF7_HTMLFormatter();
		$privacy_url = $this->get_privacy_policy_url();
		if ( ! is_string( $privacy_url ) || $privacy_url === "" ) {
			$privacy_url = "#";
		}

		$default_prefix    = __(
			"Subscribe to newsletter, by signing up you agree to the",
			"integration-for-mailpoet-and-cf7",
		);
		$default_link_text = __(
			"Privacy Policy",
			"integration-for-mailpoet-and-cf7",
		);
		$default_condition = $this->build_condition_text(
			$default_prefix,
			$privacy_url,
			$default_link_text,
		);

		$formatter->append_start_tag( "header", [ "class" => "description-box" ] );
		$formatter->append_start_tag( "h3" );
		$formatter->append_preformatted(
			esc_html__(
				"MailPoet signup consent checkbox generator",
				"integration-for-mailpoet-and-cf7",
			),
		);
		$formatter->end_tag( "h3" );
		$formatter->append_start_tag( "p" );
		$formatter->append_preformatted(
			esc_html__(
				"Generates a required consent checkbox with a privacy policy link.",
				"integration-for-mailpoet-and-cf7",
			),
		);
		$formatter->end_tag( "p" );
		$formatter->end_tag( "header" );

		$formatter->append_start_tag( "div", [ "class" => "control-box" ] );
		$formatter->call_user_func( function () use (
			$tgg,
			$default_prefix,
			$default_link_text,
			$default_condition,
			$privacy_url,
		) {
			$tgg->print( "field_type", [
				"with_required"  => true,
				"select_options" => [
					"mailpoet_signup_consent" => __(
						"MailPoet signup consent",
						"integration-for-mailpoet-and-cf7",
					),
				],
			] ); ?>
            <fieldset>
                <legend><?php esc_html_e(
						"Field name",
						"integration-for-mailpoet-and-cf7",
					); ?></legend>
                <input
                        type="text"
                        data-tag-part="name"
                        pattern="[A-Za-z][A-Za-z0-9_\-]*"
                        value="mailpoet_signup_consent"
                />
            </fieldset>

            <fieldset>
                <legend><?php esc_html_e(
						"Consent text",
						"integration-for-mailpoet-and-cf7",
					); ?></legend>
                <input
                        type="text"
                        value="<?php echo esc_attr( $default_prefix ); ?>"
                        data-integration-role="consent-prefix"
                        data-integration-default="<?php echo esc_attr(
							$default_prefix,
						); ?>"
                />
            </fieldset>

            <fieldset>
                <legend><?php esc_html_e(
						"Privacy policy page",
						"integration-for-mailpoet-and-cf7",
					); ?></legend>
                <select data-integration-role="privacy-page">
                    <option value=""><?php esc_html_e(
							"Select a page",
							"integration-for-mailpoet-and-cf7",
						); ?></option>
					<?php foreach ( $this->get_page_options() as $page_option ): ?>
                        <option value="<?php echo esc_attr(
							$page_option["url"],
						); ?>" <?php selected(
							$privacy_url === $page_option["url"],
						); ?>>
							<?php echo esc_html( $page_option["title"] ); ?>
                        </option>
					<?php endforeach; ?>
                </select>
                <p class="description">
					<?php esc_html_e(
						"Or enter a custom privacy policy URL:",
						"integration-for-mailpoet-and-cf7",
					); ?>
                </p>
                <input
                        type="url"
                        value=""
                        placeholder="https://example.com/privacy-policy"
                        data-integration-role="privacy-url"
                />
            </fieldset>

            <fieldset>
                <legend><?php esc_html_e(
						"Privacy link text",
						"integration-for-mailpoet-and-cf7",
					); ?></legend>
                <input
                        type="text"
                        value="<?php echo esc_attr( $default_link_text ); ?>"
                        data-integration-role="privacy-link-text"
                        data-integration-default="<?php echo esc_attr(
							$default_link_text,
						); ?>"
                />
            </fieldset>

            <fieldset>
                <legend><?php esc_html_e(
						"Generated condition",
						"integration-for-mailpoet-and-cf7",
					); ?></legend>
                <textarea
                        readonly="readonly"
                        rows="3"
                        data-tag-part="content"
                        data-integration-role="consent-content"
                        data-integration-fallback-url="<?php echo esc_attr(
							$privacy_url,
						); ?>"
                ><?php echo esc_textarea( $default_condition ); ?></textarea>
            </fieldset>
			<?php $tgg->print( "class_attr" );
		} );
		$formatter->end_tag( "div" );

		$formatter->append_start_tag( "footer", [ "class" => "insert-box" ] );
		$formatter->call_user_func( function () use ( $tgg ) {
			$tgg->print( "insert_box_content" );
			$tgg->print( "mail_tag_tip" );
		} );
		$formatter->end_tag( "footer" );

		$formatter->print();
	}

	/**
	 * Get privacy policy URL with compatibility fallback for older WP.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function get_privacy_policy_url() {
		if ( function_exists( "wp_get_privacy_policy_url" ) ) {
			$url = wp_get_privacy_policy_url();
			if ( is_string( $url ) && $url !== "" ) {
				return $url;
			}
		}

		$privacy_page_id = (int) get_option( "wp_page_for_privacy_policy", 0 );
		if ( $privacy_page_id > 0 ) {
			$url = get_permalink( $privacy_page_id );
			if ( is_string( $url ) && $url !== "" ) {
				return $url;
			}
		}

		return "";
	}

	/**
	 * Build default consent condition text.
	 *
	 * @param string $prefix Leading consent text.
	 * @param string $privacy_url Privacy policy URL.
	 * @param string $link_text Link text.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function build_condition_text( $prefix, $privacy_url, $link_text ) {
		$prefix      = trim( (string) $prefix );
		$privacy_url = trim( (string) $privacy_url );
		$link_text   = trim( (string) $link_text );

		if ( $prefix === "" ) {
			$prefix = __(
				"Subscribe to newsletter, by signing up you agree to the",
				"integration-for-mailpoet-and-cf7",
			);
		}
		if ( $privacy_url === "" ) {
			$privacy_url = "#";
		}
		if ( $link_text === "" ) {
			$link_text = __(
				"Privacy Policy",
				"integration-for-mailpoet-and-cf7",
			);
		}

		return sprintf(
			'%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a>',
			$prefix,
			esc_url_raw( $privacy_url ),
			wp_strip_all_tags( $link_text ),
		);
	}

	/**
	 * Get public pages with permalinks for dropdown options.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private function get_page_options() {
		$pages = get_pages( [
			"sort_column" => "menu_order,post_title",
			"sort_order"  => "ASC",
			"post_status" => "publish",
		] );

		if ( ! is_array( $pages ) || empty( $pages ) ) {
			return [];
		}

		$options = [];
		foreach ( $pages as $page ) {
			if ( ! is_object( $page ) || empty( $page->ID ) ) {
				continue;
			}

			$url = get_permalink( (int) $page->ID );
			if ( ! is_string( $url ) || $url === "" ) {
				continue;
			}

			$options[] = [
				"title" => get_the_title( (int) $page->ID ),
				"url"   => $url,
			];
		}

		return $options;
	}
}
