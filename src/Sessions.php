<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\UserSessionRepository;
use Drupal\Core\Session\UserSessionRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Style\StyleInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Logs users out.
 *
 * @internal
 *   The commands are the API, not this class.
 */
final class Sessions {

  /**
   * How many user IDs to load at a time.
   */
  private const CHUNK_SIZE = 1000;

  /**
   * Constructs a Sessions object.
   *
   * @param \Drupal\Core\Database\Connection $database
   *   The database.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, to list user IDs.
   * @param \Psr\Log\LoggerInterface $logger
   *   The user log channel.
   * @param \Drupal\Core\Session\UserSessionRepositoryInterface|null $repository
   *   Core's session repository, which Drupal 11.4 added. NULL before 11.4.
   */
  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
    private readonly ?UserSessionRepositoryInterface $repository = NULL,
  ) {}

  /**
   * Creates the helper from the container.
   */
  public static function create(ContainerInterface $container): self {
    $repository = interface_exists(UserSessionRepositoryInterface::class) && $container->has(UserSessionRepositoryInterface::class)
      ? $container->get(UserSessionRepositoryInterface::class)
      : NULL;
    return new self($container->get('database'), $container->get('entity_type.manager'), $container->get('logger.factory')->get('user'), $repository);
  }

  /**
   * Logs every user out, and records it in the user log.
   *
   * On Drupal 11.4 and later, this deletes each user's sessions through core's
   * session repository, so sites that store sessions elsewhere are covered if
   * they replace it. Before 11.4, or with $table, it deletes every row of the
   * sessions table in one query. If logging out each user fails, such as during
   * a deploy before updatedb has run, it logs a warning and empties the table.
   *
   * @param bool $table
   *   TRUE to delete every row of the sessions table in one query, even when
   *   the session repository is available.
   * @param \Symfony\Component\Console\Style\StyleInterface|null $io
   *   Shows a progress bar while logging out each user.
   *
   * @return string
   *   What was done, e.g. "deleted 3 sessions" or "logged out 5 accounts".
   *
   * @throws \InvalidArgumentException
   *   When $table is TRUE and a module replaced core's session repository.
   * @throws \RuntimeException
   *   When a replaced session repository fails to log out each user.
   */
  public function logoutAll(bool $table = FALSE, ?StyleInterface $io = NULL): string {
    $this->checkTable($table);
    if ($table || !$this->repository) {
      return $this->deleteTable();
    }
    try {
      return $this->logoutEach($this->repository, $io);
    }
    // Code deployed before updatedb can also fail with an \Error.
    catch (\Throwable $e) {
      $io?->progressFinish();
      if ($this->isRepositoryReplaced()) {
        throw new \RuntimeException(sprintf('Could not log out each user, and %s replaced core\'s session repository, so the sessions table may not hold their sessions: %s', get_class($this->repository), $e->getMessage()), 0, $e);
      }
      $this->logger->warning('Could not log out each user, so emptied the sessions table instead: @message', ['@message' => $e->getMessage()]);
      return $this->deleteTable();
    }
  }

  /**
   * Checks a logout command's options, before it asks for confirmation.
   *
   * @throws \InvalidArgumentException
   *   When --all comes with users, or --table can't reach the sessions.
   */
  public function checkOptions(bool $all, bool $table, string $names, string $uids, string $mails): void {
    if ($all && ($names . $uids . $mails) !== '') {
      throw new \InvalidArgumentException('Give either --all or the users to log out, not both.');
    }
    $this->checkTable($table);
  }

  /**
   * Whether a module replaced core's session repository.
   *
   * Sessions may then be stored somewhere other than the sessions table.
   */
  private function isRepositoryReplaced(): bool {
    return $this->repository && !$this->repository instanceof UserSessionRepository;
  }

  /**
   * Checks that the sessions table holds the sessions, when it's to be used.
   *
   * @throws \InvalidArgumentException
   *   When $table is TRUE and a module replaced core's session repository.
   */
  private function checkTable(bool $table): void {
    if ($table && $this->isRepositoryReplaced()) {
      throw new \InvalidArgumentException(sprintf('--table only works with core\'s session repository, but %s replaced it, so sessions may not be in the sessions table.', get_class($this->repository)));
    }
  }

  /**
   * Logs out the users named, and records each in the user log.
   *
   * @param string $names
   *   A comma-separated list of user names.
   * @param string $uids
   *   A comma-separated list of user IDs.
   * @param string $mails
   *   A comma-separated list of email addresses.
   * @param bool $table
   *   TRUE to delete their rows of the sessions table in one query, even when
   *   the session repository is available.
   *
   * @return bool[]
   *   Keyed by user name: TRUE for each user logged out, FALSE for each that
   *   had no session to log out.
   *
   * @throws \InvalidArgumentException
   *   When no user is given, one of them doesn't exist, or $table is TRUE and
   *   a module replaced core's session repository.
   */
  public function logout(string $names = '', string $uids = '', string $mails = '', bool $table = FALSE): array {
    $this->checkTable($table);
    $storage = $this->entityTypeManager->getStorage('user');
    $accounts = [];
    $missing = [];
    $lookups = [
      'name' => $names,
      'uid' => $uids,
      'mail' => $mails,
    ];
    foreach ($lookups as $property => $values) {
      foreach (array_filter(array_map('trim', explode(',', $values)), fn (string $value) => $value !== '') as $value) {
        // Other databases than SQLite reject non-numeric IDs.
        $matches = $property === 'uid' && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === FALSE
          ? []
          : $storage->loadByProperties([$property => $value]);
        if ($account = reset($matches)) {
          // User 0 has no name, and holds anonymous visitors' sessions.
          $accounts[(int) $account->id()] = $account->isAnonymous() ? 'anonymous users' : $account->getAccountName();
        }
        else {
          $missing[] = $value;
        }
      }
    }
    if ($missing) {
      throw new \InvalidArgumentException(sprintf('No user matches %s.', implode(', ', $missing)));
    }
    if (!$accounts) {
      throw new \InvalidArgumentException('Give the user names, --uid, or --mail of the users to log out, or --all.');
    }
    $withSessions = $this->getSessionUids($table, array_keys($accounts));
    $results = [];
    $uids = [];
    foreach ($accounts as $uid => $name) {
      $results[$name] = $withSessions === NULL || in_array($uid, $withSessions, TRUE);
      if ($results[$name]) {
        $uids[] = $uid;
      }
    }
    if (!$uids) {
      return $results;
    }
    if ($table || !$this->repository) {
      $this->database->delete('sessions')->condition('uid', $uids, 'IN')->execute();
    }
    else {
      foreach ($uids as $uid) {
        $this->repository->deleteAll($uid);
      }
    }
    foreach ($uids as $uid) {
      $this->logger->info('Logged out @name.', ['@name' => $accounts[$uid]]);
    }
    return $results;
  }

  /**
   * Gets the IDs of users with sessions, when the sessions table holds them.
   *
   * @param bool $table
   *   TRUE when the sessions table will be used even if a module replaced
   *   core's session repository.
   * @param int[]|null $only
   *   Only check these user IDs, or NULL for all users.
   *
   * @return int[]|null
   *   The user IDs, or NULL when a module replaced core's session repository,
   *   so sessions may be stored somewhere else.
   */
  private function getSessionUids(bool $table, ?array $only = NULL): ?array {
    if (!$table && $this->isRepositoryReplaced()) {
      return NULL;
    }
    // Core's session handler creates the table when it first saves a session.
    if (!$this->database->schema()->tableExists('sessions')) {
      return [];
    }
    $query = $this->database->select('sessions', 's')->fields('s', ['uid'])->distinct()->orderBy('uid');
    if ($only !== NULL) {
      $query->condition('uid', $only, 'IN');
    }
    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   * Deletes every row of the sessions table, and logs it.
   */
  private function deleteTable(): string {
    // Core's session handler creates the table when it first saves a session.
    $count = $this->database->schema()->tableExists('sessions') ? (int) $this->database->delete('sessions')->execute() : 0;
    $this->logger->info('Logged out all users: deleted @count sessions.', ['@count' => $count]);
    return sprintf('deleted %d sessions', $count);
  }

  /**
   * Logs out each user through the session repository, and logs it.
   */
  private function logoutEach(UserSessionRepositoryInterface $repository, ?StyleInterface $io): string {
    // Only users with sessions, when the sessions table holds them all.
    $uids = $this->getSessionUids(FALSE);
    if ($uids !== NULL) {
      // No progress bar when nobody has a session.
      $io = $uids ? $io : NULL;
      $io?->progressStart(count($uids));
      foreach ($uids as $uid) {
        $repository->deleteAll($uid);
        $io?->progressAdvance();
      }
      $io?->progressFinish();
      $this->logger->info('Logged out all users: logged out @count accounts.', ['@count' => count($uids)]);
      return sprintf('logged out %d accounts', count($uids));
    }

    $storage = $this->entityTypeManager->getStorage('user');
    $query = fn () => $storage->getQuery()->accessCheck(FALSE);
    $io?->progressStart((int) $query()->count()->execute());
    $count = 0;
    // User 0 is the anonymous user, which has sessions too.
    $last = -1;
    do {
      $uids = $query()->condition('uid', $last, '>')->sort('uid')->range(0, self::CHUNK_SIZE)->execute();
      foreach ($uids as $uid) {
        $repository->deleteAll((int) $uid);
        $last = (int) $uid;
      }
      $count += count($uids);
      $io?->progressAdvance(count($uids));
    } while (count($uids) === self::CHUNK_SIZE);
    $io?->progressFinish();
    $this->logger->info('Logged out all users: logged out @count accounts.', ['@count' => $count]);
    return sprintf('logged out %d accounts', $count);
  }

}
