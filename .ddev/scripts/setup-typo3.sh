#!/usr/bin/env bash
# Installs TYPO3 in Build/ with EXT:insights.
# Runs on every "ddev start"; what is there already is kept.
set -euo pipefail

ROOT=/var/www/html
BUILD="${ROOT}/Build"
TYPO3="${BUILD}/vendor/bin/typo3"
ADMIN_USER=admin
ADMIN_PASS='Password.1'

mkdir -p "${BUILD}/config/system"

echo "--- composer"
if [ ! -x "${TYPO3}" ] || ! cmp -s "${ROOT}/.ddev/typo3/composer.json" "${BUILD}/composer.json"; then
    cp "${ROOT}/.ddev/typo3/composer.json" "${BUILD}/composer.json"
    composer update --working-dir="${BUILD}" --no-interaction --no-progress
fi

echo "--- node packages"
cd "${ROOT}"
if [ ! -f node_modules/.package-lock.json ] || [ package-lock.json -nt node_modules/.package-lock.json ]; then
    npm ci --no-audit --no-fund
fi

echo "--- database"
tables=$(mysql -h db -u db -pdb -sN -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'db';")
if [ ! -f "${BUILD}/config/system/settings.php" ] || [ "${tables}" -eq 0 ]; then
    # typo3 setup wants an empty database: one left from a deleted Build/ goes.
    mysql -h db -u root -proot -e "DROP DATABASE IF EXISTS db; CREATE DATABASE db;"
    "${TYPO3}" setup \
        --driver=mysqli --host=db --port=3306 --dbname=db --username=db --password=db \
        --admin-username="${ADMIN_USER}" --admin-user-password="${ADMIN_PASS}" \
        --admin-email=typo3@example.com --project-name=Insights \
        --server-type=other --force --no-interaction
else
    "${TYPO3}" extension:setup --no-interaction --quiet
fi
cp "${ROOT}/.ddev/typo3/additional.php" "${BUILD}/config/system/additional.php"

echo "--- frontend assets"
npm run build

"${TYPO3}" cache:flush

echo
echo "Insights: ${DDEV_PRIMARY_URL}/typo3/module/content/insights  (${ADMIN_USER} / ${ADMIN_PASS})"
echo "Tests:    ddev playwright test"
