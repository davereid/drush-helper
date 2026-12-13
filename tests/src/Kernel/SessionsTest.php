<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Tests\Kernel;

use DaveReid\DrushHelper\Command\MaintEnableCommand;
use DaveReid\DrushHelper\Command\UserLogoutAllCommand;
use DaveReid\DrushHelper\Sessions;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests logging every user out, and maint:enable, for core's dr command.
 */
#[CoversClass(Sessions::class)]
#[CoversClass(UserLogoutAllCommand::class)]
#[CoversClass(MaintEnableCommand::class)]
#[Group('drush_helper')]
#[RunTestsInSeparateProcesses]
final class SessionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['dblog', 'system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('dblog', ['watchdog']);
  }

  /**
   * Tests user:logout-all, with no sessions table, declining, and confirming.
   */
  public function testLogoutAll(): void {
    // Core creates the sessions table when it first saves a session.
    $this->assertStringContainsString('deleted 0 sessions', $this->runCommand(UserLogoutAllCommand::class)->getDisplay());

    $this->createSessions();
    $tester = $this->runCommand(UserLogoutAllCommand::class, [], ['no']);
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertSame(2, $this->countSessions());

    $tester = $this->runCommand(UserLogoutAllCommand::class);
    $this->assertStringContainsString('Logged out all users: deleted 2 sessions.', $tester->getDisplay());
    $this->assertSame(0, $this->countSessions());
    $log = $this->container->get('database')->select('watchdog', 'w')
      ->fields('w', ['type', 'message', 'variables'])
      ->condition('message', 'Logged out all users%', 'LIKE')
      ->orderBy('wid', 'DESC')
      ->execute()
      ->fetchObject();
    $this->assertSame('user', $log->type);
    $this->assertSame(['@count' => 2], unserialize($log->variables, ['allowed_classes' => FALSE]));
  }

  /**
   * Tests that maint:enable logs everyone out unless given --no-logout.
   */
  public function testMaintEnable(): void {
    $this->createSessions();
    $this->runCommand(MaintEnableCommand::class, ['--no-logout' => TRUE]);
    $this->assertTrue($this->container->get('state')->get('system.maintenance_mode'));
    $this->assertSame(2, $this->countSessions());

    $this->container->get('state')->set('system.maintenance_mode', FALSE);
    $tester = $this->runCommand(MaintEnableCommand::class);
    $this->assertTrue($this->container->get('state')->get('system.maintenance_mode'));
    $this->assertStringContainsString('deleted 2', $tester->getDisplay());
    $this->assertSame(0, $this->countSessions());
  }

  /**
   * Saves two sessions, through core's session handler.
   */
  private function createSessions(): void {
    $handler = $this->container->get('session_handler.storage');
    $handler->write('drush_helper_test_1', 'data');
    $handler->write('drush_helper_test_2', 'data');
    $this->assertSame(2, $this->countSessions());
  }

  /**
   * Counts the saved sessions.
   */
  private function countSessions(): int {
    return (int) $this->container->get('database')->select('sessions')->countQuery()->execute()->fetchField();
  }

  /**
   * Runs a command, interactively when there are answers to give.
   *
   * @param class-string<\Symfony\Component\Console\Command\Command> $class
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

}
