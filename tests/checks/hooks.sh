# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
# Post-update and deploy hook commands, with a module and a theme that have hooks.
cp -R "$repo/tests/modules/drush_helper_hooks" "$dir/web/modules/"
cp -R "$repo/tests/themes/drush_helper_hooks_theme" "$dir/web/themes/"
# Runs Drush's own updatedb and deploy:hook, which there are none of without Drush.
if $has_drush; then
  run=("$drush" --yes)
  "${run[@]}" pm:install drush_helper_hooks
  "${run[@]}" theme:install drush_helper_hooks_theme
else
  run=("$dr" --no-interaction)
  # Its pm:install takes modules or themes, not both at once.
  "${run[@]}" pm:install drush_helper_hooks
  "${run[@]}" pm:install drush_helper_hooks_theme
fi

# Checks that a list command's output has a row, e.g. expect_row "$out" drush_helper_hooks first done.
expect_row() {
  if ! grep -Eq "(^|[^_[:alnum:]])$2 +$3 +$4( |$)" <<<"$1"; then
    echo "FAIL: no \"$2 $3 $4\" row in:" >&2
    echo "$1" >&2
    exit 1
  fi
}

# Usage: check_hooks <command> <option that skips confirmations>
check_hooks() {
  local cmd=$1 yes=$2
  if [ "$drush_version" = none ]; then
    # Without Drush, nothing runs deploy hooks.
    expect_row "$("$cmd" deploy:hook-list)" drush_helper_hooks first pending
  else
    "${run[@]}" deploy:hook
    expect_row "$("$cmd" deploy:hook-list)" drush_helper_hooks first "done"
    "$cmd" deploy:hook-reset "$yes" drush_helper_hooks first
    expect_row "$("$cmd" deploy:hook-list)" drush_helper_hooks first pending
  fi

  # Installing a module or theme records its post-update hooks without running them.
  local out
  out=$("$cmd" updatedb:post-update-list)
  expect_row "$out" drush_helper_hooks_theme first "done"
  expect_row "$out" drush_helper_hooks gone removed
  "$cmd" updatedb:post-update-reset "$yes" drush_helper_hooks_theme first
  expect_row "$("$cmd" updatedb:post-update-list)" drush_helper_hooks_theme first pending
  if [ "$drush_version" != none ]; then
    "${run[@]}" updatedb
  fi
}

if $has_drush; then
  check_hooks "$drush" --yes
fi
if [ -x "$dr" ]; then
  # tests/src/Kernel/UpdateHooksTest.php covers dr's prompts.
  check_hooks "$dr" --no-interaction
fi
