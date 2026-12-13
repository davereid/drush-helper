<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drush\Drush;

/**
 * Helpers for Drush 12 to 14 commands.
 *
 * Drush passes every option given on the command line to the subprocesses it
 * starts (Drush::redispatchOptions()), including a command's own options, which
 * the subprocess may not accept. These pass on only Drush's global options.
 *
 * Drush 15 has no Drush class or drush_backend_batch_process(), so these
 * don't work there.
 *
 * @see https://github.com/drush-ops/drush/issues/6711
 */
final class DrushHelper {

  /**
   * Gets the options to pass to a Drush subprocess: only global ones.
   *
   * @return array<string, mixed>
   *   Drush::redispatchOptions() without the current command's own options,
   *   for Drush::drush() or the process manager.
   */
  public static function getGlobalOptions(): array {
    return self::withGlobalOptions(fn (): array => Drush::redispatchOptions());
  }

  /**
   * Runs the batch, passing only Drush's global options to its subprocess.
   *
   * @param string $command
   *   The command that processes the batch.
   * @param array<int, string> $args
   *   The command's arguments.
   *
   * @return mixed
   *   What drush_backend_batch_process() returns.
   */
  public static function processBatch(string $command = 'batch:process', array $args = []): mixed {
    return self::withGlobalOptions(fn (): mixed => drush_backend_batch_process($command, $args));
  }

  /**
   * Calls a function with only Drush's global options in runtime.options.
   *
   * Drush::redispatchOptions() passes on the options that runtime.options
   * names, so this narrows it during the call and restores it afterwards.
   */
  private static function withGlobalOptions(callable $callback): mixed {
    $config = Drush::config();
    $names = $config->get('runtime.options') ?? [];
    $definition = Drush::getApplication()->getDefinition();
    $config->set('runtime.options', array_values(array_filter(
      $names,
      fn (string $name): bool => $definition->hasOption($name) || $definition->hasShortcut($name),
    )));
    try {
      return $callback();
    }
    finally {
      $config->set('runtime.options', $names);
    }
  }

}
