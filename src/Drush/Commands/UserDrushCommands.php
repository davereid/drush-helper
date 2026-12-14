<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use DaveReid\DrushHelper\Command\UserLogoutCommand;
use DaveReid\DrushHelper\Drush\DrushOutputTrait;
use DaveReid\DrushHelper\Sessions;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;
use Drush\Exceptions\UserAbortException;

/**
 * User commands, for Drush 12 to 14.
 *
 * Drush 15 runs user:logout on core's dr: see src/Command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
class UserDrushCommands extends DrushCommands {

  use DrushOutputTrait;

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
    if ($this->getConfig()->simulate()) {
      $this->success($all ? 'Would log every user out.' : 'Would log out the users given.');
      return;
    }
    if (!$all) {
      foreach ($sessions->logout($names, (string) $options['uid'], (string) $options['mail'], (bool) $options['table']) as $name => $hadSession) {
        if ($hadSession) {
          $this->success(sprintf('Logged out user: %s', $name));
        }
        else {
          $this->notice(sprintf('%s had no session.', $name));
        }
      }
      return;
    }
    if (!$this->io()->confirm('Log every user out?')) {
      throw new UserAbortException();
    }
    $this->success(sprintf('Logged out all users: %s.', $sessions->logoutAll((bool) $options['table'], $this->io())));
  }

}
