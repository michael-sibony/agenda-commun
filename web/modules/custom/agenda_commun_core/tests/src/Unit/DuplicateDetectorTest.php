<?php

declare(strict_types=1);

namespace Drupal\Tests\agenda_commun_core\Unit;

use Drupal\agenda_commun_core\DuplicateDetector;
use Drupal\agenda_commun_core\EventRepository;
use Drupal\Component\Transliteration\PhpTransliteration;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the title comparison of the duplicate detector.
 */
#[CoversClass(DuplicateDetector::class)]
#[Group('agenda_commun')]
final class DuplicateDetectorTest extends UnitTestCase {

  /**
   * The detector under test.
   */
  private DuplicateDetector $detector;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->detector = new DuplicateDetector(
      $this->createMock(EventRepository::class),
      new PhpTransliteration(),
    );
  }

  /**
   * Tests the normalization of titles.
   */
  #[DataProvider('providerNormalize')]
  public function testNormalize(string $title, string $expected): void {
    $this->assertSame($expected, $this->detector->normalize($title));
  }

  /**
   * Data provider for testNormalize().
   *
   * @return array<string, array{0: string, 1: string}>
   *   Titles and their expected normalized form.
   */
  public static function providerNormalize(): array {
    return [
      'accents, case and punctuation' => ['Repair Café : réparons ensemble !', 'repair cafe reparons ensemble'],
      'small words are ignored' => ['La fête de la musique et des associations', 'fete musique associations'],
      'apostrophes' => ["Sortie à l'étang d'Orme", 'sortie etang orme'],
      'ligatures and numbers' => ['Œuvres de 1900 à 1950', 'oeuvres 1900 1950'],
      'only small words' => ['Le, la, les', ''],
      'empty' => ['', ''],
    ];
  }

  /**
   * Tests the similarity of titles.
   */
  #[DataProvider('providerIsSimilar')]
  public function testIsSimilar(string $first, string $second, bool $expected): void {
    $this->assertSame($expected, $this->detector->isSimilar($first, $second));
    $this->assertSame($expected, $this->detector->isSimilar($second, $first), 'The comparison is symmetric.');
  }

  /**
   * Data provider for testIsSimilar().
   *
   * @return array<string, array{0: string, 1: string, 2: bool}>
   *   Two titles and whether they are similar.
   */
  public static function providerIsSimilar(): array {
    return [
      'same title, different punctuation' => [
        'Repair Café : réparons ensemble',
        'Repair café - réparons ensemble !',
        TRUE,
      ],
      'typo' => ['Bourse aux plantes et aux graines', 'Bourse aux plantes et graine', TRUE],
      'different events' => ['Concert de la chorale', 'Initiation aux échecs', FALSE],
      'same theme, different event' => ['Randonnée découverte des étangs', 'Randonnée au clair de lune', FALSE],
      'empty title' => ['', 'Concert', FALSE],
    ];
  }

}
