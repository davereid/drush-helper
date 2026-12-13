<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use DaveReid\DrushHelper\Sessions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Logs every user out, for Drupal core's dr command.
 */
#[AsCommand(name: 'user:logout-all', description: 'Logs every user out, by deleting all sessions.')]
final class UserLogoutAllCommand extends Command {

  /**
   * The --table option's help, shared with the Drush command.
   */
  public const TABLE_HELP = 'Delete every row of the sessions table in one query, instead of logging out each user through core\'s session repository. Faster, but only for sessions stored in the database.';

  /**
   * Constructs the command.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container, to build Sessions only when the command runs.
   */
  public function __construct(
    private readonly ContainerInterface $container,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addOption('table', NULL, InputOption::VALUE_NONE, self::TABLE_HELP);
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    if (!$io->confirm('Log every user out?')) {
      return self::FAILURE;
    }
    $result = Sessions::create($this->container)->logoutAll($input->getOption('table'), $io);
    $io->success(sprintf('Logged out all users: %s.', $result));
    return self::SUCCESS;
  }

}
