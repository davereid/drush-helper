# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
# The libraries and bootstrap types for cache:clear. Drush 15's cache:clear runs on dr.
if [ "$drush_version" -lt 15 ]; then
  cmd=$drush
else
  cmd=$dr
fi

"$cmd" cache:set drush_helper_test 1 bootstrap
"$cmd" cache:clear bootstrap
if "$cmd" cache:get drush_helper_test bootstrap >/dev/null 2>&1; then
  echo "FAIL: cache:clear bootstrap left an item in the bootstrap bin." >&2
  exit 1
fi
"$cmd" cache:clear libraries
