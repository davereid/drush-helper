<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use Consolidation\AnnotatedCommand\Hooks\HookManager;
use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use DaveReid\DrushHelper\UpdateHooks;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;
use Drush\Exceptions\UserAbortException;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Lists and resets post-update and deploy hooks, for Drush 12 to 14.
 *
 * Drush 15 runs the same commands on core's dr: see src/Command.
 */
class UpdateHookDrushCommands extends DrushCommands {

  /**
   * Lists post-update hooks: the ones that have run, then pending ones.
   */
  #[CLI\Command(name: 'updatedb:post-update-list')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\FieldLabels(labels: ['extension' => 'Extension', 'name' => 'Hook', 'status' => 'Status'])]
  #[CLI\FilterDefaultField(field: 'status')]
  #[CLI\Usage(name: 'drush updatedb:post-update-list --filter=status=pending', description: 'Lists the post-update hooks that updatedb would run, in order.')]
  public function listPostUpdates(array $options = ['format' => 'table']): RowsOfFields {
    return new RowsOfFields($this->hooks(UpdateHooks::POST_UPDATE)->getList());
  }

  /**
   * Resets a post-update hook, so updatedb runs it again.
   */
  #[CLI\Command(name: 'updatedb:post-update-reset', aliases: ['module:post-update:reset', 'mpur'])]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'extension', description: 'The module or theme, for example "system".')]
  #[CLI\Argument(name: 'name', description: 'The hook name, without the extension and "_post_update_".')]
  #[CLI\Usage(name: 'drush updatedb:post-update-reset system add_description_to_mail_settings', description: 'Runs system_post_update_add_description_to_mail_settings() again on the next updatedb.')]
  public function resetPostUpdate(?string $extension = NULL, ?string $name = NULL): void {
    $this->resetHook(UpdateHooks::POST_UPDATE, $extension, $name);
  }

  /**
   * Lists deploy hooks: the ones that have run, then pending ones.
   */
  #[CLI\Command(name: 'deploy:hook-list')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\FieldLabels(labels: ['extension' => 'Extension', 'name' => 'Hook', 'status' => 'Status'])]
  #[CLI\FilterDefaultField(field: 'status')]
  #[CLI\Usage(name: 'drush deploy:hook-list --filter=status=pending', description: 'Lists the deploy hooks that deploy:hook would run, in order.')]
  public function listDeploy(array $options = ['format' => 'table']): RowsOfFields {
    return new RowsOfFields($this->hooks(UpdateHooks::DEPLOY)->getList());
  }

  /**
   * Resets a deploy hook, so deploy:hook runs it again.
   */
  #[CLI\Command(name: 'deploy:hook-reset')]
  #[CLI\Bootstrap(DrupalBootLevels::FULL)]
  #[CLI\Argument(name: 'extension', description: 'The module or theme, for example "my_module".')]
  #[CLI\Argument(name: 'name', description: 'The hook name, without the extension and "_deploy_".')]
  #[CLI\Usage(name: 'drush deploy:hook-reset my_module set_front_page', description: 'Runs my_module_deploy_set_front_page() again on the next deploy:hook.')]
  public function resetDeploy(?string $extension = NULL, ?string $name = NULL): void {
    $this->resetHook(UpdateHooks::DEPLOY, $extension, $name);
  }

  /**
   * Asks which hook to reset when no name is given.
   */
  #[CLI\Hook(type: HookManager::INTERACT, target: 'updatedb:post-update-reset')]
  public function interactPostUpdate(InputInterface $input): void {
    $this->askHook(UpdateHooks::POST_UPDATE, $input);
  }

  /**
   * Asks which hook to reset when no name is given.
   */
  #[CLI\Hook(type: HookManager::INTERACT, target: 'deploy:hook-reset')]
  public function interactDeploy(InputInterface $input): void {
    $this->askHook(UpdateHooks::DEPLOY, $input);
  }

  /**
   * Fills in the extension and name arguments from the user's choice.
   */
  protected function askHook(string $type, InputInterface $input): void {
    if ($input->getArgument('name') !== NULL) {
      return;
    }
    $hooks = $this->hooks($type);
    $function = $hooks->askDone($this->io(), $input->getArgument('extension'));
    foreach ($hooks->split($function) as $argument => $value) {
      $input->setArgument($argument, $value);
    }
  }

  /**
   * Resets a hook after confirming.
   *
   * @throws \Drush\Exceptions\UserAbortException
   */
  protected function resetHook(string $type, ?string $extension, ?string $name): void {
    if ($extension === NULL || $name === NULL) {
      throw new \InvalidArgumentException('Give the extension and the hook name.');
    }
    $hooks = $this->hooks($type);
    $function = $hooks->getFunctionName($extension, $name);
    $hooks->assertDone($function);
    if (!$this->io()->confirm(sprintf('Run %s() again?', $function))) {
      throw new UserAbortException();
    }
    if (!$this->getConfig()->simulate()) {
      $hooks->reset($function);
    }
    $this->io()->success(sprintf('Reset %s(), so it runs again.', $function));
  }

  /**
   * Gets the helper for one kind of hook.
   */
  protected function hooks(string $type): UpdateHooks {
    return UpdateHooks::create(\Drupal::getContainer(), $type);
  }

}
