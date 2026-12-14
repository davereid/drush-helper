<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use DaveReid\DrushHelper\SearchPages;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Marks search pages for reindexing, for Drupal core's dr command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(name: 'search:reset', description: 'Marks search pages for reindexing, or empties their index.')]
final class SearchResetCommand extends Command {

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
    $this
      ->addArgument('pageId', InputArgument::OPTIONAL, 'A search page ID. Asks for one when interactive, unless --all is given.')
      ->addOption('all', NULL, InputOption::VALUE_NONE, 'Use every indexable search page without asking.')
      ->addOption('clear', NULL, InputOption::VALUE_NONE, 'Empty the index instead of marking it for gradual reindexing.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $search = SearchPages::create($this->container);
    $pages = $search->choosePages($io, $input->isInteractive(), $input->getArgument('pageId'), $input->getOption('all'));
    $ids = implode(', ', array_keys($pages));
    $clear = (bool) $input->getOption('clear');
    if (!$io->confirm($clear ? sprintf('Empty the search index of %s?', $ids) : sprintf('Mark %s for reindexing?', $ids))) {
      return self::FAILURE;
    }
    foreach ($pages as $id => $page) {
      $io->success($search->reset($id, $page, $clear));
    }
    return self::SUCCESS;
  }

}
