<?php

declare(strict_types=1);

namespace Drupal\Tests\agenda_commun_core\Kernel;

use Drupal\agenda_commun_core\Plugin\Block\UpcomingEventsBlock;
use Drupal\Core\Cache\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the upcoming events block.
 */
#[CoversClass(UpcomingEventsBlock::class)]
#[Group('agenda_commun')]
#[RunTestsInSeparateProcesses]
final class UpcomingEventsBlockTest extends AgendaCommunKernelTestBase {

  /**
   * Tests the list, its markup and its cache metadata.
   */
  public function testBuild(): void {
    $this->createEvent('Atelier vélo', '+1 day 14:00', '+1 day 17:00');
    $this->createEvent('Concert de la chorale', '+2 days 20:30', '+2 days 22:30');
    $this->createEvent('Bourse aux plantes', '+3 days 10:00', '+3 days 13:00');

    $build = $this->block(2)->build();
    $this->assertSame('item_list', $build['#theme']);
    $this->assertCount(2, $build['#items']);
    $this->assertContains('node_list:evenement', $build['#cache']['tags']);
    $this->assertContains('route', $build['#cache']['contexts']);

    // The block expires when its first event is over, in about one day.
    $max_age = $build['#cache']['max-age'];
    $this->assertGreaterThan(0, $max_age);
    $this->assertLessThanOrEqual(2 * 86400, $max_age);

    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('Atelier vélo', $html);
    $this->assertStringContainsString('Concert de la chorale', $html);
    $this->assertStringNotContainsString('Bourse aux plantes', $html);
    $this->assertMatchesRegularExpression('/<time[^>]+datetime="\d{4}-\d{2}-\d{2}T14:00:00\+00:00"/', $html);
  }

  /**
   * Tests the message displayed when no event is planned.
   */
  public function testEmpty(): void {
    $this->createEvent('Already over', '-2 days', '-2 days +1 hour');

    $build = $this->block(3)->build();
    $this->assertSame(Cache::PERMANENT, $build['#cache']['max-age']);
    $this->assertStringContainsString('No upcoming event for the moment.', (string) $this->container->get('renderer')->renderInIsolation($build));
  }

  /**
   * Instantiates the block plugin.
   */
  private function block(int $items): UpcomingEventsBlock {
    $block = $this->container->get('plugin.manager.block')->createInstance('agenda_commun_upcoming_events', ['items' => $items]);
    $this->assertInstanceOf(UpcomingEventsBlock::class, $block);
    return $block;
  }

}
