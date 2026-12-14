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
 * Deletes modules' schema versions, for Drupal core's dr command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(
  name: 'updatedb:schema-delete',
  description: 'Deletes a module\'s schema version, such as one left by a removed module.',
  aliases: [
    'module:schema-version:delete',
    'msvd',
    'module:schema-version:cleanup',
    'msvc',
  ],
)]
final class SchemaDeleteCommand extends Command {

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
    $this->addArgument('module', InputArgument::OPTIONAL, 'The module. Asks which removed modules\' schema versions to delete when not given.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $schema = SchemaVersions::create($this->container);
    $modules = $schema->getModulesToDelete($io, $input->isInteractive(), $input->getArgument('module'));
    if (!$modules) {
      $io->success('No removed modules have schema versions.');
      return self::SUCCESS;
    }
    $list = $schema->describe(...$modules);
    if (!$io->confirm(sprintf('Delete the schema versions of %s?', $list))) {
      return self::FAILURE;
    }
    $schema->delete(...$modules);
    $io->success(sprintf('Deleted the schema versions of %s.', $list));
    return self::SUCCESS;
  }

}
