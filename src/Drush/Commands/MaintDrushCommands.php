<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use DaveReid\DrushHelper\Drush\DrushOutputTrait;
use DaveReid\DrushHelper\Sessions;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;

/**
 * Maintenance mode commands, for Drush 12 to 14.
 *
 * The maint:enable and maint:disable commands use Drush 15's names. Drush 15
 * runs maint:enable on core's dr: see src/Command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
class MaintDrushCommands extends DrushCommands {

  use DrushOutputTrait;

  /**
   * Puts the site into maintenance mode, and logs every user out.
   *
   * @param array<string, mixed> $options
   *   The command's options.
   */
  #[CLI\Command(name: 'maint:enable')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Option(name: 'logout', description: 'Log every user out. Use --no-logout to keep them logged in.')]
  #[CLI\Usage(name: 'drush maint:enable --no-logout', description: 'Puts the site into maintenance mode, and leaves users logged in.')]
  public function enable(array $options = ['logout' => TRUE]): void {
    if ($this->getConfig()->simulate()) {
      $this->success($options['logout'] ? 'Would put the site into maintenance mode, and log every user out.' : 'Would put the site into maintenance mode.');
      return;
    }
    \Drupal::state()->set('system.maintenance_mode', TRUE);
    if ($options['logout']) {
      $result = Sessions::create(\Drupal::getContainer())->logoutAll(io: $this->io());
      $this->success(sprintf('The site is in maintenance mode, and all users are logged out: %s.', $result));
    }
    else {
      $this->success('The site is in maintenance mode.');
    }
  }

  /**
   * Takes the site out of maintenance mode.
   */
  #[CLI\Command(name: 'maint:disable')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  public function disable(): void {
    if ($this->getConfig()->simulate()) {
      $this->success('Would take the site out of maintenance mode.');
      return;
    }
    \Drupal::state()->set('system.maintenance_mode', FALSE);
    $this->success('The site is out of maintenance mode.');
  }

}
