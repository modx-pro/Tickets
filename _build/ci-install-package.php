<?php

/**
 * Builds the transport package against a CLI-installed MODX 2 tree
 * and auto-installs it (PKG_AUTO_INSTALL=true in build.config.php).
 * Used by .github/workflows/tests.yml so the workflow has no inline php -r.
 * Mirrors _build/ci-install-package.php in modx-pro/pdoTools3.
 */
$workspace = getenv('GITHUB_WORKSPACE');
if ($workspace === false || $workspace === '') {
    fwrite(STDERR, "GITHUB_WORKSPACE is not set\n");
    exit(1);
}

$_SERVER['MODX_BASE_PATH'] = rtrim($workspace, '/') . '/modx/';
require $workspace . '/_build/build.transport.php';
