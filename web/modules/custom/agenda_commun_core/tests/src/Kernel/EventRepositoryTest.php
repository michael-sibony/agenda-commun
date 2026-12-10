<?php

declare(strict_types=1);

namespace Drupal\Tests\agenda_commun_core\Kernel;

use Drupal\agenda_commun_core\AgendaCommun;
use Drupal\agenda_commun_core\EventRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the queries of the event repository.
 */
#[CoversClass(EventRepository::class)]
#[Group('agenda_commun')]
#[RunTestsInSeparateProcesses]
final class EventRepositoryTest extends AgendaCommunKernelTestBase {

  /**
   * Tests the upcoming events: order, filters, exclusion and limit.
   */
  public function testUpcoming(): void {
    $choir = $this->createContent(AgendaCommun::ASSOCIATION_BUNDLE, 'Chorale');
    $hall = $this->createContent(AgendaCommun::VENUE_BUNDLE, 'Salle des fêtes');

    $this->createEvent('Past event', '-2 days', '-2 days +2 hours');
    $ongoing = $this->createEvent('Ongoing event', '-1 hour', '+1 hour');
    $later = $this->createEvent('Later event', '+5 days', '+5 days +2 hours', $choir, $hall);
    $sooner = $this->createEvent('Sooner event', '+1 day', '+1 day +2 hours', $choir);
    $this->createEvent('Draft event', '+2 days', '+2 days +1 hour', $choir, NULL, FALSE);

    $repository = $this->container->get('agenda_commun_core.event_repository');

    $this->assertSame(
      [(int) $ongoing->id(), (int) $sooner->id(), (int) $later->id()],
      array_map('intval', array_keys($repository->upcoming(10))),
      'Past and unpublished events are left out; an ongoing event is still listed.',
    );
    $this->assertSame(
      [(int) $ongoing->id(), (int) $sooner->id()],
      array_map('intval', array_keys($repository->upcoming(2))),
    );
    $this->assertSame(
      [(int) $sooner->id(), (int) $later->id()],
      array_map('intval', array_keys($repository->upcoming(10, [AgendaCommun::FIELD_ASSOCIATION => (int) $choir->id()]))),
    );
    $this->assertSame(
      [(int) $later->id()],
      array_map('intval', array_keys($repository->upcoming(10, [AgendaCommun::FIELD_ASSOCIATION => (int) $choir->id()], (int) $sooner->id()))),
    );
    $this->assertSame(
      [(int) $later->id()],
      array_map('intval', array_keys($repository->upcoming(10, [AgendaCommun::FIELD_VENUE => (int) $hall->id()]))),
    );
  }

  /**
   * Tests the count of events ended within a period.
   */
  public function testCountEndedBetween(): void {
    $this->createEvent('Ended an hour ago', '-3 hours', '-1 hour');
    $this->createEvent('Ended yesterday', '-1 day -2 hours', '-1 day');
    $this->createEvent('Unpublished, ended an hour ago', '-2 hours', '-1 hour', NULL, NULL, FALSE);
    $this->createEvent('Not over yet', '-1 hour', '+1 hour');

    $repository = $this->container->get('agenda_commun_core.event_repository');
    $now = $this->container->get('datetime.time')->getCurrentTime();

    $this->assertSame(1, $repository->countEndedBetween($now - 2 * 3600, $now));
    $this->assertSame(2, $repository->countEndedBetween($now - 2 * 86400, $now));
    $this->assertSame(0, $repository->countEndedBetween($now - 600, $now));
  }

}
