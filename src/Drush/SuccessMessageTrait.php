<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush;

use Drush\Drush;

/**
 * Reports success the way the running Drush's own commands do.
 *
 * Drush 12 and 13 print one [success] log line, and Drush 14 prints a success
 * box: its logger has no "success" level.
 */
trait SuccessMessageTrait {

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

}
