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
 * Prints a module's schema version, for Drupal core's dr command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(
  name: 'updatedb:schema-get',
  description: 'Prints a module\'s schema version.',
  aliases: [
    'module:schema-version:get',
    'msvg',
  ],
)]
final class SchemaGetCommand extends Command {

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
    $this->addArgument('module', InputArgument::OPTIONAL, 'The module. Asks for one when not given.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $schema = SchemaVersions::create($this->container);
    $module = $schema->chooseModule(new SymfonyStyle($input, $output), $input->isInteractive(), $input->getArgument('module'));
    $output->writeln((string) $schema->get($module));
    return self::SUCCESS;
  }

}
