<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\node\NodeInterface;

/**
 * Finds published events in the agenda.
 *
 * Dates are stored in UTC with the "Y-m-d\TH:i:s" format, so they can be
 * compared as strings directly in the database.
 */
class EventRepository {

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * Loads the next published events, soonest first.
   *
   * An event stays upcoming until it ends: an event taking place right now is
   * still listed.
   *
   * @param int $limit
   *   Maximum number of events.
   * @param array<string, int|string> $references
   *   Entity reference conditions keyed by field name, for example
   *   ['field_association' => 12].
   * @param int|null $exclude
   *   ID of an event to leave out, typically the event being viewed.
   *
   * @return array<int|string, \Drupal\node\NodeInterface>
   *   The events keyed by node ID, in chronological order.
   */
  public function upcoming(int $limit, array $references = [], ?int $exclude = NULL): array {
    $query = $this->publishedEvents(TRUE)
      ->condition(AgendaCommun::FIELD_DATE . '.end_value', $this->format($this->time->getCurrentTime()), '>=')
      ->sort(AgendaCommun::FIELD_DATE . '.value')
      ->sort('nid')
      ->range(0, max(1, $limit));
    foreach ($references as $field_name => $target_id) {
      $query->condition($field_name . '.target_id', $target_id);
    }
    if ($exclude !== NULL) {
      $query->condition('nid', $exclude, '<>');
    }
    return $this->load($query->execute());
  }

  /**
   * Loads the published events starting within a period.
   *
   * @param int $from
   *   Start of the period (timestamp, included).
   * @param int $to
   *   End of the period (timestamp, excluded).
   * @param int|null $exclude
   *   ID of an event to leave out.
   *
   * @return array<int|string, \Drupal\node\NodeInterface>
   *   The events keyed by node ID, in chronological order.
   */
  public function startingBetween(int $from, int $to, ?int $exclude = NULL): array {
    $query = $this->publishedEvents(TRUE)
      ->condition(AgendaCommun::FIELD_DATE . '.value', $this->format($from), '>=')
      ->condition(AgendaCommun::FIELD_DATE . '.value', $this->format($to), '<')
      ->sort(AgendaCommun::FIELD_DATE . '.value')
      ->sort('nid');
    if ($exclude !== NULL) {
      $query->condition('nid', $exclude, '<>');
    }
    return $this->load($query->execute());
  }

  /**
   * Counts the published events that ended within a period.
   *
   * Used by cron to know whether cached listings still show past events.
   *
   * @param int $from
   *   Start of the period (timestamp, excluded).
   * @param int $to
   *   End of the period (timestamp, included).
   */
  public function countEndedBetween(int $from, int $to): int {
    return (int) $this->publishedEvents(FALSE)
      ->condition(AgendaCommun::FIELD_DATE . '.end_value', $this->format($from), '>')
      ->condition(AgendaCommun::FIELD_DATE . '.end_value', $this->format($to), '<=')
      ->count()
      ->execute();
  }

  /**
   * Converts a timestamp to the storage format of datetime fields.
   */
  public function format(int $timestamp): string {
    return gmdate(DateTimeItemInterface::DATETIME_STORAGE_FORMAT, $timestamp);
  }

  /**
   * Builds a query on published events.
   *
   * @param bool $access_check
   *   Whether node access applies. Disabled only to count events in cron.
   */
  protected function publishedEvents(bool $access_check): QueryInterface {
    return $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck($access_check)
      ->condition('type', AgendaCommun::EVENT_BUNDLE)
      ->condition('status', NodeInterface::PUBLISHED);
  }

  /**
   * Loads nodes in the order of the given IDs.
   *
   * @param array<int|string, int|string>|int $ids
   *   Result of an entity query.
   *
   * @return array<int|string, \Drupal\node\NodeInterface>
   *   The loaded nodes.
   */
  protected function load(array|int $ids): array {
    if (!is_array($ids) || $ids === []) {
      return [];
    }
    $nodes = [];
    foreach ($this->entityTypeManager->getStorage('node')->loadMultiple($ids) as $id => $node) {
      if ($node instanceof NodeInterface) {
        $nodes[$id] = $node;
      }
    }
    return $nodes;
  }

}
