# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
# EmptyConfigImportSubscriber: the new site's sync directory is empty, so imports keep the active configuration
# instead of failing with "This import is empty and if applied would delete all of your configuration".
if [ "$drush_version" -lt 15 ]; then
  if ! out=$("$drush" config:import --yes 2>&1) || ! grep -q "There are no changes to import" <<<"$out"; then
    echo "FAIL: drush config:import with an empty sync directory: $out" >&2
    exit 1
  fi
fi

# Core's own config:import, on Drupal versions that have it.
if [ -x "$dr" ] && "$dr" help config:import >/dev/null 2>&1; then
  if ! out=$("$dr" config:import --no-interaction 2>&1); then
    echo "FAIL: dr config:import with an empty sync directory: $out" >&2
    exit 1
  fi
fi
