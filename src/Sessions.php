<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Logs every user out.
 */
final class Sessions {

  public function __construct(
    private readonly Connection $database,
    private readonly LoggerChannelInterface $logger,
  ) {}

  /**
   * Creates the helper from the container.
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('database'), $container->get('logger.factory')->get('user'));
  }

  /**
   * Logs every user out by deleting their sessions.
   *
   * shortcut: assumes core's database session handler; sites that keep
   * sessions elsewhere, such as in Redis, need their own way.
   *
   * @return int
   *   The number of sessions deleted.
   */
  public function logoutAll(): int {
    // Core's session handler creates the table when it first saves a session.
    $count = $this->database->schema()->tableExists('sessions') ? (int) $this->database->delete('sessions')->execute() : 0;
    $this->logger->notice('Logged out all users: deleted @count sessions.', ['@count' => $count]);
    return $count;
  }

}
