<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use DaveReid\DrushHelper\SchemaVersions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists modules' schema versions, for Drupal core's dr command.
 */
#[AsCommand(name: 'updatedb:schema-list', description: 'Lists modules\' schema versions, newest and last removed updates, and the schema versions of removed modules.')]
final class SchemaListCommand extends Command {

  /**
   * Constructs the command.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container, to build SchemaVersions only when the command runs.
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
    $this->addArgument('module', InputArgument::OPTIONAL, 'One module. Asks, with all of them as the default, when not given.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $schema = SchemaVersions::create($this->container);
    $rows = $schema->getList($schema->chooseModuleToList($io, $input->isInteractive(), $input->getArgument('module')));
    $io->table(['Module', 'Schema', 'Latest', 'Last removed', 'Status'], array_map('array_values', $rows));
    return self::SUCCESS;
  }

}
