<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\agenda_commun_core\DuplicateDetector;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\node\NodeInterface;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Drush commands of Agenda Commun.
 */
final class AgendaCommunCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'agenda_commun_core.duplicate_detector')]
    private readonly DuplicateDetector $duplicateDetector,
    #[Autowire(service: 'date.formatter')]
    private readonly DateFormatterInterface $dateFormatter,
  ) {
    parent::__construct();
  }

  /**
   * Lists upcoming events that look like duplicates.
   *
   * @param array<string, mixed> $options
   *   The command options.
   */
  #[CLI\Command(name: 'agenda-commun:duplicates', aliases: ['ac-duplicates'])]
  #[CLI\Help(description: 'Lists upcoming published events that look like duplicates: same day, same venue and a nearly identical title.')]
  #[CLI\FieldLabels(labels: [
    'date' => 'Date',
    'first' => 'Event',
    'second' => 'Probable duplicate',
  ])]
  #[CLI\Usage(name: 'drush agenda-commun:duplicates', description: 'Table of the probable duplicates.')]
  #[CLI\Usage(name: 'drush agenda-commun:duplicates --format=json', description: 'Same list in JSON, for a monitoring script.')]
  public function duplicates(array $options = ['format' => 'table']): RowsOfFields {
    $rows = [];
    foreach ($this->duplicateDetector->findAllPairs() as [$first, $second]) {
      $start = $this->duplicateDetector->startTimestamp($first);
      $rows[] = [
        'date' => $start === NULL ? '' : $this->dateFormatter->format($start, 'custom', 'Y-m-d H:i'),
        'first' => $this->describe($first),
        'second' => $this->describe($second),
      ];
    }
    if ($rows === []) {
      $this->logger()?->success('No probable duplicate among the upcoming events.');
    }
    return new RowsOfFields($rows);
  }

  /**
   * Describes an event: title and node ID.
   */
  private function describe(NodeInterface $event): string {
    return sprintf('%s (nid %s)', $event->label(), $event->id());
  }

}
