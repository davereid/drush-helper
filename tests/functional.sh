#!/usr/bin/env bash
# Installs this package into a new Drupal project, checks drupal:installed's exit codes, then runs tests/checks.
# Usage: DRUPAL_VERSION=11 DRUSH_VERSION=13 [CHECKS="helpers"] tests/functional.sh
# DRUSH_VERSION=none installs no Drush, for sites that only use core's dr.
set -euo pipefail

repo=$(cd "$(dirname "$0")/.." && pwd)
dir=$(mktemp -d)
trap 'chmod -R u+w "$dir"; rm -rf "$dir"' EXIT
drush_version=${DRUSH_VERSION:-13}
# Whether there's a drush command: Drush 15 has none, and adds its commands to core's dr.
has_drush=false
if [ "$drush_version" != none ] && [ "$drush_version" -lt 15 ]; then
  has_drush=true
fi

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
if [ "$drush_version" = none ]; then
  composer -d "$dir" require --no-interaction 'davereid/drush-helper:*@dev'
  if [ -d "$dir/vendor/drush/drush" ]; then
    echo "FAIL: installing this package installed Drush" >&2
    exit 1
  fi
else
  composer -d "$dir" require --no-interaction "drush/drush:^$drush_version" 'davereid/drush-helper:*@dev'
fi

drush="$dir/vendor/bin/drush"
if $has_drush; then
  # Fails if Drush doesn't discover the command, so the exit code checks below can't pass by accident.
  "$drush" help drupal:installed >/dev/null

  # Before the database is configured, as in a fresh codebase.
  if "$drush" drupal:installed; then
    echo "FAIL: drupal:installed exited 0 before install" >&2
    exit 1
  fi
fi

# Configure the database before install, as hosts do: dr only finds the command when Drupal can boot (#19).
settings="$dir/web/sites/default/settings.php"
cp "$dir/web/sites/default/default.settings.php" "$settings"
cat >>"$settings" <<PHP
\$databases['default']['default'] = [
  'driver' => 'sqlite',
  'database' => '$dir/db.sqlite',
  'namespace' => 'Drupal\\\\sqlite\\\\Driver\\\\Database\\\\sqlite',
  'autoload' => 'core/modules/sqlite/src/Driver/Database/sqlite/',
];
PHP

# Drupal 11.4 and later also have core's dr command.
dr="$dir/vendor/bin/dr"
if [ -x "$dr" ]; then
  # Fails if dr doesn't discover the command, so the exit code check below can't pass by accident.
  "$dr" help drupal:installed >/dev/null
  if "$dr" drupal:installed; then
    echo "FAIL: dr drupal:installed exited 0 before install" >&2
    exit 1
  fi
fi

if $has_drush; then
  "$drush" site:install --yes minimal
  "$drush" drupal:installed
else
  # Drush 15 has no site:install, and core's install refuses to run when settings.php exists.
  rm "$settings"
  "$dr" install --no-interaction minimal
fi
if [ -x "$dr" ]; then
  "$dr" drupal:installed
fi

# Each group of commands has its checks in tests/checks, which run in turn against this site.
# CHECKS runs only the groups it names, e.g. CHECKS="helpers hooks".
for name in ${CHECKS:-}; do
  if [ ! -f "$repo/tests/checks/$name.sh" ]; then
    echo "FAIL: no tests/checks/$name.sh" >&2
    exit 1
  fi
done
for check in "$repo"/tests/checks/*.sh; do
  name=$(basename "$check" .sh)
  if [ -n "${CHECKS:-}" ] && [[ " $CHECKS " != *" $name "* ]]; then
    continue
  fi
  echo "--- $name"
  # shellcheck source=/dev/null
  source "$check"
done
echo "PASS"
