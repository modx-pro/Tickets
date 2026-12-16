#!/usr/bin/env bash
# Mirrors .github/workflows/modx3.yml steps inside the local stand.
# Runs with the repo mounted at /work and MySQL reachable as $DB_HOST.
set -euo pipefail

WORKSPACE=/work
export GITHUB_WORKSPACE="${WORKSPACE}"
DB_HOST="${DB_HOST:-modx3tkt-mysql}"
export MODX_TEST_BASE="${WORKSPACE}/modx/"

cd "${WORKSPACE}/core/components/tickets"
if [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist
fi
cd "${WORKSPACE}"

if [ -n "${MODX_GIT_REF:-}" ]; then
    echo "== MODX from git ref ${MODX_GIT_REF} (source build) =="
    rm -rf "${WORKSPACE}/modx" "${WORKSPACE}/modx33src"
    git clone --depth 1 --branch "${MODX_GIT_REF}" https://github.com/modxcms/revolution.git "${WORKSPACE}/modx33src"
    (cd "${WORKSPACE}/modx33src" && composer install --no-interaction --prefer-dist)
    # Git checkouts ship without the built core transport package
    # the CLI installer unpacks; build it from source (empty DB is
    # fine, the builder constructs all objects itself).
    cp "${WORKSPACE}/modx33src/_build/build.config.sample.php" "${WORKSPACE}/modx33src/_build/build.config.php"
    sed -i "s|mysql:host=localhost;dbname=revo_test|mysql:host=${DB_HOST};dbname=modx|" "${WORKSPACE}/modx33src/_build/build.config.php"
    sed -i "s|define('XPDO_DB_USER', '');|define('XPDO_DB_USER', 'root');|" "${WORKSPACE}/modx33src/_build/build.config.php"
    sed -i "s|define('XPDO_DB_PASS', '');|define('XPDO_DB_PASS', 'root');|" "${WORKSPACE}/modx33src/_build/build.config.php"
    cp "${WORKSPACE}/modx33src/_build/build.properties.sample.php" "${WORKSPACE}/modx33src/_build/build.properties.php"
    (cd "${WORKSPACE}/modx33src" && php _build/transport.core.php wc && php _build/fixzip.php core/packages/core.transport.zip)
    test -f "${WORKSPACE}/modx33src/core/packages/core.transport.zip"
    mv "${WORKSPACE}/modx33src" "${WORKSPACE}/modx"
else
    echo "== Download MODX 3.2.4-pl (cached) =="
    mkdir -p "${WORKSPACE}/.local-ci-cache"
    ZIP="${WORKSPACE}/.local-ci-cache/modx-3.2.4-pl.zip"
    if [ ! -f "${ZIP}" ]; then
        if [ -f /tmp/modx3src/modx.zip ]; then
            cp /tmp/modx3src/modx.zip "${ZIP}"
        else
            curl -fsSL -o "${ZIP}" https://modx.s3.amazonaws.com/releases/3.2.4/modx-3.2.4-pl.zip
        fi
    fi
    echo "== Install MODX (CLI) on ${DB_HOST} =="
    rm -rf "${WORKSPACE}/modx"
    unzip -q "${ZIP}" -d "${WORKSPACE}/.local-ci-cache/unzip"
    mv "${WORKSPACE}/.local-ci-cache/unzip/modx-3.2.4-pl" "${WORKSPACE}/modx"
    rm -rf "${WORKSPACE}/.local-ci-cache/unzip"
fi

# Fresh database for the CLI installer (PDO: the mysql CLI insists
# on TLS with a self-signed chain against the stock mysql:8 image).
php -r '$pdo = new PDO("mysql:host=" . getenv("DB_HOST"), "root", "root");
$pdo->exec("DROP DATABASE IF EXISTS modx");
$pdo->exec("CREATE DATABASE modx");'

cat > "${WORKSPACE}/modx/setup/config.xml" <<XML
<modx>
  <database_type>mysql</database_type>
  <database_server>${DB_HOST}</database_server>
  <database>modx</database>
  <database_user>root</database_user>
  <database_password>root</database_password>
  <database_connection_charset>utf8mb4</database_connection_charset>
  <database_collation>utf8mb4_unicode_ci</database_collation>
  <table_prefix>modx_</table_prefix>
  <https_port>443</https_port>
  <http_host>localhost</http_host>
  <inplace>0</inplace>
  <unpacked>0</unpacked>
  <language>en</language>
  <cmsadmin>admin</cmsadmin>
  <cmspassword>AdminAdmin1</cmspassword>
  <cmsadminemail>admin@example.com</cmsadminemail>
  <core_path>${WORKSPACE}/modx/core/</core_path>
  <context_mgr_path>${WORKSPACE}/modx/manager/</context_mgr_path>
  <context_mgr_url>/manager/</context_mgr_url>
  <context_connectors_path>${WORKSPACE}/modx/connectors/</context_connectors_path>
  <context_connectors_url>/connectors/</context_connectors_url>
  <context_web_path>${WORKSPACE}/modx/</context_web_path>
  <context_web_url>/</context_web_url>
  <remove_setup_directory>0</remove_setup_directory>
</modx>
XML
sed -i 's/^[[:space:]]*//' "${WORKSPACE}/modx/setup/config.xml"
(cd "${WORKSPACE}/modx" && php setup/index.php --installmode=new --config="${WORKSPACE}/modx/setup/config.xml")
test -f "${WORKSPACE}/modx/core/config/config.inc.php"
test -f "${WORKSPACE}/modx/config.core.php"

echo "== pdoTools3 (source) =="
if [ ! -d "${WORKSPACE}/pdotools3-src" ]; then
    if [ -d /tmp/pdotools3-src ]; then
        cp -a /tmp/pdotools3-src "${WORKSPACE}/pdotools3-src"
    else
        git clone --depth 1 https://github.com/modx-pro/pdoTools3.git "${WORKSPACE}/pdotools3-src"
    fi
fi
(cd "${WORKSPACE}/pdotools3-src/core/components/pdotools" && composer install --no-interaction --prefer-dist)
if [ -n "${MODX_GIT_REF:-}" ]; then
    # MODX 3.x dev uses Flysystem 3 (directoryExists() in media
    # source moves); pdoTools3 bundles Flysystem 2.5 via its
    # modx/revolution 3.2.4 dev lock and that copy shadows the
    # core one. pdoTools3 itself never calls Flysystem, so drop
    # its bundled copies in the stand copy only (upstream issue:
    # pdoTools3 needs a Flysystem-3 release for MODX 3.3).
    rm -rf "${WORKSPACE}/pdotools3-src/core/components/pdotools/vendor/league/flysystem" \
        "${WORKSPACE}/pdotools3-src/core/components/pdotools/vendor/league/flysystem-local" \
        "${WORKSPACE}/pdotools3-src/core/components/pdotools/vendor/league/flysystem-ftp" \
        "${WORKSPACE}/pdotools3-src/core/components/pdotools/vendor/league/flysystem-aws-s3-v3" \
        "${WORKSPACE}/pdotools3-src/core/components/pdotools/vendor/league/flysystem-memory"
fi
sed -i "s/const PKG_AUTO_INSTALL = false;/const PKG_AUTO_INSTALL = true;/" "${WORKSPACE}/pdotools3-src/_build/build.config.php"
php -r '$_SERVER["MODX_BASE_PATH"] = "/work/modx/"; require "/work/pdotools3-src/_build/build.transport.php";'

echo "== Jevix (fix/modx3-support) =="
if [ ! -d "${WORKSPACE}/jevix-src" ]; then
    git clone --depth 1 --branch fix/modx3-support https://github.com/modx-pro/modx-jevix.git "${WORKSPACE}/jevix-src"
fi
php -r '$_SERVER["MODX_BASE_PATH"] = "/work/modx/"; require "/work/jevix-src/_build/build.transport.php";'

echo "== Build and install Tickets =="
php _build/ci-install-package.php

echo "== Verify install artifacts =="
php _build/ci-verify-modx3-install.php

echo "== Comments HTTP smoke =="
php _build/ci-smoke-modx3-comments.php

echo "== Web snippets/processors smoke =="
php _build/ci-smoke-modx3-web.php

echo "== Mgr processors smoke =="
php _build/ci-smoke-modx3-mgr.php

echo "== Mgr UI HTTP smoke =="
php _build/ci-smoke-modx3-mgr-ui.php

echo "== Cron scripts (installed copies) =="
php "${WORKSPACE}/modx/core/components/tickets/cron/mail_queue.php"
php "${WORKSPACE}/modx/core/components/tickets/cron/rebuild_rating.php"
php "${WORKSPACE}/modx/core/components/tickets/cron/remove_votes.php"

echo "== Frontend ticket HTTP smoke =="
php _build/ci-smoke-modx3-frontend-ticket.php

echo "== Data upgrade smoke =="
php _build/ci-smoke-modx3-upgrade.php

echo "== Data upgrade dump smoke (real MODX 2 fixture) =="
php _build/ci-smoke-modx3-upgrade-dump.php

echo "LOCAL_CI_MODX3_OK"
