<?php

/**
 * @file
 * Post-update hooks that tests/functional.sh lists and resets.
 */

declare(strict_types=1);

/**
 * Implements hook_removed_post_updates().
 */
function drush_helper_hooks_removed_post_updates(): array {
  return ['drush_helper_hooks_post_update_gone' => '1.0.0'];
}

/**
 * Does nothing.
 */
function drush_helper_hooks_post_update_first(array &$sandbox): void {
}
