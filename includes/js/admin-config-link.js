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

    var insertionPoint = heading.nextElementSibling;
    while (
        insertionPoint &&
        (!insertionPoint.classList ||
            !insertionPoint.classList.contains("page-title-action"))
        ) {
        insertionPoint = insertionPoint.nextElementSibling;
    }

    if (insertionPoint && insertionPoint.parentNode) {
        insertionPoint.parentNode.insertBefore(
            link,
            insertionPoint.nextSibling
        );
        return;
    }

    heading.parentNode.insertBefore(link, heading.nextSibling);
})();
