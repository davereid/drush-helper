<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush;

use Drush\Drush;

/**
 * Reports results the way the running Drush's own commands do.
 *
 * Drush 12 and 13 print one log line, such as [success], and Drush 14 prints a
 * box: its logger has no "success" level.
 */
trait DrushOutputTrait {

  /**
   * Reports a successful result.
   */
  protected function success(string $message): void {
    if ((int) Drush::getMajorVersion() < 14) {
      $this->logger()?->success($message);
    }
    else {
      $this->io()->success($message);
    }
  }

  /**
   * Reports a result worth noting, such as something left as it was.
   */
  protected function notice(string $message): void {
    if ((int) Drush::getMajorVersion() < 14) {
      $this->logger()?->notice($message);
    }
    else {
      $this->io()->note($message);
    }
  }

}
