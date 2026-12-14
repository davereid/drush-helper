# Changelog

## [1.0.0](https://github.com/davereid/drush-helper/compare/v0.1.0...v1.0.0) (2026-12-14)


### Features

* add commands that list and reset post-update and deploy hooks ([#22](https://github.com/davereid/drush-helper/issues/22)) ([79fad06](https://github.com/davereid/drush-helper/commit/79fad06e596415569d773f84d2b329357678fab0))
* add commands to list, get, set, and delete module schema versions ([#28](https://github.com/davereid/drush-helper/issues/28)) ([99370e0](https://github.com/davereid/drush-helper/commit/99370e07f344d929e3226dfc2765ab3d78497426))
* add drupal:installed to Drupal core's dr command ([#12](https://github.com/davereid/drush-helper/issues/12)) ([5c7741b](https://github.com/davereid/drush-helper/commit/5c7741b63588d6ec0fefdddc48f7d27e01693301))
* add helpers that pass only Drush's global options to subprocesses and batches ([#21](https://github.com/davereid/drush-helper/issues/21)) ([e159360](https://github.com/davereid/drush-helper/commit/e1593601e887f81e52fa11490a6c2a8f8efe5467))
* add maint:enable with logout, maint:disable, and user:logout ([#29](https://github.com/davereid/drush-helper/issues/29)) ([7505488](https://github.com/davereid/drush-helper/commit/750548841c16ab26e80c0d93733d4a2923f02260))
* add search:status, search:index and search:reset commands ([#25](https://github.com/davereid/drush-helper/issues/25)) ([8f5267b](https://github.com/davereid/drush-helper/commit/8f5267be007bd118994692f0b40084c58f3e4563))
* keep the active configuration when a config import is empty ([#34](https://github.com/davereid/drush-helper/issues/34)) ([1a04922](https://github.com/davereid/drush-helper/commit/1a0492216ddc5e9fe36a1aceb4c61bf0b72765ac))
* support Drush 14 and 15 ([#18](https://github.com/davereid/drush-helper/issues/18)) ([791ebb3](https://github.com/davereid/drush-helper/commit/791ebb341314acd5796c3a994602a22ca0759ca4))


### Bug Fixes

* don't install Drush with this package, and mark internal classes ([#39](https://github.com/davereid/drush-helper/issues/39)) ([0ec08cb](https://github.com/davereid/drush-helper/commit/0ec08cbb51e5f7ef9828155acff1b0c9cc28e421))
* honor --simulate, and harden logout and search indexing ([#40](https://github.com/davereid/drush-helper/issues/40)) ([0cd2c09](https://github.com/davereid/drush-helper/commit/0cd2c096411283fe74ee863a96107b23e0588436))


### Miscellaneous Chores

* **deps:** update amannn/action-semantic-pull-request action to v6.1.4 ([#15](https://github.com/davereid/drush-helper/issues/15)) ([c559bb5](https://github.com/davereid/drush-helper/commit/c559bb53203bee7f75c30d74ff7e9268f3730c99))

## 0.1.0 (2026-11-23)


### Bug Fixes

* make the drupal:installed command load and run ([6c303a8](https://github.com/davereid/drush-helper/commit/6c303a8acad11814f68a59cec1c21e0b17fa309b))
