<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\UserSessionRepositoryInterface;
use Symfony\Component\Console\Style\StyleInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Logs every user out.
 */
final class Sessions {

  /**
   * How many user IDs to load at a time.
   */
  private const CHUNK_SIZE = 1000;

  /**
   * @param \Drupal\Core\Database\Connection $database
   *   The database.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, to list user IDs.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The user log channel.
   * @param \Drupal\Core\Session\UserSessionRepositoryInterface|null $repository
   *   Core's session repository, which Drupal 11.4 added. NULL before 11.4.
   */
  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerChannelInterface $logger,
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
   * sessions table in one query.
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
      // Core's session handler creates the table when it first saves a session.
      $count = $this->database->schema()->tableExists('sessions') ? (int) $this->database->delete('sessions')->execute() : 0;
      $this->logger->notice('Logged out all users: deleted @count sessions.', ['@count' => $count]);
      return sprintf('deleted %d sessions', $count);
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
        $this->repository->deleteAll((int) $uid);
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
