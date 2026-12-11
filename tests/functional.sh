#!/usr/bin/env bash
# Installs this package into a new Drupal project and checks drupal:installed's exit codes.
# Usage: DRUPAL_VERSION=11 DRUSH_VERSION=13 tests/functional.sh
set -euo pipefail

repo=$(cd "$(dirname "$0")/.." && pwd)
dir=$(mktemp -d)
trap 'chmod -R u+w "$dir"; rm -rf "$dir"' EXIT
drush_version=${DRUSH_VERSION:-13}

composer create-project --no-interaction --no-install "drupal/recommended-project:^${DRUPAL_VERSION:-11}" "$dir"
composer -d "$dir" config repositories.local path "$repo"
# Drush 14 has no releases, and its 14.x-dev branch needs other dev packages.
if [ "$drush_version" = 14 ]; then
  composer -d "$dir" config minimum-stability dev
fi
# shortcut: Drush 15 has only release candidates so far, drop this once 15.0.0 is out.
if [ "$drush_version" = 15 ]; then
  composer -d "$dir" config minimum-stability RC
fi
composer -d "$dir" require --no-interaction "drush/drush:^$drush_version" 'davereid/drush-helper:*@dev'

# Drush 15 has no drush command of its own: it adds its commands to core's dr.
drush="$dir/vendor/bin/drush"
if [ "$drush_version" -lt 15 ]; then
  # Fails if Drush doesn't discover the command, so the exit code checks below can't pass by accident.
  "$drush" help drupal:installed >/dev/null

  if "$drush" drupal:installed; then
    echo "FAIL: drupal:installed exited 0 before install" >&2
    exit 1
  fi
fi

# Drupal 11.4 and later also have core's dr command.
dr="$dir/vendor/bin/dr"
if [ -x "$dr" ] && "$dr" drupal:installed; then
  echo "FAIL: dr drupal:installed exited 0 before install" >&2
  exit 1
fi

if [ "$drush_version" -lt 15 ]; then
  "$drush" site:install --yes --db-url="sqlite://localhost/$dir/db.sqlite" minimal
  "$drush" drupal:installed
else
  # Core's install command uses SQLite.
  "$dr" install --no-interaction minimal
fi
if [ -x "$dr" ]; then
  # Fails if dr doesn't discover the command.
  "$dr" help drupal:installed >/dev/null
  "$dr" drupal:installed
fi
echo "PASS"
