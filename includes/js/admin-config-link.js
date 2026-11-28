(function () {
    var link = document.getElementById("integration-mailpoet-config-link");
    if (!link) {
        return;
    }

    var editorWrap = document.getElementById("wpcf7-contact-form-editor");
    if (!editorWrap) {
        return;
    }

    var heading = editorWrap.querySelector("h1.wp-heading-inline");
    if (!heading || !heading.parentNode) {
        return;
    }

    // Find the last .page-title-action sibling (excluding our own link) before the hr.wp-header-end.
    var allButtons = editorWrap.querySelectorAll("a.page-title-action, button.page-title-action");
    var lastButton = null;
    for (var i = 0; i < allButtons.length; i++) {
        if (allButtons[i] !== link) {
            lastButton = allButtons[i];
        }
    }

    // Clear any inline styles so WordPress CSS handles display/positioning naturally.
    link.style.cssText = "";

    if (lastButton && lastButton.parentNode) {
        // Clone a text-node space to match surrounding whitespace, then insert link.
        var space = document.createTextNode(" ");
        lastButton.parentNode.insertBefore(space, lastButton.nextSibling);
        lastButton.parentNode.insertBefore(link, space.nextSibling);
        return;
    }

    // Fallback: insert right after the h1 heading.
    var space = document.createTextNode(" ");
    heading.parentNode.insertBefore(space, heading.nextSibling);
    heading.parentNode.insertBefore(link, space.nextSibling);
})();
