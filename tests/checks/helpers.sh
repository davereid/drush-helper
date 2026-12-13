# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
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
