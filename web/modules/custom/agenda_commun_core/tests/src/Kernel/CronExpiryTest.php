<?php

declare(strict_types=1);

namespace Drupal\Tests\agenda_commun_core\Kernel;

use Drupal\agenda_commun_core\Hook\AgendaCommunCoreHooks;
use Drupal\Core\Cache\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that cron refreshes the listings once an event is over.
 */
#[CoversClass(AgendaCommunCoreHooks::class)]
#[Group('agenda_commun')]
#[RunTestsInSeparateProcesses]
final class CronExpiryTest extends AgendaCommunKernelTestBase {

  /**
   * Tests the invalidation of the cached listings.
   */
  public function testCron(): void {
    $now = $this->container->get('datetime.time')->getCurrentTime();
    $state = $this->container->get('state');
    $cache = $this->container->get('cache.default');

    // Nothing ended since the last check: cached listings are kept.
    $this->createEvent('Still to come', '+1 day', '+1 day +2 hours');
    $cache->set('listing', 'cached', Cache::PERMANENT, ['node_list:evenement']);
    $state->set(AgendaCommunCoreHooks::LAST_EXPIRY_CHECK, $now - 600);
    $this->container->get('module_handler')->invoke('agenda_commun_core', 'cron');
    $this->assertNotFalse($cache->get('listing'), 'No event ended: the cache is kept.');
    $this->assertGreaterThanOrEqual($now, $state->get(AgendaCommunCoreHooks::LAST_EXPIRY_CHECK));

    // An event ended ten minutes ago, after the previous check.
    $this->createEvent('Just over', '-2 hours', '-10 minutes');
    $cache->set('listing', 'cached', Cache::PERMANENT, ['node_list:evenement']);
    $state->set(AgendaCommunCoreHooks::LAST_EXPIRY_CHECK, $now - 3600);
    $this->container->get('module_handler')->invoke('agenda_commun_core', 'cron');
    $this->assertFalse($cache->get('listing'), 'An event ended: the listings are invalidated.');
  }

}
