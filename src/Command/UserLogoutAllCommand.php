<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use DaveReid\DrushHelper\Sessions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Logs every user out, for Drupal core's dr command.
 */
#[AsCommand(name: 'user:logout-all', description: 'Logs every user out, by deleting all sessions.')]
final class UserLogoutAllCommand extends Command {

  /**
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
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    if (!$io->confirm('Log every user out?')) {
      return self::FAILURE;
    }
    $count = Sessions::create($this->container)->logoutAll();
    $io->success(sprintf('Logged out all users: deleted %d sessions.', $count));
    return self::SUCCESS;
  }

}
