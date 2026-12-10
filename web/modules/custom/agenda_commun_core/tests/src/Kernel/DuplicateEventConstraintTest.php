<?php

declare(strict_types=1);

namespace Drupal\Tests\agenda_commun_core\Kernel;

use Drupal\agenda_commun_core\AgendaCommun;
use Drupal\agenda_commun_core\Plugin\Validation\Constraint\DuplicateEventConstraintValidator;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that an event already published cannot be entered a second time.
 */
#[CoversClass(DuplicateEventConstraintValidator::class)]
#[Group('agenda_commun')]
#[RunTestsInSeparateProcesses]
final class DuplicateEventConstraintTest extends AgendaCommunKernelTestBase {

  /**
   * Tests the validation of new and existing events.
   */
  public function testDuplicateEvents(): void {
    $house = $this->createContent(AgendaCommun::VENUE_BUNDLE, 'Maison des associations');
    $park = $this->createContent(AgendaCommun::VENUE_BUNDLE, 'Parc');
    $existing = $this->createEvent('Repair Café : réparons ensemble', '+10 days 14:00', '+10 days 18:00', NULL, $house);

    $violations = $this->newEvent('Repair café - réparons ensemble !', '+10 days 15:00', $house)->validate();
    $this->assertCount(1, $violations->getByField('title'), 'Same day, same venue, same title: refused.');
    $this->assertStringContainsString('Repair Café : réparons ensemble', (string) $violations->getByField('title')->get(0)->getMessage());

    $this->assertCount(1, $this->newEvent('Repair café, réparons ensemble', '+10 days 09:00', NULL)->validate()->getByField('title'), 'An event without venue matches any venue.');
    $this->assertCount(0, $this->newEvent('Repair café - réparons ensemble !', '+10 days 15:00', $park)->validate()->getByField('title'), 'Another venue: accepted.');
    $this->assertCount(0, $this->newEvent('Repair café - réparons ensemble !', '+11 days 15:00', $house)->validate()->getByField('title'), 'Another day: accepted.');
    $this->assertCount(0, $this->newEvent('Initiation aux échecs', '+10 days 15:00', $house)->validate()->getByField('title'), 'Another title: accepted.');
    $this->assertCount(0, $existing->validate()->getByField('title'), 'An event is not a duplicate of itself.');

    $existing->setUnpublished()->save();
    $this->assertCount(0, $this->newEvent('Repair café - réparons ensemble !', '+10 days 15:00', $house)->validate()->getByField('title'), 'Unpublished events are not disclosed.');
  }

  /**
   * Builds an unsaved event.
   */
  private function newEvent(string $title, string $start, ?NodeInterface $venue): NodeInterface {
    return Node::create([
      'type' => AgendaCommun::EVENT_BUNDLE,
      'title' => $title,
      AgendaCommun::FIELD_DATE => [
        'value' => $this->storageDate($start),
        'end_value' => $this->storageDate($start . ' +2 hours'),
      ],
      AgendaCommun::FIELD_VENUE => $venue?->id(),
    ]);
  }

}
