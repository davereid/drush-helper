<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Tests\Kernel;

use DaveReid\DrushHelper\EventSubscriber\EmptyConfigImportSubscriber;
use Drupal\Core\Config\MemoryStorage;
use Drupal\Core\Config\StorageComparer;
use Drupal\Core\Config\StorageInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\ErrorHandler\BufferingLogger;

/**
 * Tests keeping the active configuration when the import is empty.
 */
#[CoversClass(EmptyConfigImportSubscriber::class)]
#[Group('drush_helper')]
#[RunTestsInSeparateProcesses]
final class EmptyConfigImportSubscriberTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * The logger collecting the logged messages.
   */
  private BufferingLogger $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    // Sort the modules as installed sites do: kernel tests don't, and core's
    // ExcludedModulesEventSubscriber sorts them in the import, which would
    // show up as a change. They all have weight 0, so sorting by name matches
    // module_config_sort(), which Drupal 11.5 deprecates.
    $extension = $this->config('core.extension');
    $modules = $extension->get('module');
    ksort($modules);
    $extension->set('module', $modules)->save();
    $this->logger = new BufferingLogger();
    $this->container->get('logger.factory')->addLogger($this->logger);
  }

  /**
   * Tests that an empty import is replaced with the active configuration.
   */
  public function testImportTransformEmptyKeepsActiveConfig(): void {
    $active = $this->container->get('config.storage');
    $import = $this->transform(new MemoryStorage());

    $this->assertSame(['The configuration to import is empty, so the active configuration was kept. To fail on empty imports instead, set $settings[\'drush_helper_skip_empty_config_import\'] to FALSE.'], $this->getLogs());
    $this->assertNotEmpty($import->listAll());
    $this->assertSame($active->listAll(), $import->listAll());
    $this->assertFalse((new StorageComparer($import, $active))->createChangelist()->hasChanges());
  }

  /**
   * Tests that the setting turns it off.
   */
  public function testImportTransformEmptyWithSettingOff(): void {
    $this->setSetting('drush_helper_skip_empty_config_import', FALSE);

    $this->assertSame([], $this->transform(new MemoryStorage())->listAll());
    $this->assertSame([], $this->getLogs());
  }

  /**
   * Tests that an import with configuration is left alone.
   */
  public function testImportTransformNotEmpty(): void {
    $source = new MemoryStorage();
    $source->write('system.site', $this->config('system.site')->getRawData());

    $this->assertSame(['system.site'], $this->transform($source)->listAll());
    $this->assertSame([], $this->getLogs());
  }

  /**
   * Transforms a storage as config imports do.
   */
  private function transform(StorageInterface $source): StorageInterface {
    return $this->container->get('config.import_transformer')->transform($source);
  }

  /**
   * Gets the messages logged in the drush_helper channel, and clears the logs.
   *
   * @return string[]
   *   The messages.
   */
  private function getLogs(): array {
    $logs = array_filter($this->logger->cleanLogs(), fn (array $log) => ($log[2]['channel'] ?? NULL) === 'drush_helper');
    return array_values(array_map(fn (array $log) => (string) $log[1], $logs));
  }

}
