# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
# maint:enable, maint:disable, and user:logout. Kernel tests cover logging users out.
cmds=()
if [ "$drush_version" -lt 15 ]; then
  cmds+=("$drush")
  php=$drush
else
  php=$dr
fi
# Drupal 11.4 and later also have core's dr command, which gets this package's maint:enable.
if [ -x "$dr" ]; then
  cmds+=("$dr")
fi

# Usage: expect_maintenance <0 or 1>
expect_maintenance() {
  local out
  out=$("$php" php:eval 'echo (int) \Drupal::state()->get("system.maintenance_mode");')
  if [ "$(tail -n 1 <<<"$out")" != "$1" ]; then
    echo "FAIL: maintenance mode is not $1: $out" >&2
    exit 1
  fi
}

for cmd in "${cmds[@]}"; do
  if ! "$cmd" help maint:enable | grep -q -- '--no-logout'; then
    echo "FAIL: $cmd maint:enable has no --no-logout option." >&2
    exit 1
  fi
  "$cmd" maint:enable --no-logout
  expect_maintenance 1
  "$php" maint:disable
  expect_maintenance 0
  "$cmd" maint:enable
  expect_maintenance 1
  "$php" maint:disable
  "$cmd" user:logout admin
  "$cmd" --no-interaction user:logout --all
  "$cmd" --no-interaction user:logout --all --table
  # It never logs everyone out without --all.
  if "$cmd" --no-interaction user:logout >/dev/null 2>&1; then
    echo "FAIL: $cmd user:logout without users or --all succeeded." >&2
    exit 1
  fi
done
