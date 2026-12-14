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
 * Turns maintenance mode on and logs every user out, for core's dr command.
 *
 * DrushHelperServiceProvider puts it in place of Drush 15's maint:enable, or
 * core's once it has one, to add --no-logout.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(name: 'maint:enable', description: 'Puts the site into maintenance mode, and logs every user out.')]
final class MaintEnableCommand extends Command {

  /**
   * Constructs the command.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container, to get services only when the command runs.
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
    $this->addOption('logout', NULL, InputOption::VALUE_NEGATABLE, 'Log every user out. Use --no-logout to keep them logged in.', TRUE);
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $this->container->get('state')->set('system.maintenance_mode', TRUE);
    if ($input->getOption('logout')) {
      $result = Sessions::create($this->container)->logoutAll(io: $io);
      $io->success(sprintf('The site is in maintenance mode, and all users are logged out: %s.', $result));
    }
    else {
      $io->success('The site is in maintenance mode.');
    }
    return self::SUCCESS;
  }

}
