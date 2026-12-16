#!/usr/bin/env bash
# Local equivalent of .github/workflows/modx3.yml (MODX 3 spike job):
# PHP 8.2 + MySQL 8.0 in Docker, same steps, artifacts in ./modx.
# Run BEFORE pushing so GitHub only sees green commits:
#   _build/local-ci/run.sh
# Reuses cached image, composer vendor and the MODX zip between runs.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
NETWORK=modx3tkt-net
MYSQL_CTR=modx3tkt-mysql
IMAGE=tickets-local-ci-php:8.2

cd "${REPO}"

echo "== PHP lint + unit tests (host) =="
find core/components/tickets -name '*.php' -not -path '*/vendor/*' -not -path '*/tests/tmp/*' -exec php -l {} + | grep -v "No syntax errors" || true
(cd core/components/tickets && composer test)

echo "== Docker image ${IMAGE} =="
docker build -q -t "${IMAGE}" _build/local-ci

docker network create "${NETWORK}" >/dev/null 2>&1 || true
docker rm -f "${MYSQL_CTR}" >/dev/null 2>&1 || true
echo "== MySQL 8.0 =="
docker run -d --rm --name "${MYSQL_CTR}" --network "${NETWORK}" \
    -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=modx \
    mysql:8.0 >/dev/null
for i in $(seq 1 30); do
    if docker exec "${MYSQL_CTR}" mysqladmin ping -h127.0.0.1 -uroot -proot >/dev/null 2>&1; then
        break
    fi
    sleep 2
    if [ "$i" = 30 ]; then
        echo "MySQL did not become ready" >&2
        exit 1
    fi
done

cleanup() {
    docker rm -f "${MYSQL_CTR}" >/dev/null 2>&1 || true
}
trap cleanup EXIT

echo "== MODX 3 in-container CI =="
docker run --rm --network "${NETWORK}" \
    -v "${REPO}:/work" \
    -e DB_HOST="${MYSQL_CTR}" \
    -e MODX_GIT_REF="${MODX_GIT_REF:-}" \
    "${IMAGE}" \
    bash _build/local-ci/in-container.sh

echo "LOCAL_CI_ALL_OK"
