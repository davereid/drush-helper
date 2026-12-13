# shellcheck shell=bash disable=SC2154 # Sourced by tests/functional.sh, which sets the variables.
# Search commands, with a module that adds five nodes, two items per batch, and a second node search page.
cp -R "$repo/tests/fixtures/drush_helper_search" "$dir/web/modules/"
# Drupal 12 moved the Search module from core to the drupal/search project.
if [ ! -d "$dir/web/core/modules/search" ]; then
  composer -d "$dir" require --no-interaction drupal/search
fi
# Drupal 11.4 moved node search to the search_node module.
modules=(drush_helper_search)
if find "$dir/web" -name search_node.info.yml | grep -q .; then
  modules=(search_node "${modules[@]}")
fi
for module in "${modules[@]}"; do
  if [ "$drush_version" -lt 15 ]; then
    "$drush" --yes pm:install "$module"
  else
    # --yes also installs dependencies, which --no-interaction refuses.
    "$dr" --no-interaction pm:install --yes "$module"
  fi
done

# Checks a page's row in search:status, e.g. expect_search "$drush" node_search 2 3.
expect_search() {
  local out
  out=$("$1" search:status "$2")
  if ! grep -Eq "(^|[^_[:alnum:]])$2 .* $3 +$4 +5( |$)" <<<"$out"; then
    echo "FAIL: $1 search:status $2 doesn't show $3 indexed and $4 remaining:" >&2
    echo "$out" >&2
    exit 1
  fi
}

# Usage: check_search <command> <option that skips confirmations>
check_search() {
  local cmd=$1 yes=$2
  expect_search "$cmd" node_search 0 5
  # One batch by default, like cron.
  "$cmd" search:index "$yes" node_search
  expect_search "$cmd" node_search 2 3
  # Both pages, which Drush indexes in a process each.
  "$cmd" search:index "$yes" --all --limit=0
  expect_search "$cmd" node_search 5 0
  expect_search "$cmd" drush_helper_search 5 0
  "$cmd" search:reset "$yes" node_search
  expect_search "$cmd" node_search 0 5
  "$cmd" search:index "$yes" node_search --limit=0
  "$cmd" search:reset "$yes" --all --clear
  expect_search "$cmd" node_search 0 5
}

if [ "$drush_version" -lt 15 ]; then
  check_search "$drush" --yes
fi
if [ -x "$dr" ]; then
  check_search "$dr" --no-interaction
fi
