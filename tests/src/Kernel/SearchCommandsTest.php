<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Tests\Kernel;

use DaveReid\DrushHelper\Command\SearchIndexCommand;
use DaveReid\DrushHelper\Command\SearchResetCommand;
use DaveReid\DrushHelper\Command\SearchStatusCommand;
use DaveReid\DrushHelper\SearchPages;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\search\Entity\SearchPage;
use Drupal\search\Plugin\SearchIndexingInterface;
use Drupal\search\Plugin\SearchPluginBase;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the search commands for core's dr, and SearchPages behind them.
 */
#[CoversClass(SearchPages::class)]
#[CoversClass(SearchStatusCommand::class)]
#[CoversClass(SearchIndexCommand::class)]
#[CoversClass(SearchResetCommand::class)]
#[Group('drush_helper')]
#[RunTestsInSeparateProcesses]
final class SearchCommandsTest extends KernelTestBase {

  use NodeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'search', 'system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    // Drupal 12 moved Search to the drupal/search project.
    if (!class_exists(SearchPluginBase::class)) {
      $this->markTestSkipped('The Search module is not available.');
    }
    parent::setUp();
    // Node and user search moved to the search_node (Drupal 11.4) and
    // search_user (Drupal 11.5) modules.
    $modules = $this->container->get('extension.list.module');
    $this->enableModules(array_values(array_filter(['search_node', 'search_user'], $modules->exists(...))));
    $this->installSchema('node', 'node_access');
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('search', ['search_index', 'search_dataset', 'search_total']);
    $this->installConfig(['search', 'system']);
    $this->config('search.settings')->set('index.cron_limit', 2)->save();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    for ($i = 0; $i < 5; $i++) {
      $this->createNode(['type' => 'page']);
    }
    // Node search pages, the second sharing the first's index. search_node
    // installs node_search itself.
    foreach (['node_search' => 'Content', 'second' => 'Second'] as $id => $label) {
      SearchPage::load($id) ?? SearchPage::create([
        'id' => $id,
        'label' => $label,
        'path' => $id,
        'plugin' => 'node_search',
      ])->save();
    }
    // User search isn't indexable, so the commands leave it out.
    SearchPage::load('user_search') ?? SearchPage::create([
      'id' => 'user_search',
      'label' => 'Users',
      'path' => 'user',
      'plugin' => 'user_search',
    ])->save();
  }

  /**
   * Tests search:status.
   */
  public function testStatus(): void {
    $this->runCommand(SearchIndexCommand::class, ['pageId' => 'node_search']);
    $output = $this->runCommand(SearchStatusCommand::class)->getDisplay();
    $this->assertMatchesRegularExpression('/node_search +Content +2 +3 +5/', $output);
    $this->assertMatchesRegularExpression('/second +Second +2 +3 +5/', $output);
    $this->assertStringNotContainsString('user_search', $output);

    $this->expectExceptionMessage('user_search is not an enabled, indexable search page.');
    $this->runCommand(SearchStatusCommand::class, ['pageId' => 'user_search']);
  }

  /**
   * Tests that disabled pages are left out, and that no pages is an error.
   */
  public function testDisabled(): void {
    SearchPage::load('second')->disable()->save();
    $this->assertStringNotContainsString('second', $this->runCommand(SearchStatusCommand::class)->getDisplay());
    SearchPage::load('node_search')->disable()->save();
    $this->expectExceptionMessage('There are no enabled, indexable search pages.');
    $this->runCommand(SearchIndexCommand::class, ['--all' => TRUE]);
  }

  /**
   * Tests search:index and its --limit.
   */
  public function testIndex(): void {
    // Without --limit, one batch, like cron.
    $tester = $this->runCommand(SearchIndexCommand::class, ['pageId' => 'node_search']);
    $this->assertStringContainsString('Indexed 2 node_search items, 3 items remaining.', $tester->getDisplay());
    $this->assertRemaining(3);
    // --limit is rounded up to whole batches.
    $this->runCommand(SearchIndexCommand::class, ['pageId' => 'node_search', '--limit' => '1']);
    $this->assertRemaining(1);
    // --limit=0 indexes until nothing remains, on every page with --all.
    $tester = $this->runCommand(SearchIndexCommand::class, ['--all' => TRUE, '--limit' => '0']);
    $this->assertStringContainsString('Indexed 1 node_search items, 0 items remaining.', $tester->getDisplay());
    $this->assertStringContainsString('Indexed 0 second items, 0 items remaining.', $tester->getDisplay());
    $this->assertRemaining(0);
  }

  /**
   * Tests that search:index rejects an invalid --limit.
   */
  public function testIndexInvalidLimit(): void {
    $this->expectExceptionMessage('--limit must be a whole number of 0 or more.');
    $this->runCommand(SearchIndexCommand::class, ['pageId' => 'node_search', '--limit' => '-1']);
  }

  /**
   * Tests that search:index stops when indexing makes no progress.
   */
  public function testIndexNoProgress(): void {
    // With a cron limit of 0, node search indexes nothing.
    $this->config('search.settings')->set('index.cron_limit', 0)->save();
    $this->expectExceptionMessage('Indexing node_search made no progress with 5 items remaining.');
    $this->runCommand(SearchIndexCommand::class, ['pageId' => 'node_search', '--limit' => '0']);
  }

  /**
   * Tests search:reset, with and without --clear, and declining.
   */
  public function testReset(): void {
    $this->runCommand(SearchIndexCommand::class, ['pageId' => 'node_search', '--limit' => '0']);

    $tester = $this->runCommand(SearchResetCommand::class, ['pageId' => 'node_search'], ['no']);
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertRemaining(0);

    // Marked items stay in the index until they're reindexed.
    $this->runCommand(SearchResetCommand::class, ['pageId' => 'node_search']);
    $this->assertRemaining(5);
    $this->assertSame(5, $this->countIndexedItems());

    $this->runCommand(SearchResetCommand::class, ['--all' => TRUE, '--clear' => TRUE]);
    $this->assertRemaining(5);
    $this->assertSame(0, $this->countIndexedItems());
  }

  /**
   * Tests choosing a page when none is given.
   */
  public function testChoosePage(): void {
    $tester = $this->runCommand(SearchIndexCommand::class, [], ['node_search']);
    $this->assertStringContainsString('All search pages', $tester->getDisplay());
    $this->assertStringContainsString('Indexed 2 node_search items', $tester->getDisplay());
    $this->assertStringNotContainsString('second items', $tester->getDisplay());

    // "All search pages" is the default. The pages share an index, so the
    // second indexes what's left after the first's batch.
    $tester = $this->runCommand(SearchIndexCommand::class, [], ['']);
    $this->assertStringContainsString('Indexed 2 node_search items, 1 items remaining.', $tester->getDisplay());
    $this->assertStringContainsString('Indexed 1 second items, 0 items remaining.', $tester->getDisplay());
  }

  /**
   * Tests that a page ID and --all can't be combined.
   */
  public function testPageAndAll(): void {
    $this->expectExceptionMessage('Give either a search page ID or --all, not both.');
    $this->runCommand(SearchResetCommand::class, ['pageId' => 'node_search', '--all' => TRUE]);
  }

  /**
   * Runs a command, interactively when there are answers to give.
   *
   * @param class-string<\DaveReid\DrushHelper\Command\SearchStatusCommand|\DaveReid\DrushHelper\Command\SearchIndexCommand|\DaveReid\DrushHelper\Command\SearchResetCommand> $class
   *   The command class.
   * @param array<string, mixed> $input
   *   The arguments and options.
   * @param list<string> $answers
   *   Answers to its questions. Confirmations default to yes.
   */
  private function runCommand(string $class, array $input = [], array $answers = []): CommandTester {
    $tester = new CommandTester(new $class($this->container));
    $tester->setInputs($answers);
    $tester->execute($input, ['interactive' => (bool) $answers]);
    return $tester;
  }

  /**
   * Asserts how many nodes node search has left to index.
   */
  private function assertRemaining(int $expected): void {
    $plugin = SearchPage::load('node_search')->getPlugin();
    $this->assertInstanceOf(SearchIndexingInterface::class, $plugin);
    $this->assertEquals($expected, $plugin->indexStatus()['remaining']);
  }

  /**
   * Counts the nodes in node search's index, including ones to reindex.
   */
  private function countIndexedItems(): int {
    return (int) $this->container->get('database')->select('search_dataset')
      ->condition('type', 'node_search')
      ->countQuery()
      ->execute()
      ->fetchField();
  }

}
