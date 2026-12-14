# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
# maint:enable, maint:disable, and user:logout. Kernel tests cover logging users out.
cmds=()
if $has_drush; then
  cmds+=("$drush")
fi
# Drupal 11.4 and later also have core's dr command, which gets this package's maint:enable.
if [ -x "$dr" ]; then
  cmds+=("$dr")
fi

# Drush's site:install uses the database settings.php names, and core's install its own file.
db=$dir/web/sites/default/files/.sqlite
if $has_drush; then
  db=$dir/db.sqlite
fi

# Usage: expect_maintenance <0 or 1>
expect_maintenance() {
  local out
  # Reads the state from the database, since core's dr has no php:eval without Drush.
  out=$(php -r '$db = new PDO("sqlite:" . $argv[1]); $value = $db->query("SELECT value FROM key_value WHERE collection = '"'"'state'"'"' AND name = '"'"'system.maintenance_mode'"'"'")->fetchColumn(); echo (int) ($value !== FALSE && unserialize($value));' "$db")
  if [ "$(tail -n 1 <<<"$out")" != "$1" ]; then
    echo "FAIL: maintenance mode is not $1: $out" >&2
    exit 1
  fi
}

# Drush's --simulate changes nothing.
if $has_drush; then
  "$drush" maint:enable --simulate
  expect_maintenance 0
fi

for cmd in "${cmds[@]}"; do
  if ! "$cmd" help maint:enable | grep -q -- '--no-logout'; then
    echo "FAIL: $cmd maint:enable has no --no-logout option." >&2
    exit 1
  fi
  "$cmd" maint:enable --no-logout
  expect_maintenance 1
  "$cmd" maint:disable
  expect_maintenance 0
  "$cmd" maint:enable
  expect_maintenance 1
  "$cmd" maint:disable
  "$cmd" user:logout admin
  "$cmd" --no-interaction user:logout --all
  "$cmd" --no-interaction user:logout --all --table
  # It never logs everyone out without --all.
  if "$cmd" --no-interaction user:logout >/dev/null 2>&1; then
    echo "FAIL: $cmd user:logout without users or --all succeeded." >&2
    exit 1
  fi
done
