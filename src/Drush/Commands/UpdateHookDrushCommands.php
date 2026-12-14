<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use DaveReid\DrushHelper\Drush\DrushOutputTrait;
use DaveReid\DrushHelper\UpdateHooks;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\DrushCommands;
use Drush\Exceptions\UserAbortException;

/**
 * Lists and resets post-update and deploy hooks, for Drush 12 to 14.
 *
 * Drush 15 runs the same commands on core's dr: see src/Command.
 *
 * @internal
 *   The commands are the API, not this class.
 */
class UpdateHookDrushCommands extends DrushCommands {

  use DrushOutputTrait;

  /**
   * Lists post-update hooks: the ones that have run, then pending ones.
   *
   * @param array<string, mixed> $options
   *   The command's options.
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
   *
   * @param array<string, mixed> $options
   *   The command's options.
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
   * Resets the named hook, or the ones chosen, after confirming.
   *
   * @throws \Drush\Exceptions\UserAbortException
   */
  protected function resetHook(string $type, ?string $extension, ?string $name): void {
    $hooks = $this->hooks($type);
    $functions = $hooks->getFunctionsToReset($this->io(), $this->input()->isInteractive(), $extension, $name);
    $list = implode(', ', array_map(fn (string $function): string => $function . '()', $functions));
    if (!$this->io()->confirm(sprintf('Run %s again?', $list))) {
      throw new UserAbortException();
    }
    if (!$this->getConfig()->simulate()) {
      $hooks->reset(...$functions);
    }
    $this->success(sprintf('Reset %s, so they run again.', $list));
  }

  /**
   * Gets the helper for one kind of hook.
   */
  protected function hooks(string $type): UpdateHooks {
    return UpdateHooks::create(\Drupal::getContainer(), $type);
  }

}
