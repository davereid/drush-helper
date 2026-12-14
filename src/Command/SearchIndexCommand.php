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
 * Indexes search pages, for Drupal core's dr command.
 *
 * Unlike the Drush command, it indexes several pages in one process: dr has
 * no way to start itself again.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(name: 'search:index', description: 'Indexes search pages, like a cron run does.')]
final class SearchIndexCommand extends Command {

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
      ->addOption('limit', NULL, InputOption::VALUE_REQUIRED, 'Index at least this many items of each page, rounded up to whole batches of index.cron_limit. 0 indexes until nothing remains.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $limit = SearchPages::parseLimit($input->getOption('limit'));
    $search = SearchPages::create($this->container);
    foreach ($search->choosePages($io, $input->isInteractive(), $input->getArgument('pageId'), $input->getOption('all')) as $id => $page) {
      $io->success($search->index($io, $id, $page, $limit));
    }
    return self::SUCCESS;
  }

}
