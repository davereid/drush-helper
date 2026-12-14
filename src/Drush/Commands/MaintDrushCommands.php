<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use DaveReid\DrushHelper\Command\UserLogoutCommand;
use DaveReid\DrushHelper\Drush\SuccessMessageTrait;
use DaveReid\DrushHelper\Sessions;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;
use Drush\Exceptions\UserAbortException;

/**
 * Maintenance mode and logout commands, for Drush 12 to 14.
 *
 * The maint:enable and maint:disable commands use Drush 15's names. Drush 15
 * runs maint:enable and user:logout on core's dr: see src/Command.
 */
class MaintDrushCommands extends DrushCommands {

  use SuccessMessageTrait;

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
    \Drupal::state()->set('system.maintenance_mode', FALSE);
    $this->success('The site is out of maintenance mode.');
  }

  /**
   * Logs users out, by deleting their sessions.
   *
   * @param string $names
   *   The user names.
   * @param array<string, mixed> $options
   *   The command's options.
   *
   * @throws \Drush\Exceptions\UserAbortException
   */
  #[CLI\Command(name: 'user:logout')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'names', description: UserLogoutCommand::NAMES_HELP)]
  #[CLI\Option(name: 'uid', description: UserLogoutCommand::UID_HELP)]
  #[CLI\Option(name: 'mail', description: UserLogoutCommand::MAIL_HELP)]
  #[CLI\Option(name: 'all', description: UserLogoutCommand::ALL_HELP)]
  #[CLI\Option(name: 'table', description: UserLogoutCommand::TABLE_HELP)]
  #[CLI\Usage(name: 'drush user:logout editor,admin', description: 'Logs out the users named editor and admin.')]
  #[CLI\Usage(name: 'drush user:logout --all', description: 'Logs every user out.')]
  public function logout(
    string $names = '',
    array $options = [
      'uid' => '',
      'mail' => '',
      'all' => FALSE,
      'table' => FALSE,
    ],
  ): void {
    $sessions = Sessions::create(\Drupal::getContainer());
    $all = (bool) $options['all'];
    $sessions->checkOptions($all, (bool) $options['table'], $names, (string) $options['uid'], (string) $options['mail']);
    if (!$all) {
      foreach ($sessions->logout($names, (string) $options['uid'], (string) $options['mail'], (bool) $options['table']) as $name => $hadSession) {
        $hadSession ? $this->success(sprintf('Logged out user: %s', $name)) : $this->io()->note(sprintf('%s had no session.', $name));
      }
      return;
    }
    if (!$this->io()->confirm('Log every user out?')) {
      throw new UserAbortException();
    }
    $this->success(sprintf('Logged out all users: %s.', $sessions->logoutAll((bool) $options['table'], $this->io())));
  }

}
