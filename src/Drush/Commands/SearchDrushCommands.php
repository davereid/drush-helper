<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Consolidation\SiteAlias\SiteAliasManagerAwareTrait;
use DaveReid\DrushHelper\Drush\DrushOutputTrait;
use DaveReid\DrushHelper\DrushHelper;
use DaveReid\DrushHelper\SearchPages;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;
use Drush\Exceptions\UserAbortException;
use Drush\SiteAlias\SiteAliasManagerAwareInterface;

/**
 * Commands for core's Search module, for Drush 12 to 14.
 *
 * Drush 15 runs the same commands on core's dr: see src/Command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
class SearchDrushCommands extends DrushCommands implements SiteAliasManagerAwareInterface {

  use SiteAliasManagerAwareTrait;
  use DrushOutputTrait;

  /**
   * Shows how many items each search page has indexed and has remaining.
   *
   * @param string|null $pageId
   *   A search page ID.
   * @param array<string, mixed> $options
   *   The command's options.
   */
  #[CLI\Command(name: 'search:status')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'pageId', description: 'A search page ID. Defaults to every indexable search page.')]
  #[CLI\FieldLabels(labels: [
    'id' => 'ID',
    'label' => 'Label',
    'indexed' => 'Indexed',
    'remaining' => 'Remaining',
    'total' => 'Total',
  ])]
  #[CLI\Usage(name: 'drush search:status', description: 'Shows the index status of every indexable search page.')]
  public function status(?string $pageId = NULL, array $options = ['format' => 'table']): RowsOfFields {
    return new RowsOfFields(SearchPages::create(\Drupal::getContainer())->getStatus($pageId));
  }

  /**
   * Indexes search pages, like a cron run does.
   *
   * By default each page gets one batch of search.settings' index.cron_limit
   * items, like cron. With more than one page, each is indexed in its own
   * Drush process, so memory is freed between pages and a page that fails
   * doesn't stop the others.
   *
   * @param string|null $pageId
   *   A search page ID.
   * @param array<string, mixed> $options
   *   The command's options.
   */
  #[CLI\Command(name: 'search:index')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'pageId', description: 'A search page ID. Asks for one when interactive, unless --all is given.')]
  #[CLI\Option(name: 'all', description: 'Use every indexable search page without asking.')]
  #[CLI\Option(name: 'limit', description: 'Index at least this many items of each page, rounded up to whole batches of index.cron_limit. 0 indexes until nothing remains.')]
  #[CLI\Usage(name: 'drush search:index --all', description: 'Indexes up to index.cron_limit items of every indexable search page, like cron.')]
  #[CLI\Usage(name: 'drush search:index --all --limit=0', description: 'Indexes everything remaining on every indexable search page.')]
  #[CLI\Usage(name: 'drush search:index node_search --limit=500', description: 'Indexes about 500 items of the node_search page.')]
  public function index(?string $pageId = NULL, array $options = ['all' => FALSE, 'limit' => NULL]): void {
    $limit = SearchPages::parseLimit($options['limit']);
    $search = SearchPages::create(\Drupal::getContainer());
    $pages = $search->choosePages($this->io(), $this->input()->isInteractive(), $pageId, (bool) $options['all']);
    if ($this->getConfig()->simulate()) {
      $this->success(sprintf('Would index %s.', implode(', ', array_keys($pages))));
      return;
    }

    if (count($pages) > 1) {
      $self = $this->siteAliasManager()->getSelf();
      $failed = [];
      foreach (array_keys($pages) as $id) {
        // Only Drush's global options: --all can't be used with a page ID.
        $options = ['limit' => (string) $limit] + DrushHelper::getGlobalOptions();
        $process = $this->processManager()->drush($self, 'search:index', [$id], $options);
        $process->setTimeout(NULL);
        if ($process->run($process->showRealtime()) !== 0) {
          $failed[] = $id;
        }
      }
      if ($failed) {
        throw new \RuntimeException(sprintf('Indexing failed for search pages: %s.', implode(', ', $failed)));
      }
      return;
    }
    foreach ($pages as $id => $page) {
      $this->success($search->index($this->io(), $id, $page, $limit));
    }
  }

  /**
   * Marks search pages for reindexing, or empties their index.
   *
   * @param string|null $pageId
   *   A search page ID.
   * @param array<string, mixed> $options
   *   The command's options.
   */
  #[CLI\Command(name: 'search:reset')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'pageId', description: 'A search page ID. Asks for one when interactive, unless --all is given.')]
  #[CLI\Option(name: 'all', description: 'Use every indexable search page without asking.')]
  #[CLI\Option(name: 'clear', description: 'Empty the index instead of marking it for gradual reindexing.')]
  #[CLI\Usage(name: 'drush search:reset --all', description: 'Marks every indexable search page for reindexing.')]
  #[CLI\Usage(name: 'drush search:reset node_search --clear', description: "Empties the node_search page's index.")]
  public function reset(?string $pageId = NULL, array $options = ['all' => FALSE, 'clear' => FALSE]): void {
    $search = SearchPages::create(\Drupal::getContainer());
    $pages = $search->choosePages($this->io(), $this->input()->isInteractive(), $pageId, (bool) $options['all']);
    $ids = implode(', ', array_keys($pages));
    if (!$this->io()->confirm($options['clear'] ? sprintf('Empty the search index of %s?', $ids) : sprintf('Mark %s for reindexing?', $ids))) {
      throw new UserAbortException();
    }
    if ($this->getConfig()->simulate()) {
      $this->success(sprintf($options['clear'] ? 'Would empty the search index of %s.' : 'Would mark %s for reindexing.', $ids));
      return;
    }
    foreach ($pages as $id => $page) {
      $this->success($search->reset($id, $page, (bool) $options['clear']));
    }
  }

}
