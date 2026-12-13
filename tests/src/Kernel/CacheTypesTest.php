<?php

declare(strict_types=1);

namespace DaveReid\DrushHelper\Tests\Kernel;

use DaveReid\DrushHelper\CacheTypes;
use Drupal\Core\Cache\Cache;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the extra cache:clear types.
 */
#[CoversClass(CacheTypes::class)]
#[Group('drush_helper')]
#[RunTestsInSeparateProcesses]
final class CacheTypesTest extends KernelTestBase {

  /**
   * Tests that each type does its work through Drush's own types.
   */
  public function testTypes(): void {
    $calls = [];
    $types = CacheTypes::get([
      'css-js' => function () use (&$calls): void {
        $calls[] = ['css-js'];
      },
      'bin' => function (array $bins) use (&$calls): void {
        $calls[] = ['bin', $bins];
      },
    ]);

    $discovery = $this->container->get('cache.discovery');
    $discovery->set('drush_helper_test', TRUE, Cache::PERMANENT, ['library_info']);
    $types['libraries']();
    $this->assertFalse($discovery->get('drush_helper_test'));
    $this->assertSame([['css-js']], $calls);

    $types['bootstrap']();
    $this->assertSame([['css-js'], ['bin', ['bootstrap']]], $calls);
  }

}
