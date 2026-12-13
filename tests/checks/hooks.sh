# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
# Post-update and deploy hook commands, with a module and a theme that have hooks.
cp -R "$repo/tests/fixtures/drush_helper_hooks" "$dir/web/modules/"
cp -R "$repo/tests/fixtures/drush_helper_hooks_theme" "$dir/web/themes/"
# Runs Drush's own updatedb and deploy:hook.
if [ "$drush_version" -lt 15 ]; then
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
  "${run[@]}" deploy:hook
  expect_row "$("$cmd" deploy:hook-list)" drush_helper_hooks first "done"
  "$cmd" deploy:hook-reset "$yes" drush_helper_hooks first
  expect_row "$("$cmd" deploy:hook-list)" drush_helper_hooks first pending

  # Installing a module or theme records its post-update hooks without running them.
  local out
  out=$("$cmd" updatedb:post-update-list)
  expect_row "$out" drush_helper_hooks_theme first "done"
  expect_row "$out" drush_helper_hooks gone removed
  "$cmd" updatedb:post-update-reset "$yes" drush_helper_hooks_theme first
  expect_row "$("$cmd" updatedb:post-update-list)" drush_helper_hooks_theme first pending
  "${run[@]}" updatedb
}

if [ "$drush_version" -lt 15 ]; then
  check_hooks "$drush" --yes
fi
if [ -x "$dr" ]; then
  check_hooks "$dr" --no-interaction

  # Choosing "All" for an extension in dr's prompt, which reads answers from stdin. Drush 13
  # and later prompt through Laravel Prompts, which needs a terminal.
  "${run[@]}" deploy:hook
  printf 'all\nyes\n' | SHELL_INTERACTIVE=1 "$dr" deploy:hook-reset drush_helper_hooks
  out=$("$dr" deploy:hook-list)
  expect_row "$out" drush_helper_hooks first pending
  expect_row "$out" drush_helper_hooks second pending
fi
