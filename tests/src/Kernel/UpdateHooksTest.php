<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Tests\Kernel;

use DaveReid\DrushHelper\Command\UpdateHookListCommand;
use DaveReid\DrushHelper\Command\UpdateHookResetCommand;
use DaveReid\DrushHelper\UpdateHooks;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\ErrorHandler\BufferingLogger;

/**
 * Tests the hook commands for core's dr, and UpdateHooks behind them.
 *
 * Uses the drush_helper_hooks module and drush_helper_hooks_theme theme in
 * tests/modules and tests/themes.
 */
#[CoversClass(UpdateHooks::class)]
#[CoversClass(UpdateHookListCommand::class)]
#[CoversClass(UpdateHookResetCommand::class)]
#[Group('drush_helper')]
#[RunTestsInSeparateProcesses]
final class UpdateHooksTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // Persisted, so module installs' container rebuilds keep its messages.
    $container->register(BufferingLogger::class)->addTag('logger')->addTag('persist');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // A full install, which records the extensions' post-update hooks as run.
    $this->container->get('module_installer')->install(['drush_helper_hooks']);
    $this->container->get('theme_installer')->install(['drush_helper_hooks_theme']);
    // Messages from the installs.
    $this->logger()->cleanLogs();
  }

  /**
   * Tests the list of post-update hooks.
   */
  public function testPostUpdateList(): void {
    $list = $this->hooks(UpdateHooks::POST_UPDATE)->getList();
    $this->assertContains(['extension' => 'drush_helper_hooks', 'name' => 'first', 'status' => 'done'], $list);
    $this->assertContains(['extension' => 'drush_helper_hooks_theme', 'name' => 'first', 'status' => 'done'], $list);
    $this->assertContains(['extension' => 'drush_helper_hooks', 'name' => 'gone', 'status' => 'removed'], $list);

    $this->hooks(UpdateHooks::POST_UPDATE)->reset('drush_helper_hooks_theme_post_update_first');
    $this->assertContains(['extension' => 'drush_helper_hooks_theme', 'name' => 'first', 'status' => 'pending'], $this->hooks(UpdateHooks::POST_UPDATE)->getList());
    $this->assertSame(['Reset drush_helper_hooks_theme_post_update_first, so it runs again.'], $this->getLogs());
  }

  /**
   * Tests the list of deploy hooks: run ones in recorded order, then pending.
   */
  public function testDeployList(): void {
    $this->assertSame([
      ['extension' => 'drush_helper_hooks', 'name' => 'first', 'status' => 'pending'],
      ['extension' => 'drush_helper_hooks', 'name' => 'second', 'status' => 'pending'],
    ], $this->hooks(UpdateHooks::DEPLOY)->getList());

    $this->recordDeployHooks('second');
    $this->assertSame([
      ['extension' => 'drush_helper_hooks', 'name' => 'second', 'status' => 'done'],
      ['extension' => 'drush_helper_hooks', 'name' => 'first', 'status' => 'pending'],
    ], $this->hooks(UpdateHooks::DEPLOY)->getList());

    $output = $this->runCommand('deploy:hook-list', UpdateHooks::DEPLOY)->getDisplay();
    $this->assertMatchesRegularExpression('/drush_helper_hooks +second +done/', $output);
  }

  /**
   * Tests resetting a hook by name, and the errors for bad arguments.
   */
  public function testResetByName(): void {
    $this->recordDeployHooks('first', 'second');
    $first = ['extension' => 'drush_helper_hooks', 'name' => 'first'];
    $tester = $this->runCommand('deploy:hook-reset', UpdateHooks::DEPLOY, $first);
    $this->assertStringContainsString('Reset drush_helper_hooks_deploy_first(), so they run again.', $tester->getDisplay());
    $this->assertSame(['drush_helper_hooks_deploy_second'], $this->hooks(UpdateHooks::DEPLOY)->getDone());
    $this->assertSame(['Reset drush_helper_hooks_deploy_first, so it runs again.'], $this->getLogs());

    try {
      $this->runCommand('deploy:hook-reset', UpdateHooks::DEPLOY, $first);
      $this->fail('Resetting a hook that has not run should fail.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertSame('drush_helper_hooks_deploy_first() has not run.', $e->getMessage());
    }

    $this->expectExceptionMessage('Give the extension and the hook name.');
    $this->runCommand('deploy:hook-reset', UpdateHooks::DEPLOY, ['extension' => 'drush_helper_hooks']);
  }

  /**
   * Tests choosing hooks to reset, including "All" for an extension.
   */
  public function testResetChoice(): void {
    $this->recordDeployHooks('first', 'second');
    $extension = ['extension' => 'drush_helper_hooks'];
    $first = 'drush_helper_hooks_deploy_first';

    // Declining the confirmation changes nothing.
    $tester = $this->runCommand('deploy:hook-reset', UpdateHooks::DEPLOY, $extension, [$first, 'no']);
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertCount(2, $this->hooks(UpdateHooks::DEPLOY)->getDone());
    $this->assertSame([], $this->getLogs());

    $tester = $this->runCommand('deploy:hook-reset', UpdateHooks::DEPLOY, $extension, [$first, 'yes']);
    $this->assertStringContainsString('All', $tester->getDisplay());
    $this->assertSame(['drush_helper_hooks_deploy_second'], $this->hooks(UpdateHooks::DEPLOY)->getDone());
    $this->assertSame(["Reset $first, so it runs again."], $this->getLogs());

    $this->recordDeployHooks('first', 'second');
    $this->runCommand('deploy:hook-reset', UpdateHooks::DEPLOY, $extension, ['all', 'yes']);
    $this->assertSame([], $this->hooks(UpdateHooks::DEPLOY)->getDone());
    $this->assertSame([
      'Reset drush_helper_hooks_deploy_first, so it runs again.',
      'Reset drush_helper_hooks_deploy_second, so it runs again.',
    ], $this->getLogs());

    // Without an extension there's no "All": it would rerun core's hooks too.
    $answers = ['drush_helper_hooks_theme_post_update_first', 'yes'];
    $tester = $this->runCommand('updatedb:post-update-reset', UpdateHooks::POST_UPDATE, [], $answers);
    $this->assertStringNotContainsString('[all', $tester->getDisplay());
    $this->assertNotContains('drush_helper_hooks_theme_post_update_first', $this->hooks(UpdateHooks::POST_UPDATE)->getDone());
    $this->assertSame(['Reset drush_helper_hooks_theme_post_update_first, so it runs again.'], $this->getLogs());
  }

  /**
   * Gets the logger collecting the logged messages.
   */
  private function logger(): BufferingLogger {
    $logger = $this->container->get(BufferingLogger::class);
    assert($logger instanceof BufferingLogger);
    return $logger;
  }

  /**
   * Gets the messages logged in the update channel, and clears the logs.
   *
   * @return string[]
   *   The messages, with their placeholders replaced.
   */
  private function getLogs(): array {
    $logs = array_filter($this->logger()->cleanLogs(), fn (array $log) => ($log[2]['channel'] ?? NULL) === 'update');
    return array_values(array_map(fn (array $log) => strtr((string) $log[1], array_filter($log[2], 'is_string')), $logs));
  }

  /**
   * Gets the helper for one kind of hook.
   */
  private function hooks(string $type): UpdateHooks {
    return UpdateHooks::create($this->container, $type);
  }

  /**
   * Records the fixture's deploy hooks as run, in the order given.
   */
  private function recordDeployHooks(string ...$names): void {
    $this->container->get('keyvalue')->get('deploy_hook')->set('existing_updates', array_map(fn (string $name): string => "drush_helper_hooks_deploy_$name", $names));
  }

  /**
   * Runs a list or reset command, interactively when there are answers.
   *
   * @param string $name
   *   The command name.
   * @param string $type
   *   UpdateHooks::POST_UPDATE or UpdateHooks::DEPLOY.
   * @param array<string, mixed> $input
   *   The arguments.
   * @param list<string> $answers
   *   Answers to its questions.
   */
  private function runCommand(string $name, string $type, array $input = [], array $answers = []): CommandTester {
    $class = str_ends_with($name, '-list') ? UpdateHookListCommand::class : UpdateHookResetCommand::class;
    $tester = new CommandTester(new $class($name, $type, $this->container));
    $tester->setInputs($answers);
    $tester->execute($input, ['interactive' => (bool) $answers]);
    return $tester;
  }

}
