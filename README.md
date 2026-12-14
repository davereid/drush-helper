# Drush Helper

Helpful Drush commands for Drupal sites. It's a Composer package of type `drupal-drush`, so it doesn't need a Drupal module to be installed or enabled.

## Requirements

- Drush 12, 13, 14, or 15, or Drupal core's `dr` (Drupal 11.4 and later) without Drush. This package doesn't install Drush, and Composer refuses older or newer Drush versions:
  - Drush 14 won't be released, so it needs its `14.x-dev` branch and `"minimum-stability": "dev"` in your project's `composer.json`.
  - Drush 15 has no `drush` command: run the commands with Drupal core's `dr` (Drupal 11.4 and later) instead, e.g. `vendor/bin/dr drupal:installed`.
- Drupal 10, 11, or 12, as supported by your Drush version
- PHP 8.1 or newer, as required by your Drush and Drupal versions

## Installation

```shell
composer require davereid/drush-helper
```

Drupal projects based on `drupal/recommended-project` install it in `drush/Commands/contrib/drush-helper`, where Drush finds it.

## Commands

### `drupal:installed`

Exits with `0` if Drupal is installed (its settings load and its database is reachable), and `1` if it isn't. It prints nothing, so it's meant for scripts:

```shell
if drush drupal:installed; then
  drush deploy
else
  drush site:install --existing-config --yes
fi
```

### Post-update and deploy hooks

These work for modules and themes. Drupal records each `hook_post_update_NAME()` and `hook_deploy_NAME()` that has run, and `updatedb` and `deploy:hook` only run the others. Drush 15 sites run these commands with `dr`.

- `updatedb:post-update-list` and `deploy:hook-list` list the hooks:
  - the ones that have run, in the order they were recorded
  - the pending ones, in the order they'll run
  - removed post-update hooks (`hook_removed_post_updates()`)

  Installing a module or theme records its post-update hooks as run without running them. With `drush`, they also take `--format` and `--filter`.
- `updatedb:post-update-reset <extension> <name>` and `deploy:hook-reset <extension> <name>` mark a hook as not run, so the next `updatedb` or `deploy:hook` runs it again. They ask for confirmation, and log each reset in Drupal's log. Without a hook name, they ask which hooks to reset: given only an extension, the list starts with "All", for every hook of that extension that has run. `module:post-update:reset` and `mpur` are aliases, for the name the command had in the [Helper](https://www.drupal.org/project/helper) module.

```shell
drush updatedb:post-update-list --filter=status=pending
drush deploy:hook-reset my_module set_front_page
```

### Schema versions

A module's schema version is the last `hook_update_N()` it ran, and `updatedb` runs the ones after it. Without a module, these ask for one, with autocomplete. Helper's names for them, `module:schema-version:get`, `set`, and `delete`, and `msvg`, `msvs`, and `msvd`, are aliases. Helper's `module:schema-version:cleanup` and `msvc` are aliases of `updatedb:schema-delete`, which offers removed modules' schema versions when no module is given.

- `updatedb:schema-list [module]` lists the schema version of each module, or of the one you name. Its columns:
  - the newest `hook_update_N()`
  - `hook_update_last_removed()`
  - the status: `current`, `pending`, or `removed`, for a schema version left by a module that was removed without being uninstalled
- `updatedb:schema-get [module]` prints a module's schema version.
- `updatedb:schema-set [module] [version]` sets it, so `updatedb` runs the updates after it again. The version can be a number, or relative to the current one, such as `current-1`. Without one, it asks, offering the updates below the current version. It refuses a version below the module's `hook_update_last_removed()`, since `updatedb` would then refuse to run the module's updates.
- `updatedb:schema-delete [module]` deletes a schema version. Without a module, it asks which removed modules' schema versions to delete, with "All" first. With `--no-interaction`, it deletes all of them, as Helper's `module:schema-version:cleanup` did.

`updatedb:schema-set` and `updatedb:schema-delete` ask for confirmation, showing the schema versions they'll set or delete, and log each change in Drupal's log.

```shell
drush updatedb:schema-set my_module current-1
drush updatedb:schema-delete
```

### Search

These need the Search module: deprecated in Drupal 11 core and removed in Drupal 12, where the [Search](https://www.drupal.org/project/search) project replaces it (it also supports Drupal 11.5). They work on every enabled search page that keeps an index, such as the content search.

- `search:status [page]` shows how many items each page has indexed and has remaining.
- `search:index [page]` indexes one batch of each page, like a cron run. `--limit=500` indexes at least 500 items, rounded up to whole batches of the `index.cron_limit` setting, and `--limit=0` indexes everything remaining. With more than one page, Drush indexes each in its own process, while `dr` indexes them in turn.
- `search:reset [page]` marks pages for reindexing, so their content is indexed again gradually. `--clear` empties their index instead.

Without a page, `search:index` and `search:reset` ask which one, with "All search pages" as the default. `--all`, or running without interaction, uses every page without asking.

```shell
drush search:index --all --limit=0
drush search:reset node_search --clear
```

### Maintenance mode and logging users out

- `maint:enable` puts the site into maintenance mode, then logs every user out, so nobody keeps editing while it's down. `--no-logout` leaves them logged in.
- `maint:disable` takes the site out of maintenance mode.
- `user:logout` logs out the users you name, by user name, `--uid`, or `--mail`, each a comma-separated list as for Drush's `user:block`. `--all` logs every user out, after asking. `--table` deletes rows of the `sessions` table in one query instead, which is faster on sites with many accounts. It fails when a module has replaced core's session repository, since sessions may then be stored elsewhere. It never logs everyone out without `--all`.

Drush 15 has its own `maint:enable` and `maint:disable` on `dr`: this package replaces its `maint:enable` to add the logout. Without Drush, this package adds both to `dr`. For Drush 12 to 14, it adds both commands, with the names Drush 15 uses; Drush's own `maint:set` still works.

Logging users out records an info entry in the `user` log, as core does when someone logs out, so Drush only shows it with `-v`. On Drupal 11.4 and later, it logs out each account through core's session repository (`UserSessionRepositoryInterface`), so a module that stores sessions elsewhere is covered if it replaces that service. With core's own repository, which keeps sessions in the `sessions` table, only accounts that have a session are logged out, and `user:logout` says which of the users you named had none. Before 11.4, and with `--table`, it deletes every row of the `sessions` table. If logging out each account fails, such as when new code is deployed before `updatedb` runs, it logs a warning and deletes every row of the `sessions` table instead. When a module has replaced core's repository, it fails instead, since that table may not hold the sessions.

Both commands fail on a site that isn't installed yet. In a deploy script that may run before Drupal is installed, check first with `drupal:installed`:

```shell
drush drupal:installed && drush maint:enable
```

```shell
drush maint:enable
drush maint:disable
drush user:logout editor,admin
drush user:logout --uid=5 --mail=writer@example.com
drush user:logout --all
```

## Sites that don't export their configuration

On a site with no exported configuration, `drush config:import`, and so `drush deploy`, fails with core's "This import is empty and if applied would delete all of your configuration, so has been rejected." With Drush Helper installed, an empty import on the command line keeps the active configuration instead: the import finds no changes, and logs a warning. This works with every Drush version, and with core's own `config:import` command, since they all prepare the import the same way. The configuration synchronization page is left alone, and still says "There is no staged configuration."

Imports that have configuration aren't changed. On a site that does export its configuration, a wrong `config_sync_directory` at deploy time would now deploy without importing, with only the warning. To make empty imports fail as in core, add this to `settings.php`:

```php
$settings['drush_helper_skip_empty_config_import'] = FALSE;
```

See the core issue [Allow sites that don't use configuration sync to set $settings['config_sync_directory'] to FALSE](https://www.drupal.org/project/drupal/issues/3646468).

## Helpers for Drush commands

Drush passes every option given on the command line to the subprocesses it starts, including your command's own options. When your command runs a batch, `--format=csv` makes Drush 13 and 14's `batch:process` subprocess fail with "Output is empty", and a repeated option becomes `Array` with an "Array to string conversion" warning ([drush-ops/drush#6711](https://github.com/drush-ops/drush/issues/6711)).

`DaveReid\DrushHelper\DrushHelper` passes on only Drush's global options, such as `--yes` and `-v`. Composer autoloads it, so Drush 12 to 14 commands can use it without a Drupal module:

- `DrushHelper::processBatch(string $command = 'batch:process', array $args = []): mixed` runs the batch, like `drush_backend_batch_process()`, and returns what it returns.
- `DrushHelper::getGlobalOptions(): array` returns the options to pass to your own subprocesses, such as with `Drush::drush()`.

```php
use DaveReid\DrushHelper\DrushHelper;

batch_set($batch);
DrushHelper::processBatch();
```

Drush 15 has no `Drush` class or `drush_backend_batch_process()`, so these don't work there: its commands run on Drupal core's `dr`, which runs batches without a Drush subprocess.

## Development

To try the commands on a local site, [DDEV](https://ddev.com) with [ddev-drupal-contrib](https://github.com/ddev/ddev-drupal-contrib) builds Drupal in `web/` around this checkout, which stays the Composer project, so changes to `src/` take effect right away:

```shell
ddev start
ddev test-site
ddev drush deploy:hook-list
ddev exec vendor/bin/dr search:status
```

`ddev test-site [drupal major] [drush major]` (defaults: 11 and 13) installs those versions and a new Standard site, then enables the test fixtures: a module and a theme with post-update and deploy hooks, and five nodes on two search pages to index. For example, `ddev test-site 12 14` builds Drupal 12 with Drush 14. Drupal 12 needs PHP 8.5: add `php_version: "8.5"` to `.ddev/config.local.yaml` and run `ddev restart` first.

`ddev phpunit tests/src` runs the Kernel tests, which cover the shared code and the `dr` commands, including their prompts. `ddev exec vendor/bin/phpcs` checks Drupal's coding standards, and `ddev exec vendor/bin/phpstan analyse` runs PHPStan.

`tests/functional.sh` installs the package into a new Drupal project with SQLite, then runs each group of commands' checks in `tests/checks`. `DRUPAL_VERSION` and `DRUSH_VERSION` choose the versions, and `CHECKS` runs only the groups it names:

```shell
DRUPAL_VERSION=10 DRUSH_VERSION=12 tests/functional.sh
CHECKS=helpers tests/functional.sh
```

Pull request titles must follow [Conventional Commits](https://www.conventionalcommits.org/), since release-please uses them for versions and the changelog. See [`AGENTS.md`](AGENTS.md) for the code and CI conventions.

## License

[GPL-2.0-or-later](LICENSE)
