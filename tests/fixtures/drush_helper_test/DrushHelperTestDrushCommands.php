<?php

declare(strict_types=1);

namespace Drush\Commands\drush_helper_test;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use DaveReid\DrushHelper\DrushHelper;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;

/**
 * Commands that tests/functional.sh runs to check DrushHelper.
 */
class DrushHelperTestDrushCommands extends DrushCommands {

  /**
   * Runs a batch with DrushHelper::processBatch().
   */
  #[CLI\Command(name: 'drush-helper-test:batch')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Option(name: 'tag', description: 'A repeatable option.')]
  #[CLI\FieldLabels(labels: ['result' => 'Result'])]
  public function batch(array $options = ['format' => 'csv', 'tag' => []]): RowsOfFields {
    \Drupal::state()->delete('drush_helper_test');
    batch_set(['operations' => [[[self::class, 'operation'], []]]]);
    DrushHelper::processBatch();
    return new RowsOfFields([['result' => \Drupal::state()->get('drush_helper_test', 'not run')]]);
  }

  /**
   * Prints the names of the options DrushHelper::getGlobalOptions() returns.
   */
  #[CLI\Command(name: 'drush-helper-test:global-options')]
  #[CLI\Option(name: 'tag', description: 'A repeatable option.')]
  public function globalOptions(array $options = ['tag' => []]): string {
    return implode(',', array_keys(DrushHelper::getGlobalOptions()));
  }

  /**
   * Batch operation.
   */
  public static function operation(array &$context): void {
    \Drupal::state()->set('drush_helper_test', 'ran');
  }

}
