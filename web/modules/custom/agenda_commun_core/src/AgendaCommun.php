<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core;

/**
 * Machine names of the site structure used by the custom code.
 *
 * The content model itself lives in config/sync. Keeping its machine names in
 * one place makes the dependency between code and configuration explicit.
 */
final class AgendaCommun {

  /**
   * Content type of events.
   */
  public const EVENT_BUNDLE = 'evenement';

  /**
   * Content type of associations.
   */
  public const ASSOCIATION_BUNDLE = 'association';

  /**
   * Content type of venues.
   */
  public const VENUE_BUNDLE = 'lieu';

  /**
   * Date range field of events (start and end).
   */
  public const FIELD_DATE = 'field_date';

  /**
   * Reference from an event to the association that organises it.
   */
  public const FIELD_ASSOCIATION = 'field_association';

  /**
   * Reference from an event to its venue.
   */
  public const FIELD_VENUE = 'field_lieu';

  /**
   * Search API index listing the events.
   */
  public const SEARCH_INDEX = 'agenda';

}
