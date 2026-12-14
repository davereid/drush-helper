<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\search\Plugin\SearchIndexingInterface;
use Drupal\search\SearchPageInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows, indexes and resets the indexes of core Search module's pages.
 *
 * The search commands for Drush 12 to 14 and for core's dr share it. Search
 * pages are loaded as config entities, so it works without the Search module's
 * services.
 *
 * @internal
 *   The commands are the API, not this class.
 */
final class SearchPages {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Creates the helper, or fails when the Search module isn't enabled.
   *
   * @throws \RuntimeException
   */
  public static function create(ContainerInterface $container): self {
    if (!$container->get('module_handler')->moduleExists('search')) {
      throw new \RuntimeException('The Search module is not enabled.');
    }
    return new self($container->get('entity_type.manager'));
  }

  /**
   * Gets indexable search pages.
   *
   * @param string|null $pageId
   *   A search page ID, or NULL for every enabled, indexable search page.
   *
   * @return \Drupal\search\SearchPageInterface[]
   *   The search pages, keyed by ID.
   *
   * @throws \RuntimeException
   *   When the page doesn't exist, is disabled or isn't indexable.
   */
  public function getPages(?string $pageId = NULL): array {
    $storage = $this->entityTypeManager->getStorage('search_page');
    $loaded = $pageId === NULL ? $storage->loadByProperties(['status' => TRUE]) : [$pageId => $storage->load($pageId)];
    $pages = [];
    foreach ($loaded as $id => $page) {
      if ($page instanceof SearchPageInterface && $page->status() && $page->isIndexable()) {
        $pages[$id] = $page;
      }
    }
    if ($pageId !== NULL && !$pages) {
      throw new \RuntimeException(sprintf('%s is not an enabled, indexable search page.', $pageId));
    }
    return $pages;
  }

  /**
   * Gets the pages a command should use, asking which when none is given.
   *
   * With --all, without interaction, or with only one page, every page is
   * used.
   *
   * @return \Drupal\search\SearchPageInterface[]
   *   The search pages, keyed by ID.
   *
   * @throws \RuntimeException
   */
  public function choosePages(SymfonyStyle $io, bool $interactive, ?string $pageId, bool $all): array {
    if ($all && $pageId !== NULL) {
      throw new \RuntimeException('Give either a search page ID or --all, not both.');
    }
    $pages = $this->getPages($pageId);
    if (!$pages) {
      throw new \RuntimeException('There are no enabled, indexable search pages.');
    }
    if ($pageId !== NULL || $all || !$interactive || count($pages) < 2) {
      return $pages;
    }
    $choices = ['all' => 'All search pages'] + array_map(static fn (SearchPageInterface $page): string => (string) $page->label(), $pages);
    $choice = $io->choice('Choose a search page', $choices, 'all');
    return $choice === 'all' ? $pages : [$choice => $pages[$choice]];
  }

  /**
   * Gets each page's index status.
   *
   * @return array<string, array{id: string, label: string, indexed: int, remaining: int, total: int}>
   *   Rows keyed by page ID.
   */
  public function getStatus(?string $pageId = NULL): array {
    $rows = [];
    foreach ($this->getPages($pageId) as $id => $page) {
      $status = self::plugin($page)->indexStatus();
      $rows[$id] = [
        'id' => $id,
        'label' => (string) $page->label(),
        'indexed' => $status['total'] - $status['remaining'],
        'remaining' => $status['remaining'],
        'total' => $status['total'],
      ];
    }
    return $rows;
  }

  /**
   * Reads the --limit option.
   *
   * @param mixed $limit
   *   The option's value: NULL when not given, and FALSE for --limit=0 in
   *   Drush, whose annotated commands turn 0 into FALSE when the default is
   *   NULL.
   *
   * @return int
   *   The number of items to index at least, or 0 for all of them.
   *
   * @throws \RuntimeException
   */
  public static function parseLimit(mixed $limit): int {
    // Without --limit, index one batch, like cron.
    $limit = match ($limit) {
      NULL => 1,
      FALSE => 0,
      default => filter_var($limit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]),
    };
    if ($limit === FALSE) {
      throw new \RuntimeException('--limit must be a whole number of 0 or more.');
    }
    return $limit;
  }

  /**
   * Indexes a page, like a cron run does, showing progress.
   *
   * Each call to the plugin's updateIndex() indexes up to search.settings'
   * index.cron_limit items, so the limit is rounded up to whole batches.
   *
   * @param \Symfony\Component\Console\Style\SymfonyStyle $io
   *   Shows the progress bar.
   * @param string $id
   *   The search page ID.
   * @param \Drupal\search\SearchPageInterface $page
   *   The search page.
   * @param int $limit
   *   Index at least this many items, or 0 for all of them.
   *
   * @return string
   *   The result, for the command to report.
   *
   * @throws \RuntimeException
   *   When indexing makes no progress.
   */
  public function index(SymfonyStyle $io, string $id, SearchPageInterface $page, int $limit): string {
    $plugin = self::plugin($page);
    $indexed = 0;
    $remaining = (int) $plugin->indexStatus()['remaining'];
    if (!$remaining) {
      return sprintf('Indexed 0 %s items, 0 items remaining.', $id);
    }
    // ProgressBar raises its maximum when a batch goes past the limit.
    $progress = $io->createProgressBar($limit ? min($remaining, $limit) : $remaining);
    $progress->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%');
    $progress->start();
    $stalled = 0;
    while ($remaining > 0 && (!$limit || $indexed < $limit)) {
      $plugin->updateIndex();
      $left = (int) $plugin->indexStatus()['remaining'];
      // Guard against plugins that leave items they can't index. Content added
      // while indexing can hide one batch's progress, so allow a few.
      if ($left >= $remaining) {
        if (++$stalled === 3) {
          throw new \RuntimeException(sprintf('Indexing %s made no progress with %d items remaining.', $id, $left));
        }
        $remaining = $left;
        continue;
      }
      $stalled = 0;
      $indexed += $remaining - $left;
      $remaining = $left;
      $progress->setProgress($indexed);
    }
    $progress->finish();
    $io->newLine();
    return sprintf('Indexed %d %s items, %d items remaining.', $indexed, $id, $remaining);
  }

  /**
   * Marks a page for reindexing, or empties its index.
   *
   * @return string
   *   The result, for the command to report.
   */
  public function reset(string $id, SearchPageInterface $page, bool $clear): string {
    if ($clear) {
      self::plugin($page)->indexClear();
      return sprintf('Cleared the search index of %s.', $id);
    }
    self::plugin($page)->markForReindex();
    return sprintf('Marked %s for reindexing.', $id);
  }

  /**
   * Gets the indexing plugin of a page from getPages().
   */
  private static function plugin(SearchPageInterface $page): SearchIndexingInterface {
    $plugin = $page->getPlugin();
    assert($plugin instanceof SearchIndexingInterface);
    return $plugin;
  }

}
