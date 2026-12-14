<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper;

use DaveReid\DrushHelper\Command\DrupalInstalledCommand;
use DaveReid\DrushHelper\Command\MaintDisableCommand;
use DaveReid\DrushHelper\Command\MaintEnableCommand;
use DaveReid\DrushHelper\Command\SchemaDeleteCommand;
use DaveReid\DrushHelper\Command\SchemaGetCommand;
use DaveReid\DrushHelper\Command\SchemaListCommand;
use DaveReid\DrushHelper\Command\SchemaSetCommand;
use DaveReid\DrushHelper\Command\SearchIndexCommand;
use DaveReid\DrushHelper\Command\SearchResetCommand;
use DaveReid\DrushHelper\Command\SearchStatusCommand;
use DaveReid\DrushHelper\Command\UpdateHookListCommand;
use DaveReid\DrushHelper\Command\UpdateHookResetCommand;
use DaveReid\DrushHelper\Command\UserLogoutCommand;
use DaveReid\DrushHelper\EventSubscriber\EmptyConfigImportSubscriber;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceModifierInterface;
use Drupal\Core\DependencyInjection\ServiceProviderInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Adds this package's commands to Drupal core's dr command.
 *
 * It also registers EmptyConfigImportSubscriber, so config imports on the
 * command line work on sites that don't export their configuration.
 *
 * Core only discovers dr commands in enabled modules, so src/autoload.php
 * registers this provider instead, as Drush 15 does.
 *
 * @internal
 *   The commands are the API, not this class.
 */
final class DrushHelperServiceProvider implements ServiceProviderInterface, ServiceModifierInterface {

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    $container->register(DrupalInstalledCommand::class, DrupalInstalledCommand::class)
      ->setArguments(['%container.modules%'])
      ->setPublic(TRUE)
      ->addTag('console.command');

    // The same classes serve both kinds of hook.
    $commands = [
      'updatedb:post-update-list' => [UpdateHookListCommand::class, UpdateHooks::POST_UPDATE, []],
      // The aliases are Helper's name for it.
      'updatedb:post-update-reset' => [
        UpdateHookResetCommand::class,
        UpdateHooks::POST_UPDATE,
        ['module:post-update:reset', 'mpur'],
      ],
      'deploy:hook-list' => [UpdateHookListCommand::class, UpdateHooks::DEPLOY, []],
      'deploy:hook-reset' => [UpdateHookResetCommand::class, UpdateHooks::DEPLOY, []],
    ];
    foreach ($commands as $name => [$class, $type, $aliases]) {
      $container->register('drush_helper.command.' . $name, $class)
        ->setArguments([$name, $type, new Reference('service_container')])
        ->addMethodCall('setAliases', [$aliases])
        ->setPublic(TRUE)
        ->addTag('console.command');
    }

    $classes = [
      SchemaListCommand::class,
      SchemaGetCommand::class,
      SchemaSetCommand::class,
      SchemaDeleteCommand::class,
      SearchStatusCommand::class,
      SearchIndexCommand::class,
      SearchResetCommand::class,
      UserLogoutCommand::class,
    ];
    foreach ($classes as $class) {
      $container->register($class, $class)
        ->setArguments([new Reference('service_container')])
        ->setPublic(TRUE)
        ->addTag('console.command');
    }

    $container->register(EmptyConfigImportSubscriber::class, EmptyConfigImportSubscriber::class)
      ->setArguments([new Reference('config.storage'), new Reference('logger.factory')])
      ->addTag('event_subscriber');
  }

  /**
   * {@inheritdoc}
   *
   * Runs after every provider's register(), so maint:enable can take the place
   * of Drush 15's, or core's once it has one, and add --no-logout, and
   * maint:disable is only added when neither of them has one.
   */
  public function alter(ContainerBuilder $container): void {
    if (!$container->hasDefinition('Drupal\system\Command\MaintDisableCommand') && !$container->hasDefinition('Drush\Doctor\Commands\maint\MaintDisableCommand')) {
      $container->register(MaintDisableCommand::class, MaintDisableCommand::class)
        ->setArguments([new Reference('service_container')])
        ->setPublic(TRUE)
        ->addTag('console.command');
    }

    $definition = (new Definition(MaintEnableCommand::class, [new Reference('service_container')]))
      ->setPublic(TRUE)
      ->addTag('console.command');
    foreach (['Drupal\system\Command\MaintEnableCommand', 'Drush\Doctor\Commands\maint\MaintEnableCommand'] as $id) {
      if ($container->hasDefinition($id)) {
        $container->setDefinition($id, $definition);
        return;
      }
    }
    $container->setDefinition(MaintEnableCommand::class, $definition);
  }

}
