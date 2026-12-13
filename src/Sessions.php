<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\UserSessionRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Style\StyleInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Logs users out.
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
   * Logs every user out, and records a notice in the user log.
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
   */
  public function logoutAll(bool $table = FALSE, ?StyleInterface $io = NULL): string {
    if ($table || !$this->repository) {
      return $this->deleteTable();
    }
    try {
      return $this->logoutEach($this->repository, $io);
    }
    catch (\Exception $e) {
      $io?->progressFinish();
      $this->logger->warning('Could not log out each user, so emptied the sessions table instead: @message', ['@message' => $e->getMessage()]);
      return $this->deleteTable();
    }
  }

  /**
   * Checks that a logout command was given --all or users, but not both.
   *
   * @throws \InvalidArgumentException
   *   When --all comes with users.
   */
  public static function checkOptions(bool $all, string $names, string $uids, string $mails): void {
    if ($all && ($names . $uids . $mails) !== '') {
      throw new \InvalidArgumentException('Give either --all or the users to log out, not both.');
    }
  }

  /**
   * Logs out the users named, and records a notice in the user log for each.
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
   * @return string
   *   The names of the users logged out, e.g. "editor, admin".
   *
   * @throws \InvalidArgumentException
   *   When no user is given, or one of them doesn't exist.
   */
  public function logout(string $names = '', string $uids = '', string $mails = '', bool $table = FALSE): string {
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
        $matches = $storage->loadByProperties([$property => $value]);
        if ($account = reset($matches)) {
          $accounts[(int) $account->id()] = $account->getAccountName();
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
    if ($table || !$this->repository) {
      if ($this->database->schema()->tableExists('sessions')) {
        $this->database->delete('sessions')->condition('uid', array_keys($accounts), 'IN')->execute();
      }
    }
    else {
      foreach (array_keys($accounts) as $uid) {
        $this->repository->deleteAll($uid);
      }
    }
    foreach ($accounts as $name) {
      $this->logger->notice('Logged out @name.', ['@name' => $name]);
    }
    return implode(', ', $accounts);
  }

  /**
   * Deletes every row of the sessions table, and logs a notice.
   */
  private function deleteTable(): string {
    // Core's session handler creates the table when it first saves a session.
    $count = $this->database->schema()->tableExists('sessions') ? (int) $this->database->delete('sessions')->execute() : 0;
    $this->logger->notice('Logged out all users: deleted @count sessions.', ['@count' => $count]);
    return sprintf('deleted %d sessions', $count);
  }

  /**
   * Logs out each user through the session repository, and logs a notice.
   */
  private function logoutEach(UserSessionRepositoryInterface $repository, ?StyleInterface $io): string {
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
    $this->logger->notice('Logged out all users: logged out @count accounts.', ['@count' => $count]);
    return sprintf('logged out %d accounts', $count);
  }

}
