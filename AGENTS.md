# drush-helper

Helpful Drush commands, installed with Composer as a `drupal-drush` package. It doesn't need a Drupal module.

## Code

- Command classes go in `src/Drush/Commands/` (namespace `DaveReid\DrushHelper\Drush\Commands`), and their names must end in `DrushCommands`. Drush 12 doesn't discover other names, even though Drush 13 does.
- Support every Drush major in `composer.json`'s `drush/drush` constraint, and test each one in CI.

## Tests

- `tests/functional.sh` installs the package into a new Drupal project with SQLite and checks `drupal:installed`, then sources each `tests/checks/<group>.sh` in turn against the same site. `DRUPAL_VERSION` and `DRUSH_VERSION` choose the versions (defaults: 11 and 13), and `CHECKS` runs only the groups it names, e.g. `DRUPAL_VERSION=10 DRUSH_VERSION=12 CHECKS=helpers tests/functional.sh`.
- Give each group of commands its own `tests/checks/<group>.sh`, and its fixtures in `tests/fixtures`. Checks share the site and run in alphabetical order, so a group must not depend on another's changes. It can use `$repo`, `$dir`, `$drush`, `$dr` (when it exists) and `$drush_version`.
- To try commands by hand, `ddev test-site [drupal major] [drush major]` (defaults: 11 and 13, `.ddev/commands/web/test-site`) builds a DDEV site with those versions and enables the fixtures. When a new group adds fixtures, enable them there too. Fixtures must install on the Standard profile as well as Minimal.
- The `CI` workflow runs it for each supported Drush major with every Drupal major that Drush major supports, and on both ends of its PHP range:
  - the lowest PHP that Drush major allows, with its oldest Drupal major;
  - the newest PHP it passes on, with its newest Drupal major;
  - Drupal majors in between on a PHP version in between.

  A Drush major that supports only one Drupal major runs it on both PHP versions. Neither Drush nor Drupal declares a highest PHP version, so try each new PHP release in CI and move the newest-PHP jobs up when they pass. When the Drush constraint gains a major, add its jobs.
- The job names include the PHP version and are the `ci` ruleset's required checks: update the ruleset whenever a name changes.

## Releases

- PR titles must follow [Conventional Commits](https://www.conventionalcommits.org/): PRs are squash-merged, and release-please reads the titles to pick the next version and write the changelog. `ci:`, `docs:`, `test:` and `chore:` changes don't make a release.
