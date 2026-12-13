<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Tests\Kernel;

use DaveReid\DrushHelper\Command\SchemaDeleteCommand;
use DaveReid\DrushHelper\Command\SchemaGetCommand;
use DaveReid\DrushHelper\Command\SchemaListCommand;
use DaveReid\DrushHelper\Command\SchemaSetCommand;
use DaveReid\DrushHelper\SchemaVersions;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\ErrorHandler\BufferingLogger;

/**
 * Tests the schema version commands for core's dr, and SchemaVersions.
 *
 * Uses the drush_helper_hooks module in tests/modules, which has updates
 * 8002 and 8003 and removed the ones up to 8001.
 */
#[CoversClass(SchemaVersions::class)]
#[CoversClass(SchemaListCommand::class)]
#[CoversClass(SchemaGetCommand::class)]
#[CoversClass(SchemaSetCommand::class)]
#[CoversClass(SchemaDeleteCommand::class)]
#[Group('drush_helper')]
#[RunTestsInSeparateProcesses]
final class SchemaVersionsTest extends KernelTestBase {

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
    // A full install, which sets the schema version to the newest update.
    $this->container->get('module_installer')->install(['drush_helper_hooks']);
    // A schema version left by a module removed without uninstalling it.
    $this->registry()->setInstalledVersion('gone', 9001);
    // Messages from the installs.
    $this->logger()->cleanLogs();
  }

  /**
   * Tests listing, including pending updates and removed modules.
   */
  public function testList(): void {
    $this->registry()->setInstalledVersion('drush_helper_hooks', 8002);
    $output = $this->runCommand(SchemaListCommand::class)->getDisplay();
    $this->assertMatchesRegularExpression('/drush_helper_hooks +8002 +8003 +8001 +pending/', $output);
    $this->assertMatchesRegularExpression('/gone +9001 +removed/', $output);

    // Asked, "all" is the default, and a module lists only that module.
    $this->assertStringContainsString('gone', $this->runCommand(SchemaListCommand::class, [], [''])->getDisplay());
    $this->registry()->setInstalledVersion('drush_helper_hooks', 8003);
    $output = $this->runCommand(SchemaListCommand::class, [], ['drush_helper_hooks'])->getDisplay();
    $this->assertMatchesRegularExpression('/drush_helper_hooks +8003 +8003 +8001 +current/', $output);
    $this->assertStringNotContainsString('gone', $output);

    $this->expectExceptionMessage('nope has no schema version.');
    $this->runCommand(SchemaListCommand::class, ['module' => 'nope']);
  }

  /**
   * Tests getting a version, by name and by choosing the module.
   */
  public function testGet(): void {
    $this->assertSame("8003\n", $this->runCommand(SchemaGetCommand::class, ['module' => 'drush_helper_hooks'])->getDisplay());
    $tester = $this->runCommand(SchemaGetCommand::class, [], ['drush_helper_hooks']);
    $this->assertStringEndsWith("8003\n", $tester->getDisplay());

    try {
      $this->runCommand(SchemaGetCommand::class);
      $this->fail('Getting a version without a module or a way to ask should fail.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertSame('Give the module.', $e->getMessage());
    }
    $this->expectExceptionMessage('The gone module is not installed.');
    $this->runCommand(SchemaGetCommand::class, ['module' => 'gone']);
  }

  /**
   * Tests setting a version given as a number or relative to the current one.
   */
  public function testSet(): void {
    $tester = $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => 'current-1'], ['yes']);
    $this->assertStringContainsString('Set drush_helper_hooks from schema version 8003 to 8002?', $tester->getDisplay());
    $this->assertSame(8002, $this->registry()->getInstalledVersion('drush_helper_hooks'));
    $this->assertSame(['Set the schema version of drush_helper_hooks from 8003 to 8002.'], $this->getLogs());
    $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => 'current+1']);
    $this->assertSame(8003, $this->registry()->getInstalledVersion('drush_helper_hooks'));
    $this->assertSame(['Set the schema version of drush_helper_hooks from 8002 to 8003.'], $this->getLogs());

    $tester = $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => '8003']);
    $this->assertStringContainsString('already at schema version 8003', $tester->getDisplay());

    // Below hook_update_last_removed() (8001) or core's minimum (8000) fails.
    $errors = [
      '8x' => '8x is not a schema version',
      'current' => 'current is not a schema version',
      '8000' => '8000 is lower than drush_helper_hooks_update_last_removed(), 8001',
      'current-3' => '8000 is lower than drush_helper_hooks_update_last_removed(), 8001',
      '7999' => 'can\'t be lower than 8000',
    ];
    foreach ($errors as $version => $error) {
      try {
        // PHP turns numeric keys into integers.
        $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => (string) $version]);
        $this->fail(sprintf('Setting the version to %s should fail.', $version));
      }
      catch (\InvalidArgumentException $e) {
        $this->assertStringContainsString($error, $e->getMessage());
        $this->assertSame(8003, $this->registry()->getInstalledVersion('drush_helper_hooks'));
      }
    }
    $this->assertSame([], $this->getLogs());
  }

  /**
   * Tests choosing the module and version, and declining.
   */
  public function testSetChoice(): void {
    $tester = $this->runCommand(SchemaSetCommand::class, [], ['drush_helper_hooks', '8002', 'no']);
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    // The choices: hook_update_last_removed(), then the updates below 8003.
    $this->assertMatchesRegularExpression('/\[8001\] 8001\s+\[8002\] 8002\s+>/', $tester->getDisplay());
    $this->assertSame(8003, $this->registry()->getInstalledVersion('drush_helper_hooks'));
    $this->assertSame([], $this->getLogs());

    $this->runCommand(SchemaSetCommand::class, [], ['drush_helper_hooks', '8002', 'yes']);
    $this->assertSame(8002, $this->registry()->getInstalledVersion('drush_helper_hooks'));
    $this->assertSame(['Set the schema version of drush_helper_hooks from 8003 to 8002.'], $this->getLogs());
  }

  /**
   * Tests deleting by name, including an installed module's, with a warning.
   */
  public function testDelete(): void {
    $tester = $this->runCommand(SchemaDeleteCommand::class, ['module' => 'gone'], ['yes']);
    $this->assertStringContainsString('Delete the schema versions of gone (9001)?', $tester->getDisplay());
    $this->assertArrayNotHasKey('gone', $this->registry()->getAllInstalledVersions());
    $this->assertSame(['Deleted the schema version of gone, which was 9001.'], $this->getLogs());

    $tester = $this->runCommand(SchemaDeleteCommand::class, ['module' => 'drush_helper_hooks'], ['no']);
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString('drush_helper_hooks is installed: uninstall it instead', $tester->getDisplay());
    $this->assertSame(8003, $this->registry()->getInstalledVersion('drush_helper_hooks'));

    $this->expectExceptionMessage('gone has no schema version.');
    $this->runCommand(SchemaDeleteCommand::class, ['module' => 'gone']);
  }

  /**
   * Tests deleting removed modules' versions: chosen, "All", or without asking.
   */
  public function testDeleteChoice(): void {
    $this->registry()->setInstalledVersion('also_gone', 8000);

    $tester = $this->runCommand(SchemaDeleteCommand::class, [], ['gone', 'yes']);
    $this->assertMatchesRegularExpression('/\[all +\] All\s+\[also_gone\] also_gone\s+\[gone +\] gone/', $tester->getDisplay());
    $this->assertSame(['also_gone'], array_keys(array_diff_key($this->registry()->getAllInstalledVersions(), $this->container->get('module_handler')->getModuleList())));
    $this->assertSame(['Deleted the schema version of gone, which was 9001.'], $this->getLogs());

    $this->registry()->setInstalledVersion('gone', 9001);
    $this->runCommand(SchemaDeleteCommand::class, [], ['all', 'yes']);
    $this->assertSame([
      'Deleted the schema version of also_gone, which was 8000.',
      'Deleted the schema version of gone, which was 9001.',
    ], $this->getLogs());
    $this->assertSame([], array_diff_key($this->registry()->getAllInstalledVersions(), $this->container->get('module_handler')->getModuleList()));

    $tester = $this->runCommand(SchemaDeleteCommand::class, [], ['all', 'yes']);
    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringContainsString('No removed modules have schema versions.', $tester->getDisplay());

    // Without a way to ask, it deletes them all, as Helper's cleanup did.
    $this->registry()->setInstalledVersion('also_gone', 8000);
    $this->registry()->setInstalledVersion('gone', 9001);
    $this->assertSame(Command::SUCCESS, $this->runCommand(SchemaDeleteCommand::class)->getStatusCode());
    $this->assertSame([
      'Deleted the schema version of also_gone, which was 8000.',
      'Deleted the schema version of gone, which was 9001.',
    ], $this->getLogs());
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
    return array_values(array_map(fn (array $log) => strtr((string) $log[1], array_map('strval', array_filter($log[2], fn ($value, $key) => is_string($key) && str_starts_with($key, '@'), ARRAY_FILTER_USE_BOTH))), $logs));
  }

  /**
   * Gets core's update hook registry.
   */
  private function registry(): object {
    return $this->container->get('update.update_hook_registry');
  }

  /**
   * Runs a command, interactively when there are answers to give.
   *
   * @param class-string<\DaveReid\DrushHelper\Command\SchemaListCommand|\DaveReid\DrushHelper\Command\SchemaGetCommand|\DaveReid\DrushHelper\Command\SchemaSetCommand|\DaveReid\DrushHelper\Command\SchemaDeleteCommand> $class
   *   The command class.
   * @param array<string, mixed> $input
   *   The arguments.
   * @param list<string> $answers
   *   Answers to its questions. Confirmations default to yes.
   */
  private function runCommand(string $class, array $input = [], array $answers = []): CommandTester {
    $tester = new CommandTester(new $class($this->container));
    $tester->setInputs($answers);
    $tester->execute($input, ['interactive' => (bool) $answers]);
    return $tester;
  }

}
