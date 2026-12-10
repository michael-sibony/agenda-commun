<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core;

use Drupal\Component\Transliteration\TransliterationInterface;
use Drupal\node\NodeInterface;

/**
 * Detects events entered twice in the agenda.
 *
 * Several associations often announce the same event (a fair, a festival) or
 * a contributor submits an event already published by someone else. Two
 * events are considered duplicates when they start on the same day, take
 * place at the same venue (or one of them has no venue) and have nearly the
 * same title once accents, punctuation, case and small words are ignored.
 */
class DuplicateDetector {

  /**
   * Minimum similarity, in percent, between two normalized titles.
   */
  public const SIMILARITY_THRESHOLD = 85.0;

  /**
   * Words ignored when titles are compared (French articles, prepositions).
   */
  protected const STOP_WORDS = [
    'a', 'au', 'aux', 'avec', 'd', 'de', 'des', 'du', 'en', 'et', 'l', 'la',
    'le', 'les', 'pour', 'sur', 'un', 'une',
  ];

  public function __construct(
    protected readonly EventRepository $eventRepository,
    protected readonly TransliterationInterface $transliteration,
  ) {}

  /**
   * Reduces a title to its significant words.
   *
   * "Repair Café : réparons ensemble !" becomes "repair cafe reparons
   * ensemble".
   */
  public function normalize(string $title): string {
    $text = mb_strtolower($this->transliteration->transliterate($title, 'fr'));
    $text = (string) preg_replace('/[^a-z0-9]+/', ' ', $text);
    $words = array_filter(
      explode(' ', $text),
      static fn (string $word): bool => $word !== '' && !in_array($word, self::STOP_WORDS, TRUE),
    );
    return implode(' ', $words);
  }

  /**
   * Tells whether two titles designate the same event.
   */
  public function isSimilar(string $first, string $second): bool {
    $first = $this->normalize($first);
    $second = $this->normalize($second);
    if ($first === '' || $second === '') {
      return FALSE;
    }
    if ($first === $second) {
      return TRUE;
    }
    similar_text($first, $second, $percent);
    return $percent >= self::SIMILARITY_THRESHOLD;
  }

  /**
   * Finds the published events that look like duplicates of an event.
   *
   * @return array<int|string, \Drupal\node\NodeInterface>
   *   The probable duplicates keyed by node ID.
   */
  public function findDuplicates(NodeInterface $event): array {
    $start = $this->startTimestamp($event);
    if ($start === NULL) {
      return [];
    }
    [$from, $to] = $this->dayBoundaries($start);
    $exclude = $event->isNew() ? NULL : (int) $event->id();
    $duplicates = [];
    foreach ($this->eventRepository->startingBetween($from, $to, $exclude) as $id => $candidate) {
      if ($this->sameVenue($event, $candidate) && $this->isSimilar((string) $event->label(), (string) $candidate->label())) {
        $duplicates[$id] = $candidate;
      }
    }
    return $duplicates;
  }

  /**
   * Lists the pairs of upcoming published events that look like duplicates.
   *
   * @param int $limit
   *   Maximum number of upcoming events to compare.
   *
   * @return list<array{0: \Drupal\node\NodeInterface, 1: \Drupal\node\NodeInterface}>
   *   Pairs of events, the earliest created first.
   */
  public function findAllPairs(int $limit = 1000): array {
    $events = array_values($this->eventRepository->upcoming($limit));
    $pairs = [];
    foreach ($events as $index => $event) {
      $start = $this->startTimestamp($event);
      if ($start === NULL) {
        continue;
      }
      $day = $this->dayBoundaries($start);
      foreach (array_slice($events, $index + 1) as $other) {
        $other_start = $this->startTimestamp($other);
        if ($other_start === NULL || $other_start < $day[0] || $other_start >= $day[1]) {
          continue;
        }
        if ($this->sameVenue($event, $other) && $this->isSimilar((string) $event->label(), (string) $other->label())) {
          $pairs[] = [$event, $other];
        }
      }
    }
    return $pairs;
  }

  /**
   * Returns the start of an event as a timestamp.
   */
  public function startTimestamp(NodeInterface $event): ?int {
    if ($event->bundle() !== AgendaCommun::EVENT_BUNDLE || !$event->hasField(AgendaCommun::FIELD_DATE)) {
      return NULL;
    }
    $value = $event->get(AgendaCommun::FIELD_DATE)->getValue()[0]['value'] ?? NULL;
    if (!is_string($value) || $value === '') {
      return NULL;
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $value, new \DateTimeZone('UTC'));
    return $date === FALSE ? NULL : $date->getTimestamp();
  }

  /**
   * Computes the local calendar day containing a timestamp.
   *
   * @return array{0: int, 1: int}
   *   Start (included) and end (excluded) of the day, as timestamps.
   */
  protected function dayBoundaries(int $timestamp): array {
    $timezone = new \DateTimeZone(date_default_timezone_get());
    $day = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($timezone)->setTime(0, 0);
    return [$day->getTimestamp(), $day->modify('+1 day')->getTimestamp()];
  }

  /**
   * Compares the venues of two events. A missing venue matches any venue.
   */
  protected function sameVenue(NodeInterface $first, NodeInterface $second): bool {
    $first_venue = $this->venueId($first);
    $second_venue = $this->venueId($second);
    return $first_venue === NULL || $second_venue === NULL || $first_venue === $second_venue;
  }

  /**
   * Returns the venue ID of an event, if any.
   */
  protected function venueId(NodeInterface $event): ?string {
    if (!$event->hasField(AgendaCommun::FIELD_VENUE)) {
      return NULL;
    }
    $target_id = $event->get(AgendaCommun::FIELD_VENUE)->getValue()[0]['target_id'] ?? NULL;
    return is_scalar($target_id) && $target_id !== '' ? (string) $target_id : NULL;
  }

}
