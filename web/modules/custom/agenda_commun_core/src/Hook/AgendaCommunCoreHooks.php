<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core\Hook;

use Drupal\agenda_commun_core\AgendaCommun;
use Drupal\agenda_commun_core\EventRepository;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations of the Agenda Commun core module.
 */
final class AgendaCommunCoreHooks {

  use StringTranslationTrait;

  /**
   * State key storing the time of the last expiry check.
   */
  public const LAST_EXPIRY_CHECK = 'agenda_commun_core.last_expiry_check';

  public function __construct(
    private readonly EventRepository $eventRepository,
    #[Autowire(service: 'cache_tags.invalidator')]
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    #[Autowire(service: 'state')]
    private readonly StateInterface $state,
    #[Autowire(service: 'datetime.time')]
    private readonly TimeInterface $time,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.agenda_commun_core') {
      return NULL;
    }
    $output = '<h2>' . $this->t('About') . '</h2>';
    $output .= '<p>' . $this->t('Agenda Commun core adds an upcoming events block, a readable date range formatter, a check that refuses an event already published for the same day and venue, and the <code>drush agenda-commun:duplicates</code> command.') . '</p>';
    $output .= '<p>' . $this->t('On each cron run, cached listings are refreshed as soon as an event is over, so that past events disappear from the agenda.') . '</p>';
    return $output;
  }

  /**
   * Implements hook_entity_type_alter().
   *
   * @param array<string, \Drupal\Core\Entity\EntityTypeInterface> $entity_types
   *   The entity type definitions.
   */
  #[Hook('entity_type_alter')]
  public function entityTypeAlter(array &$entity_types): void {
    if (isset($entity_types['node'])) {
      $entity_types['node']->addConstraint('AgendaCommunDuplicateEvent');
    }
  }

  /**
   * Implements hook_cron().
   *
   * Pages showing upcoming events are cached until their content changes. An
   * event that ends does not change any content, so without this hook a past
   * event would remain listed in cached pages (the anonymous page cache
   * ignores max-age). The listings are invalidated only when at least one
   * event ended since the previous check.
   */
  #[Hook('cron')]
  public function cron(): void {
    $now = $this->time->getCurrentTime();
    $last_check = (int) $this->state->get(self::LAST_EXPIRY_CHECK, $now - 3600);
    if ($this->eventRepository->countEndedBetween($last_check, $now) > 0) {
      // Views listing nodes are tagged with the generic list tag.
      $this->cacheTagsInvalidator->invalidateTags([
        'node_list',
        'node_list:' . AgendaCommun::EVENT_BUNDLE,
        'search_api_list:' . AgendaCommun::SEARCH_INDEX,
      ]);
    }
    $this->state->set(self::LAST_EXPIRY_CHECK, $now);
  }

}
