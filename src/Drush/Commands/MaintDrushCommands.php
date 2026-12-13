<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use DaveReid\DrushHelper\Command\UserLogoutAllCommand;
use DaveReid\DrushHelper\Sessions;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;
use Drush\Exceptions\UserAbortException;

/**
 * Maintenance mode and logout commands, for Drush 12 to 14.
 *
 * The maint:enable and maint:disable commands use Drush 15's names. Drush 15
 * runs maint:enable and user:logout-all on core's dr: see src/Command.
 */
class MaintDrushCommands extends DrushCommands {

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
    \Drupal::state()->set('system.maintenance_mode', TRUE);
    if ($options['logout']) {
      $result = Sessions::create(\Drupal::getContainer())->logoutAll(io: $this->io());
      $this->io()->success(sprintf('The site is in maintenance mode, and all users are logged out: %s.', $result));
    }
    else {
      $this->io()->success('The site is in maintenance mode.');
    }
  }

  /**
   * Takes the site out of maintenance mode.
   */
  #[CLI\Command(name: 'maint:disable')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  public function disable(): void {
    \Drupal::state()->set('system.maintenance_mode', FALSE);
    $this->io()->success('The site is out of maintenance mode.');
  }

  /**
   * Logs every user out, by deleting all sessions.
   *
   * @param array<string, mixed> $options
   *   The command's options.
   *
   * @throws \Drush\Exceptions\UserAbortException
   */
  #[CLI\Command(name: 'user:logout-all')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Option(name: 'table', description: UserLogoutAllCommand::TABLE_HELP)]
  public function logoutAll(array $options = ['table' => FALSE]): void {
    if (!$this->io()->confirm('Log every user out?')) {
      throw new UserAbortException();
    }
    $result = Sessions::create(\Drupal::getContainer())->logoutAll((bool) $options['table'], $this->io());
    $this->io()->success(sprintf('Logged out all users: %s.', $result));
  }

}
