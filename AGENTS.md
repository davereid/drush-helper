# drush-helper

Helpful Drush commands, installed with Composer as a `drupal-drush` package. It doesn't need a Drupal module.

## Code

- Command classes go in `src/Drush/Commands/` (namespace `DaveReid\DrushHelper\Drush\Commands`), and their names must end in `DrushCommands`. Drush 12 doesn't discover other names, even though Drush 13 does.
- Each group of commands has a shared class with the logic and prompts (such as `SchemaVersions` or `UpdateHooks`), a Drush 12 to 14 class in `src/Drush/Commands`, and command classes for core's `dr` in `src/Command` (namespace `DaveReid\DrushHelper\Command`), registered in `DrushHelperServiceProvider`. One `dr` class can serve several commands, as `UpdateHookListCommand` does. Keep both kinds of command class thin, and give both the same names and aliases, including Helper's old names.
- List commands return `RowsOfFields` under Drush, so they get Drush's formats and `--filter`. Their `dr` versions print a table, like core's `dr` commands.
- Report results one message per item, matching the running Drush's own commands: `$this->success()` and `$this->notice()` from `DrushOutputTrait` in the Drush classes (a `[success]` or `[notice]` log line on Drush 12 and 13, a box on Drush 14, whose logger has no "success" level), and `$io->success()` and `$io->note()` in the `dr` classes, like core's. Log routine events to Drupal's log at info level, so Drush only shows them with `-v`.
- Support every Drush major in `composer.json`'s `drush/drush` constraint, and test each one in CI. Drush goes in `require-dev`, with a `conflict` for the majors outside it, never in `require`: modules such as Helper require this package, and sites that use core's `dr` shouldn't get Drush installed with it.
- Mark every class `@internal` except those meant for other packages, such as `DrushHelper` and `DrushOutputTrait`: the commands' names and options are the API.
- Follow Drupal's coding standards (`Drupal` and `DrupalPractice`, in `phpcs.xml.dist`) and PHPStan level 6 (`phpstan.neon.dist`). Check with `ddev exec vendor/bin/phpcs` and `ddev exec vendor/bin/phpstan analyse`. The `Lint code` jobs run both, plus `composer validate --strict`, on the oldest and newest Drupal and PHP. Code that only runs with some Drush or Drupal majors may need an inline `@phpstan-ignore` with the reason.

## Tests

- `tests/functional.sh` installs the package into a new Drupal project with SQLite and checks `drupal:installed`, then sources each `tests/checks/<group>.sh` in turn against the same site. `DRUPAL_VERSION` and `DRUSH_VERSION` choose the versions (defaults: 11 and 13; `DRUSH_VERSION=none` installs no Drush and checks that this package doesn't pull it in), and `CHECKS` runs only the groups it names, e.g. `DRUPAL_VERSION=10 DRUSH_VERSION=12 CHECKS=helpers tests/functional.sh`.
- Give each group of commands its own `tests/checks/<group>.sh`. Test modules and themes go in `tests/modules` and `tests/themes`, where Kernel tests can enable them (Drupal never finds extensions in folders named `fixtures`), and other fixtures in `tests/fixtures`. Checks share the site and run in alphabetical order, so a group must not depend on another's changes. It can use `$repo`, `$dir`, `$drush` (when `$has_drush` is `true`), `$dr` (when it exists), and `$drush_version`. Without Drush, enable test modules with `"$dr" --no-interaction pm:install --yes`: core's `ex:install` has that alias.
- Kernel tests in `tests/src/Kernel` (namespace `DaveReid\DrushHelper\Tests\Kernel`) cover the shared classes, such as `UpdateHooks` and `SearchPages`, and the `dr` commands through Symfony's `CommandTester`, including their prompts and exit codes. Run them with `ddev phpunit tests/src`. The `PHPUnit` jobs run them once per Drupal major, with Drush 12, 13, and 14, which build the deploy hook registry differently. Leave package loading and the Drush command classes to `functional.sh`: Kernel tests can't check discovery, and Drush 13 and 14 prompt through Laravel Prompts, which needs a terminal.
- To try commands by hand, `ddev test-site [drupal major] [drush major]` (defaults: 11 and 13, `.ddev/commands/web/test-site`) builds a DDEV site with those versions and enables the fixtures. When a new group adds fixtures, enable them there too. Fixtures must install on the Standard profile as well as Minimal.
- The `CI` workflow runs it for each supported Drush major with every Drupal major that Drush major supports, and on both ends of its PHP range:
  - the lowest PHP that Drush major allows, with its oldest Drupal major;
  - the newest PHP it passes on, with its newest Drupal major;
  - Drupal majors in between on a PHP version in between.

  A Drush major that supports only one Drupal major runs it on both PHP versions. Neither Drush nor Drupal declares a highest PHP version, so try each new PHP release in CI and move the newest-PHP jobs up when they pass. When the Drush constraint gains a major, add its jobs. Two more jobs run with no Drush, on Drupal 11 with PHP 8.3 and the newest Drupal major on the newest PHP, for sites that only use core's `dr`.
- The job names include the PHP version and are the `ci` ruleset's required checks: update the ruleset whenever a name changes.

## Releases

- PR titles must follow [Conventional Commits](https://www.conventionalcommits.org/): PRs are squash-merged, and release-please reads the titles to pick the next version and write the changelog. `ci:`, `docs:`, `test:` and `chore:` changes don't make a release.

## drupal.org mirror

- The drupal.org general project [helper_drush](https://www.drupal.org/project/helper_drush) mirrors `main` on its `1.x` branch, to run drupal.org's GitLab CI templates (`.gitlab-ci.yml`, `.deprecation-ignore.txt`). GitHub stays the home for issues, PRs, and releases.
- To sync it, merge `origin/main` into `1.x` and push to `git@git.drupal.org:project/helper_drush.git`. Never force-push `1.x`, its default branch. After a GitHub release, merge its tag into `1.x` and tag that commit with the same version, without the `v`, so both have the same versions.
