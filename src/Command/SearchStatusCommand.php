<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use DaveReid\DrushHelper\SearchPages;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows search pages' index status, for Drupal core's dr command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(name: 'search:status', description: 'Shows how many items each search page has indexed and has remaining.')]
final class SearchStatusCommand extends Command {

  /**
   * Constructs the command.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container, to build SearchPages only when the command runs.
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
    $this->addArgument('pageId', InputArgument::OPTIONAL, 'A search page ID. Defaults to every indexable search page.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $rows = SearchPages::create($this->container)->getStatus($input->getArgument('pageId'));
    (new SymfonyStyle($input, $output))->table(['ID', 'Label', 'Indexed', 'Remaining', 'Total'], array_map('array_values', $rows));
    return self::SUCCESS;
  }

}
