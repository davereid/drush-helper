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
 * Sets a module's schema version, for Drupal core's dr command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(
  name: 'updatedb:schema-set',
  description: 'Sets a module\'s schema version, so updatedb runs the updates after it.',
  aliases: [
    'module:schema-version:set',
    'msvs',
  ],
)]
final class SchemaSetCommand extends Command {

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
    $this
      ->addArgument('module', InputArgument::OPTIONAL, 'The module. Asks for one when not given.')
      ->addArgument('version', InputArgument::OPTIONAL, 'The schema version, or current-N or current+N. Asks for one when not given.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $schema = SchemaVersions::create($this->container);
    $module = $schema->chooseModule($io, $input->isInteractive(), $input->getArgument('module'));
    $current = $schema->get($module);
    $version = $schema->chooseVersion($io, $input->isInteractive(), $module, $input->getArgument('version'));
    if ($version === $current) {
      $io->success(sprintf('%s is already at schema version %d.', $module, $current));
      return self::SUCCESS;
    }
    if (!$io->confirm(sprintf('Set %s from schema version %d to %d?', $module, $current, $version))) {
      return self::FAILURE;
    }
    $schema->set($module, $version);
    $io->success(sprintf('Set %s from schema version %d to %d.', $module, $current, $version));
    return self::SUCCESS;
  }

}
