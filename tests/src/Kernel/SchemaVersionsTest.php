<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Tests\Kernel;

use DaveReid\DrushHelper\Command\SchemaDeleteCommand;
use DaveReid\DrushHelper\Command\SchemaGetCommand;
use DaveReid\DrushHelper\Command\SchemaListCommand;
use DaveReid\DrushHelper\Command\SchemaSetCommand;
use DaveReid\DrushHelper\SchemaVersions;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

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
  protected function setUp(): void {
    parent::setUp();
    // A full install, which sets the schema version to the newest update.
    $this->container->get('module_installer')->install(['drush_helper_hooks']);
    // A schema version left by a module removed without uninstalling it.
    $this->registry()->setInstalledVersion('gone', 9001);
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
    $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => 'current-1']);
    $this->assertSame(8002, $this->registry()->getInstalledVersion('drush_helper_hooks'));
    $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => 'current+1']);
    $this->assertSame(8003, $this->registry()->getInstalledVersion('drush_helper_hooks'));

    // Below hook_update_last_removed() is allowed, with a warning.
    $tester = $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => '8000']);
    $this->assertStringContainsString('lower than drush_helper_hooks_update_last_removed(), 8001', $tester->getDisplay());
    $this->assertSame(8000, $this->registry()->getInstalledVersion('drush_helper_hooks'));

    $tester = $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => '8000']);
    $this->assertStringContainsString('already at schema version 8000', $tester->getDisplay());

    foreach (['8x', 'current', '7999'] as $version) {
      try {
        $this->runCommand(SchemaSetCommand::class, ['module' => 'drush_helper_hooks', 'version' => $version]);
        $this->fail(sprintf('Setting the version to %s should fail.', $version));
      }
      catch (\InvalidArgumentException) {
        $this->assertSame(8000, $this->registry()->getInstalledVersion('drush_helper_hooks'));
      }
    }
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

    $this->runCommand(SchemaSetCommand::class, [], ['drush_helper_hooks', '8002', 'yes']);
    $this->assertSame(8002, $this->registry()->getInstalledVersion('drush_helper_hooks'));
  }

  /**
   * Tests deleting by name, including an installed module's, with a warning.
   */
  public function testDelete(): void {
    $this->runCommand(SchemaDeleteCommand::class, ['module' => 'gone']);
    $this->assertArrayNotHasKey('gone', $this->registry()->getAllInstalledVersions());

    $tester = $this->runCommand(SchemaDeleteCommand::class, ['module' => 'drush_helper_hooks'], ['no']);
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString('drush_helper_hooks is installed: uninstall it instead', $tester->getDisplay());
    $this->assertSame(8003, $this->registry()->getInstalledVersion('drush_helper_hooks'));

    $this->expectExceptionMessage('gone has no schema version.');
    $this->runCommand(SchemaDeleteCommand::class, ['module' => 'gone']);
  }

  /**
   * Tests choosing removed modules' versions to delete, with "All".
   */
  public function testDeleteChoice(): void {
    $this->registry()->setInstalledVersion('also_gone', 8000);

    $tester = $this->runCommand(SchemaDeleteCommand::class, [], ['gone', 'yes']);
    $this->assertMatchesRegularExpression('/\[all +\] All\s+\[also_gone\] also_gone\s+\[gone +\] gone/', $tester->getDisplay());
    $this->assertSame(['also_gone'], array_keys(array_diff_key($this->registry()->getAllInstalledVersions(), $this->container->get('module_handler')->getModuleList())));

    $this->registry()->setInstalledVersion('gone', 9001);
    $this->runCommand(SchemaDeleteCommand::class, [], ['all', 'yes']);
    $this->assertSame([], array_diff_key($this->registry()->getAllInstalledVersions(), $this->container->get('module_handler')->getModuleList()));

    $this->expectExceptionMessage('No removed modules have schema versions.');
    $this->runCommand(SchemaDeleteCommand::class, [], ['all', 'yes']);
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
   * @param class-string<\Symfony\Component\Console\Command\Command> $class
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
