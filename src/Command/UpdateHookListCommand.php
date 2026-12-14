<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use DaveReid\DrushHelper\UpdateHooks;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists post-update or deploy hooks, for Drupal core's dr command.
 *
 * DrushHelperServiceProvider registers it as updatedb:post-update-list and
 * deploy:hook-list.
 *
 * @internal
 *   The commands are the API, not this class.
 */
final class UpdateHookListCommand extends Command {

  /**
   * Constructs the command.
   *
   * @param string $name
   *   The command name.
   * @param string $type
   *   UpdateHooks::POST_UPDATE or UpdateHooks::DEPLOY.
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container, to build UpdateHooks only when the command runs: before
   *   Drupal is installed, building it fails.
   */
  public function __construct(
    string $name,
    private readonly string $type,
    private readonly ContainerInterface $container,
  ) {
    parent::__construct($name);
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->setDescription($this->type === UpdateHooks::POST_UPDATE
      ? 'Lists post-update hooks: the ones that have run, then pending ones.'
      : 'Lists deploy hooks: the ones that have run, then pending ones.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    (new SymfonyStyle($input, $output))->table(
      ['Extension', 'Hook', 'Status'],
      UpdateHooks::create($this->container, $this->type)->getList(),
    );
    return self::SUCCESS;
  }

}
