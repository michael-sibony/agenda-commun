<?php

declare(strict_types=1);

namespace Drupal\Tests\agenda_commun_core\Kernel;

use Drupal\agenda_commun_core\AgendaCommun;
use Drupal\agenda_commun_core\Plugin\Field\FieldFormatter\ReadableDateRangeFormatter;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the readable date range formatter.
 */
#[CoversClass(ReadableDateRangeFormatter::class)]
#[Group('agenda_commun')]
#[RunTestsInSeparateProcesses]
final class ReadableDateRangeFormatterTest extends AgendaCommunKernelTestBase {

  /**
   * Tests the sentences produced for the different kinds of ranges.
   */
  #[DataProvider('providerRanges')]
  public function testRanges(string $start, string $end, string $expected): void {
    $event = Node::create([
      'type' => AgendaCommun::EVENT_BUNDLE,
      'title' => 'Event',
      AgendaCommun::FIELD_DATE => ['value' => $start, 'end_value' => $end],
    ]);
    $build = $event->get(AgendaCommun::FIELD_DATE)->view([
      'type' => 'agenda_commun_date_range',
      'label' => 'hidden',
      'settings' => ['day_format' => 'l j F Y', 'time_format' => 'H:i'],
    ]);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertSame($expected, preg_replace('/\s+/', ' ', trim(strip_tags($html))));
    $this->assertStringContainsString('<time datetime="2030-03-14T14:00:00+00:00">', $html);
  }

  /**
   * Data provider for testRanges().
   *
   * @return array<string, array{0: string, 1: string, 2: string}>
   *   Stored start and end values (UTC) and the expected text.
   */
  public static function providerRanges(): array {
    return [
      'one day' => [
        '2030-03-14T14:00:00',
        '2030-03-14T18:00:00',
        'Thursday 14 March 2030, from 14:00 to 18:00',
      ],
      'several days' => [
        '2030-03-14T14:00:00',
        '2030-03-15T17:30:00',
        'From Thursday 14 March 2030 at 14:00 to Friday 15 March 2030 at 17:30',
      ],
      'no duration' => [
        '2030-03-14T14:00:00',
        '2030-03-14T14:00:00',
        'Thursday 14 March 2030 at 14:00',
      ],
    ];
  }

}
