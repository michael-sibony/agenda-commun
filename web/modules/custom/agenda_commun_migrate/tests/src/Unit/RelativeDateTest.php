<?php

declare(strict_types=1);

namespace Drupal\Tests\agenda_commun_migrate\Unit;

use Drupal\agenda_commun_migrate\Plugin\migrate\process\RelativeDate;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\migrate\MigrateException;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\Row;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the relative date process plugin.
 */
#[CoversClass(RelativeDate::class)]
#[Group('agenda_commun')]
final class RelativeDateTest extends UnitTestCase {

  /**
   * Saturday 28 March 2026, 10:00 UTC: the eve of the switch to summer time.
   */
  private const NOW = 1774692000;

  /**
   * Tests the computed dates, across a daylight saving time change.
   */
  #[DataProvider('providerTransform')]
  public function testTransform(int|string $days, string $time, string $expected): void {
    $this->assertSame($expected, $this->plugin()->transform([$days, $time], $this->createMock(MigrateExecutableInterface::class), new Row(), 'field_date/value'));
  }

  /**
   * Data provider for testTransform().
   *
   * @return array<string, array{0: int|string, 1: string, 2: string}>
   *   Days, local time in Paris and expected UTC value.
   */
  public static function providerTransform(): array {
    return [
      'today, winter time (UTC+1)' => [0, '14:00', '2026-03-28T13:00:00'],
      'tomorrow, summer time (UTC+2)' => ['1', '14:00', '2026-03-29T12:00:00'],
      'in the past' => [-3, '09:30', '2026-03-25T08:30:00'],
      'midnight' => [2, '00:00', '2026-03-29T22:00:00'],
    ];
  }

  /**
   * Tests the rejection of malformed values.
   *
   * @param mixed $value
   *   The source value.
   */
  #[DataProvider('providerInvalid')]
  public function testInvalid(mixed $value): void {
    $this->expectException(MigrateException::class);
    $this->plugin()->transform($value, $this->createMock(MigrateExecutableInterface::class), new Row(), 'field_date/value');
  }

  /**
   * Data provider for testInvalid().
   *
   * @return array<string, array{0: mixed}>
   *   Malformed source values.
   */
  public static function providerInvalid(): array {
    return [
      'not a list' => ['14:00'],
      'missing time' => [[3]],
      'invalid time' => [[3, '25:00']],
      'invalid day' => [['soon', '14:00']],
    ];
  }

  /**
   * Instantiates the plugin with a fixed clock, in Paris.
   */
  private function plugin(): RelativeDate {
    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(self::NOW);
    return new RelativeDate([], 'agenda_commun_relative_date', [], $time, 'Europe/Paris');
  }

}
