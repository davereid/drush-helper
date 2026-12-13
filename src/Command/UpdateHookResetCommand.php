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
 */
final class UpdateHookResetCommand extends Command {

  /**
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
  protected function interact(InputInterface $input, OutputInterface $output): void {
    if ($input->getArgument('name') !== NULL) {
      return;
    }
    $hooks = UpdateHooks::create($this->container, $this->type);
    $function = $hooks->askDone(new SymfonyStyle($input, $output), $input->getArgument('extension'));
    foreach ($hooks->split($function) as $argument => $value) {
      $input->setArgument($argument, $value);
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $extension = $input->getArgument('extension');
    $name = $input->getArgument('name');
    if ($extension === NULL || $name === NULL) {
      $io->error('Give the extension and the hook name.');
      return self::INVALID;
    }
    $hooks = UpdateHooks::create($this->container, $this->type);
    $function = $hooks->getFunctionName($extension, $name);
    $hooks->assertDone($function);
    if (!$io->confirm(sprintf('Run %s() again?', $function))) {
      return self::FAILURE;
    }
    $hooks->reset($function);
    $io->success(sprintf('Reset %s(), so it runs again.', $function));
    return self::SUCCESS;
  }

}
