<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use DaveReid\DrushHelper\UpdateHooks;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Resets a post-update or deploy hook, for Drupal core's dr command.
 *
 * DrushHelperServiceProvider registers it as updatedb:post-update-reset and
 * deploy:hook-reset.
 *
 * @internal
 *   The commands are the API, not this class.
 */
final class UpdateHookResetCommand extends Command {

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
    $runner = $this->type === UpdateHooks::POST_UPDATE ? 'updatedb' : 'deploy:hook';
    $this
      ->setDescription(sprintf('Resets a %s hook, so %s runs it again.', $this->type === UpdateHooks::POST_UPDATE ? 'post-update' : 'deploy', $runner))
      ->addArgument('extension', InputArgument::OPTIONAL, 'The module or theme.')
      ->addArgument('name', InputArgument::OPTIONAL, sprintf('The hook name, without the extension and "_%s_".', $this->type));
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $hooks = UpdateHooks::create($this->container, $this->type);
    $functions = $hooks->getFunctionsToReset($io, $input->isInteractive(), $input->getArgument('extension'), $input->getArgument('name'));
    $list = implode(', ', array_map(fn (string $function): string => $function . '()', $functions));
    if (!$io->confirm(sprintf('Run %s again?', $list))) {
      return self::FAILURE;
    }
    $hooks->reset(...$functions);
    $io->success(sprintf('Reset %s, so they run again.', $list));
    return self::SUCCESS;
  }

}
