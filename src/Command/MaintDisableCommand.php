<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Turns maintenance mode off, for core's dr command.
 *
 * DrushHelperServiceProvider only adds it when neither Drush 15 nor core has a
 * maint:disable, so sites without Drush can undo maint:enable.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(name: 'maint:disable', description: 'Takes the site out of maintenance mode.')]
final class MaintDisableCommand extends Command {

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
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $this->container->get('state')->set('system.maintenance_mode', FALSE);
    (new SymfonyStyle($input, $output))->success('The site is out of maintenance mode.');
    return self::SUCCESS;
  }

}
