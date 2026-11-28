(function () {
    function countSignupConsentTags(template) {
        if (!template) {
            return 0;
        }

        var matches = String(template).match(/\[mailpoet_signup_consent\*?(?=\s|\])/ig);
        return matches ? matches.length : 0;
    }

    function showEditorNotice(message) {
        var wrap = document.querySelector(".wrap");
        if (!wrap || !message) {
            return;
        }

        var existing = wrap.querySelector(".notice.integration-mailpoet-signup-constraint");
        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }

        var notice = document.createElement("div");
        notice.className = "notice notice-error integration-mailpoet-signup-constraint";

        var paragraph = document.createElement("p");
        paragraph.textContent = message;
        notice.appendChild(paragraph);

        var target = wrap.querySelector("h1");
        if (target && target.parentNode) {
            target.parentNode.insertBefore(notice, target.nextSibling);
        } else {
            wrap.insertBefore(notice, wrap.firstChild);
        }
    }

    document.addEventListener("submit", function (event) {
        var form = event.target;
        if (!form || form.id !== "wpcf7-admin-form-element") {
            return;
        }

        var formTemplateField = form.querySelector("textarea[name='wpcf7-form']");
        if (!formTemplateField) {
            return;
        }

        if (countSignupConsentTags(formTemplateField.value) <= 1) {
            return;
        }

        event.preventDefault();
        showEditorNotice("Only one [mailpoet_signup_consent] tag is allowed in a form.");
        window.scrollTo({top: 0, behavior: "smooth"});
    });

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;");
    }

    function escapeHtmlAttr(value) {
        return escapeHtml(value)
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }

    function buildConsentContent(panel) {
        if (!panel) {
            return;
        }

        var prefixInput = panel.querySelector("[data-integration-role='consent-prefix']");
        var pageSelect = panel.querySelector("[data-integration-role='privacy-page']");
        var urlInput = panel.querySelector("[data-integration-role='privacy-url']");
        var linkTextInput = panel.querySelector("[data-integration-role='privacy-link-text']");
        var contentInput = panel.querySelector("[data-integration-role='consent-content']");

        if (!prefixInput || !urlInput || !linkTextInput || !contentInput) {
            return;
        }

        var defaultPrefix = prefixInput.getAttribute("data-integration-default") || "Subscribe to newsletter, by signing up you agree to the";
        var defaultLinkText = linkTextInput.getAttribute("data-integration-default") || "Privacy Policy";
        var fallbackUrl = contentInput.getAttribute("data-integration-fallback-url") || "#";

        var prefix = prefixInput.value.trim() || defaultPrefix;
        var linkText = linkTextInput.value.trim() || defaultLinkText;
        var pageUrl = pageSelect && pageSelect.value ? pageSelect.value.trim() : "";
        var customUrl = urlInput.value ? urlInput.value.trim() : "";
        var targetUrl = customUrl || pageUrl || fallbackUrl || "#";

        contentInput.value = prefix
            + " <a href=\"" + escapeHtmlAttr(targetUrl)
            + "\" target=\"_blank\" rel=\"noopener noreferrer\">"
            + escapeHtml(linkText)
            + "</a>";
    }

    function resolvePanel(target) {
        if (!target || !target.closest) {
            return null;
        }

        return target.closest("form.tag-generator-panel[data-id='integration_mailpoet_signup']");
    }

    document.addEventListener("input", function (event) {
        var panel = resolvePanel(event.target);
        if (panel) {
            buildConsentContent(panel);
        }
    });

    document.addEventListener("change", function (event) {
        var panel = resolvePanel(event.target);
        if (panel) {
            buildConsentContent(panel);
        }
    });

    document.addEventListener("click", function (event) {
        var trigger = event.target && event.target.closest
            ? event.target.closest("[data-taggen='open-dialog'][data-target='tag-generator-panel-integration_mailpoet_signup']")
            : null;
        if (!trigger) {
            return;
        }

        window.setTimeout(function () {
            var panel = document.querySelector(
                "form.tag-generator-panel[data-id='integration_mailpoet_signup']"
            );
            buildConsentContent(panel);
        }, 0);
    });
})();
