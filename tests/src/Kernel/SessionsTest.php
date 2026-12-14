<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Tests\Kernel;

use DaveReid\DrushHelper\Command\MaintDisableCommand;
use DaveReid\DrushHelper\Command\MaintEnableCommand;
use DaveReid\DrushHelper\Command\UserLogoutCommand;
use DaveReid\DrushHelper\Sessions;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Session\UserSessionRepository;
use Drupal\Core\Session\UserSessionRepositoryInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\ErrorHandler\BufferingLogger;

/**
 * Tests logging users out, maint:enable, and maint:disable, for core's dr.
 */
#[CoversClass(Sessions::class)]
#[CoversClass(UserLogoutCommand::class)]
#[CoversClass(MaintDisableCommand::class)]
#[CoversClass(MaintEnableCommand::class)]
#[Group('drush_helper')]
#[RunTestsInSeparateProcesses]
final class SessionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // Persisted, so container rebuilds keep its messages.
    $container->register(BufferingLogger::class)->addTag('logger')->addTag('persist');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    // The anonymous user, and one account: each gets a session.
    User::create(['uid' => 0, 'name' => ''])->save();
    User::create(['uid' => 5, 'name' => 'editor', 'mail' => 'editor@example.com'])->save();
    // An account with no session, which is skipped when the sessions table
    // holds every session.
    User::create(['uid' => 6, 'name' => 'writer'])->save();
  }

  /**
   * Tests user:logout --all, with no sessions table, declining, and confirming.
   */
  public function testLogoutAll(): void {
    // Core creates the sessions table when it first saves a session.
    $this->assertSame(Command::SUCCESS, $this->runCommand(UserLogoutCommand::class, ['--all' => TRUE])->getStatusCode());
    $this->assertCount(1, $this->getLogs());

    $this->createSessions();
    $tester = $this->runCommand(UserLogoutCommand::class, ['--all' => TRUE], ['no']);
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertSame(2, $this->countSessions());

    // Drupal 11.4 and later log out each account with a session through the
    // session repository: not writer, who has none.
    $tester = $this->runCommand(UserLogoutCommand::class, ['--all' => TRUE]);
    $expected = interface_exists(UserSessionRepositoryInterface::class) ? 'logged out 2 accounts' : 'deleted 2 sessions';
    $this->assertStringContainsString("Logged out all users: $expected.", $tester->getDisplay());
    $this->assertSame(0, $this->countSessions());
    $this->assertSame(["Logged out all users: $expected."], $this->getLogs());

    $this->createSessions();
    $tester = $this->runCommand(UserLogoutCommand::class, ['--all' => TRUE, '--table' => TRUE]);
    $this->assertStringContainsString('Logged out all users: deleted 2 sessions.', $tester->getDisplay());
    $this->assertSame(0, $this->countSessions());
    $this->assertSame(['Logged out all users: deleted 2 sessions.'], $this->getLogs());
  }

  /**
   * Tests user:logout with user names, IDs, and emails, and its errors.
   */
  public function testLogoutUsers(): void {
    $inputs = [
      ['names' => 'editor'],
      ['--uid' => '5'],
      ['--mail' => 'editor@example.com', '--table' => TRUE],
    ];
    foreach ($inputs as $input) {
      $this->createSessions();
      $tester = $this->runCommand(UserLogoutCommand::class, $input);
      $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
      $this->assertStringContainsString('Logged out user: editor', $tester->getDisplay());
      // The anonymous user's session is left.
      $this->assertSame(1, $this->countSessions());
      $this->assertSame(['Logged out editor.'], $this->getLogs());
    }

    // An account with no session is reported, not logged out.
    $this->createSessions();
    $tester = $this->runCommand(UserLogoutCommand::class, ['names' => 'editor,writer']);
    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
    $this->assertStringContainsString('Logged out user: editor', $display);
    $this->assertStringContainsString('writer had no session.', $display);
    $this->assertSame(1, $this->countSessions());
    $this->assertSame(['Logged out editor.'], $this->getLogs());

    // User 0 holds anonymous visitors' sessions.
    $this->createSessions();
    $tester = $this->runCommand(UserLogoutCommand::class, ['--uid' => '0']);
    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringContainsString('Logged out user: anonymous users', $tester->getDisplay());
    $this->assertSame(1, $this->countSessions());
    $this->assertSame(['Logged out anonymous users.'], $this->getLogs());

    $this->createSessions();
    $errors = [
      'Give the user names, --uid, or --mail of the users to log out, or --all.' => [],
      'No user matches nobody, 99.' => ['names' => 'editor,nobody', '--uid' => '99'],
      'No user matches abc, -1.' => ['--uid' => 'abc,-1'],
      'Give either --all or the users to log out, not both.' => ['names' => 'editor', '--all' => TRUE],
    ];
    foreach ($errors as $message => $input) {
      $tester = $this->runCommand(UserLogoutCommand::class, $input);
      $this->assertSame(Command::FAILURE, $tester->getStatusCode());
      $this->assertStringContainsString($message, preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }
    $this->assertSame(2, $this->countSessions());
    $this->assertSame([], $this->getLogs());
  }

  /**
   * Tests that each account is logged out through the session repository.
   */
  public function testRepository(): void {
    if (!interface_exists(UserSessionRepositoryInterface::class)) {
      $this->markTestSkipped('Drupal 11.4 added the session repository.');
    }
    $repository = new class() implements UserSessionRepositoryInterface {

      /**
       * The user IDs logged out.
       *
       * @var list<int>
       */
      public array $uids = [];

      /**
       * {@inheritdoc}
       */
      public function deleteAll(int $uid): void {
        $this->uids[] = $uid;
      }

    };
    $sessions = new Sessions($this->container->get('database'), $this->container->get('entity_type.manager'), $this->container->get('logger.factory')->get('user'), $repository);
    // A replaced repository can't say who has sessions, so every account is
    // logged out.
    $this->assertSame('logged out 3 accounts', $sessions->logoutAll());
    $this->assertSame([0, 5, 6], $repository->uids);
    $this->assertSame(['Logged out all users: logged out 3 accounts.'], $this->getLogs());

    // --table fails, since sessions may not be in the sessions table.
    $this->createSessions();
    $calls = [
      fn () => $sessions->checkOptions(FALSE, TRUE, 'editor', '', ''),
      fn () => $sessions->logout('editor', table: TRUE),
      fn () => $sessions->logoutAll(TRUE),
    ];
    foreach ($calls as $call) {
      try {
        $call();
        $this->fail('--table with a replaced session repository should fail.');
      }
      catch (\InvalidArgumentException $e) {
        $this->assertStringContainsString('--table only works with core\'s session repository', $e->getMessage());
      }
    }
    $this->assertSame(2, $this->countSessions());
    $this->assertSame([], $this->getLogs());

    // When a replaced repository fails, it fails too: the sessions table may
    // not hold the sessions.
    $failing = new class() implements UserSessionRepositoryInterface {

      /**
       * {@inheritdoc}
       */
      public function deleteAll(int $uid): void {
        throw new \RuntimeException('Pending entity updates.');
      }

    };
    $this->createSessions();
    $sessions = new Sessions($this->container->get('database'), $this->container->get('entity_type.manager'), $this->container->get('logger.factory')->get('user'), $failing);
    try {
      $sessions->logoutAll();
      $this->fail('A failing replaced repository should fail.');
    }
    catch (\RuntimeException $e) {
      $this->assertStringContainsString('replaced core\'s session repository, so the sessions table may not hold their sessions: Pending entity updates.', $e->getMessage());
    }
    $this->assertSame(2, $this->countSessions());
    $this->assertSame([], $this->getLogs());

    // When core's repository fails, it empties the sessions table instead.
    // Core's class is readonly, so a mock stands in for a subclass.
    $failing = $this->createMock(UserSessionRepository::class);
    $failing->method('deleteAll')->willThrowException(new \RuntimeException('Pending entity updates.'));
    $sessions = new Sessions($this->container->get('database'), $this->container->get('entity_type.manager'), $this->container->get('logger.factory')->get('user'), $failing);
    $this->assertSame('deleted 2 sessions', $sessions->logoutAll());
    $this->assertSame(0, $this->countSessions());
    $this->assertSame([
      'Could not log out each user, so emptied the sessions table instead: Pending entity updates.',
      'Logged out all users: deleted 2 sessions.',
    ], $this->getLogs());
  }

  /**
   * Tests that maint:enable logs everyone out unless given --no-logout.
   *
   * Then maint:disable, which sites without Drush get.
   */
  public function testMaintEnable(): void {
    $this->createSessions();
    $this->runCommand(MaintEnableCommand::class, ['--no-logout' => TRUE]);
    $this->assertTrue($this->container->get('state')->get('system.maintenance_mode'));
    $this->assertSame(2, $this->countSessions());

    $this->container->get('state')->set('system.maintenance_mode', FALSE);
    $tester = $this->runCommand(MaintEnableCommand::class);
    $this->assertTrue($this->container->get('state')->get('system.maintenance_mode'));
    $this->assertStringContainsString('all users are logged out', $tester->getDisplay());
    $this->assertSame(0, $this->countSessions());
    $this->assertCount(1, $this->getLogs());

    $tester = $this->runCommand(MaintDisableCommand::class);
    $this->assertFalse($this->container->get('state')->get('system.maintenance_mode'));
    $this->assertStringContainsString('The site is out of maintenance mode.', $tester->getDisplay());
  }

  /**
   * Saves two sessions, through core's session handler.
   */
  private function createSessions(): void {
    $handler = $this->container->get('session_handler.storage');
    $handler->write('drush_helper_test_1', 'data');
    $handler->write('drush_helper_test_2', 'data');
    $this->container->get('database')->update('sessions')->fields(['uid' => 5])->condition('sid', $this->container->get('database')->select('sessions', 's')->fields('s', ['sid'])->range(0, 1)->execute()->fetchField())->execute();
    $this->assertSame(2, $this->countSessions());
  }

  /**
   * Gets the messages logged in the user channel, and clears the logs.
   *
   * @return string[]
   *   The messages, with their placeholders replaced.
   */
  private function getLogs(): array {
    $logger = $this->container->get(BufferingLogger::class);
    assert($logger instanceof BufferingLogger);
    $logs = array_filter($logger->cleanLogs(), fn (array $log) => ($log[2]['channel'] ?? NULL) === 'user');
    return array_values(array_map(fn (array $log) => strtr((string) $log[1], array_map('strval', array_filter($log[2], fn ($value, $key) => is_string($key) && str_starts_with($key, '@'), ARRAY_FILTER_USE_BOTH))), $logs));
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
   * @param class-string<\DaveReid\DrushHelper\Command\UserLogoutCommand|\DaveReid\DrushHelper\Command\MaintEnableCommand|\DaveReid\DrushHelper\Command\MaintDisableCommand> $class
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
