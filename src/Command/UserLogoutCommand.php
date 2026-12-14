<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Command;

use DaveReid\DrushHelper\Sessions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Logs users out, for Drupal core's dr command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
#[AsCommand(name: 'user:logout', description: 'Logs users out, by deleting their sessions.')]
final class UserLogoutCommand extends Command {

  /**
   * Help shared with the Drush command.
   */
  public const NAMES_HELP = 'A comma-separated list of user names.';
  public const UID_HELP = 'A comma-separated list of user IDs (an alternative to names).';
  public const MAIL_HELP = 'A comma-separated list of email addresses (an alternative to names).';
  public const ALL_HELP = 'Log every user out, after asking.';
  public const TABLE_HELP = 'Delete rows of the sessions table in one query, instead of logging out each user through core\'s session repository. Faster, but fails when a module has replaced core\'s session repository.';

  /**
   * Constructs the command.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container, to build Sessions only when the command runs.
   */
  public function __construct(
    private readonly ContainerInterface $container,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addArgument('names', InputArgument::OPTIONAL, self::NAMES_HELP, '')
      ->addOption('uid', NULL, InputOption::VALUE_REQUIRED, self::UID_HELP, '')
      ->addOption('mail', NULL, InputOption::VALUE_REQUIRED, self::MAIL_HELP, '')
      ->addOption('all', NULL, InputOption::VALUE_NONE, self::ALL_HELP)
      ->addOption('table', NULL, InputOption::VALUE_NONE, self::TABLE_HELP)
      ->addUsage('editor,admin')
      ->addUsage('--all');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $sessions = Sessions::create($this->container);
    [$names, $uids, $mails, $all, $table] = [
      $input->getArgument('names'),
      $input->getOption('uid'),
      $input->getOption('mail'),
      $input->getOption('all'),
      $input->getOption('table'),
    ];
    try {
      $sessions->checkOptions($all, $table, $names, $uids, $mails);
      if (!$all) {
        foreach ($sessions->logout($names, $uids, $mails, $table) as $name => $hadSession) {
          if ($hadSession) {
            $io->success(sprintf('Logged out user: %s', $name));
          }
          else {
            $io->note(sprintf('%s had no session.', $name));
          }
        }
        return self::SUCCESS;
      }
    }
    catch (\InvalidArgumentException $e) {
      $io->error($e->getMessage());
      return self::FAILURE;
    }
    if (!$io->confirm('Log every user out?')) {
      return self::FAILURE;
    }
    $io->success(sprintf('Logged out all users: %s.', $sessions->logoutAll($table, $io)));
    return self::SUCCESS;
  }

}
