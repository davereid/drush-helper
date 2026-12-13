# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
# Schema version commands, with the hooks test module's update hooks. Kernel tests cover the prompts.
cp -R "$repo/tests/modules/drush_helper_hooks" "$dir/web/modules/"
cmds=()
if [ "$drush_version" -lt 15 ]; then
  cmds+=("$drush")
  "$drush" --yes pm:install drush_helper_hooks
else
  "$dr" --no-interaction pm:install drush_helper_hooks
fi
# Drupal 11.4 and later also have core's dr command.
if [ -x "$dr" ]; then
  cmds+=("$dr")
fi

# Compares the output's last line, since Drush 12 on PHP 8.4 and later prints deprecation notices first.
expect() {
  if [ "$(tail -n 1 <<<"$1")" != "$2" ]; then
    echo "FAIL: expected \"$2\", got \"$1\"" >&2
    exit 1
  fi
}

for cmd in "${cmds[@]}"; do
  expect "$("$cmd" updatedb:schema-get drush_helper_hooks)" 8003
  "$cmd" --no-interaction updatedb:schema-set drush_helper_hooks current-1
  expect "$("$cmd" msvg drush_helper_hooks)" 8002
  # Lists every module: core only finds updates in install files loaded before its first lookup.
  if ! "$cmd" --no-interaction updatedb:schema-list | grep -Eq 'drush_helper_hooks +8002 +8003 +8001 +pending'; then
    echo "FAIL: updatedb:schema-list doesn't show drush_helper_hooks's pending update." >&2
    exit 1
  fi
  "$cmd" --no-interaction updatedb:schema-set drush_helper_hooks 8003
  "$cmd" help updatedb:schema-delete >/dev/null
  # Helper's cleanup command is an alias, and scripts run it with nothing to clean up.
  "$cmd" --no-interaction msvc
done
