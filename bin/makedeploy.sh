#!/bin/bash
RELVER=$1

php-version 8.3

export COPYFILE_DISABLE=1

# get the right version of npm using nvm
# shellcheck source=/dev/null
source ~/.nvm/nvm.sh
# shellcheck source=/dev/null
source ~/.profile
# shellcheck source=/dev/null
source ~/.bashrc

cd ..

nvm install
nvm use

# install any packages
npm ci

# build production css
npm run build

# reduce the size of the vendor directory to things we need.
rm -rf ./vendor

composer install --no-dev --optimize-autoloader --prefer-dist

php artisan config:clear
php artisan route:clear
php artisan view:clear

SRCNAME=${PWD##*/}
cd ..
# pack it up without most of the dev extras
rm -f "${SRCNAME}"_"${RELVER}".tgz
tar --no-xattrs --no-acls -cvzf "${SRCNAME}"_"${RELVER}".tgz  \
    --exclude=".DS_Store" \
    --exclude="._*" \
    --exclude="${SRCNAME}/.junie" \
    --exclude="${SRCNAME}/.editorconfig" \
    --exclude="${SRCNAME}/.env" \
    --exclude="${SRCNAME}/.env.example" \
    --exclude="${SRCNAME}/.git" \
    --exclude="${SRCNAME}/.gitattributes" \
    --exclude="${SRCNAME}/.github" \
    --exclude="${SRCNAME}/.gitignore" \
    --exclude="${SRCNAME}/.idea" \
    --exclude="${SRCNAME}/.nvmrc" \
    --exclude="${SRCNAME}/.node-version" \
    --exclude="${SRCNAME}/.shellcheck.sh" \
    --exclude="${SRCNAME}/build" \
    --exclude="${SRCNAME}/docs" \
    --exclude="${SRCNAME}/node_modules" \
    --exclude="${SRCNAME}/script" \
    --exclude="${SRCNAME}/local" \
    --exclude="${SRCNAME}/storage" \
    --exclude="${SRCNAME}/tests" \
    --exclude="${SRCNAME}/.phpstorm.meta.php" \
    --exclude="${SRCNAME}/_ide_helper.php" \
    --exclude="${SRCNAME}/_ide_helper_models.php" \
    --exclude="${SRCNAME}/composer.lock" \
    --exclude="${SRCNAME}/Brewfile" \
    --exclude="${SRCNAME}/phpstan.neon" \
    --exclude="${SRCNAME}/phpunit.xml" \
    --exclude="${SRCNAME}/.phpunit.cache" \
    --exclude="${SRCNAME}/README.md" \
    --exclude="${SRCNAME}/staging_rsa.enc" \
    --exclude="${SRCNAME}/package-lock.json" \
    --exclude="${SRCNAME}/.npmrc" \
    --exclude="${SRCNAME}/build.mjs" \
    --exclude="${SRCNAME}/server.php" \
    --exclude="${SRCNAME}/.phpunit.result.cache" \
    --exclude="${SRCNAME}/.php-cs-fixer.cache" \
    "${SRCNAME}"

cd "${SRCNAME}" || exit
# put it back
composer install
