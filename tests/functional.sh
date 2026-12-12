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

if [ "$drush_version" -lt 15 ]; then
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

# DrushHelper, for Drush 12 to 14 commands: Drush 15 has no Drush class or drush_backend_batch_process().
if [ "$drush_version" -lt 15 ]; then
  cp -R "$repo/tests/fixtures/drush_helper_test" "$dir/drush/Commands/"

  # --format=csv and a repeated option make batch:process fail or warn when they reach it.
  out=$("$drush" drush-helper-test:batch --format=csv --tag=a --tag=b 2>"$dir/stderr")
  # Older Drush on newer PHP prints deprecation notices to stdout too, so look for the result's line.
  if ! grep -qx "ran" <<<"$out" || grep -q "Array to string conversion" "$dir/stderr"; then
    echo "FAIL: DrushHelper::processBatch() output: $out" >&2
    cat "$dir/stderr" >&2
    exit 1
  fi

  out=$("$drush" drush-helper-test:global-options --tag=a --yes | tail -n 1)
  if [[ ",$out," != *,yes,* || ",$out," == *,tag,* ]]; then
    echo "FAIL: DrushHelper::getGlobalOptions() returned: $out" >&2
    exit 1
  fi
fi
echo "PASS"
