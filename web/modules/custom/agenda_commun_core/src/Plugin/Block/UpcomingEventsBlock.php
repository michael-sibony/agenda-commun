<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core\Plugin\Block;

use Drupal\agenda_commun_core\AgendaCommun;
use Drupal\agenda_commun_core\EventRepository;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists the next events, adapted to the page being viewed.
 *
 * - On an association page: the events organised by that association.
 * - On a venue page: the events taking place there.
 * - On an event page: the other events of the same association (or, failing
 *   that, of the same venue).
 * - Anywhere else: the next events of the agenda.
 */
#[Block(
  id: 'agenda_commun_upcoming_events',
  admin_label: new TranslatableMarkup('Upcoming events'),
  category: new TranslatableMarkup('Agenda Commun'),
)]
final class UpcomingEventsBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Shortest lifetime of the block in cache, in seconds.
   */
  private const MINIMUM_MAX_AGE = 60;

  /**
   * Constructs the block.
   *
   * @param array<string, mixed> $configuration
   *   The block configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\agenda_commun_core\EventRepository $eventRepository
   *   Finds the events.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats the dates.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EventRepository $eventRepository,
    protected RouteMatchInterface $routeMatch,
    protected TimeInterface $time,
    protected DateFormatterInterface $dateFormatter,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * Creates the block from the container.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The block configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('agenda_commun_core.event_repository'),
      $container->get('current_route_match'),
      $container->get('datetime.time'),
      $container->get('date.formatter'),
    );
  }

  /**
   * Default settings: number of events listed.
   *
   * @return array<string, mixed>
   *   The default configuration.
   */
  public function defaultConfiguration(): array {
    return ['items' => 3];
  }

  /**
   * Adds the number of events to the block settings form.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['items'] = [
      '#type' => 'number',
      '#title' => $this->t('Number of events'),
      '#min' => 1,
      '#max' => 20,
      '#default_value' => $this->configuration['items'],
      '#required' => TRUE,
    ];
    return $form;
  }

  /**
   * Saves the number of events.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['items'] = (int) $form_state->getValue('items');
  }

  /**
   * Builds the list of events.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function build(): array {
    $node = $this->currentNode();
    [$references, $exclude] = $this->filters($node);
    $events = $this->eventRepository->upcoming((int) $this->configuration['items'], $references, $exclude);

    $cacheability = (new CacheableMetadata())
      ->setCacheTags(['node_list:' . AgendaCommun::EVENT_BUNDLE])
      ->setCacheContexts(['route', 'user.node_grants:view', 'timezone']);
    if ($node !== NULL) {
      $cacheability->addCacheableDependency($node);
    }

    if ($events === []) {
      $build = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('No upcoming event for the moment.'),
        '#attributes' => ['class' => ['evenements-a-venir__vide']],
      ];
      $cacheability->applyTo($build);
      return $build;
    }

    $items = [];
    $first_end = NULL;
    foreach ($events as $event) {
      $cacheability->addCacheableDependency($event);
      $value = $event->get(AgendaCommun::FIELD_DATE)->getValue()[0] ?? [];
      $start = $this->toTimestamp($value['value'] ?? NULL);
      $end = $this->toTimestamp($value['end_value'] ?? NULL) ?? $start;
      if ($end !== NULL) {
        $first_end = $first_end === NULL ? $end : min($first_end, $end);
      }
      $items[] = [
        'link' => $event->toLink()->toRenderable() + ['#attributes' => ['class' => ['evenements-a-venir__lien']]],
        'date' => $start === NULL ? [] : [
          '#type' => 'html_tag',
          '#tag' => 'time',
          '#value' => $this->dateFormatter->format($start, 'agenda_commun_long'),
          '#attributes' => [
            'class' => ['evenements-a-venir__date'],
            'datetime' => $this->dateFormatter->format($start, 'custom', 'c'),
          ],
        ],
      ];
    }

    // The list changes when its first event is over.
    if ($first_end !== NULL) {
      $cacheability->setCacheMaxAge(max(self::MINIMUM_MAX_AGE, $first_end - $this->time->getCurrentTime()));
    }

    $build = [
      '#theme' => 'item_list',
      '#items' => $items,
      '#attributes' => ['class' => ['evenements-a-venir']],
    ];
    $cacheability->applyTo($build);
    return $build;
  }

  /**
   * The list depends on the page being viewed.
   *
   * @return string[]
   *   Cache contexts.
   */
  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), ['route']);
  }

  /**
   * The list changes when any event is saved.
   *
   * @return string[]
   *   Cache tags.
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['node_list:' . AgendaCommun::EVENT_BUNDLE]);
  }

  /**
   * Returns the node of the current page, if any.
   */
  private function currentNode(): ?NodeInterface {
    $node = $this->routeMatch->getParameter('node');
    return $node instanceof NodeInterface ? $node : NULL;
  }

  /**
   * Computes the query filters for the current page.
   *
   * @return array{0: array<string, int|string>, 1: int|null}
   *   Reference conditions and the ID of the event to exclude.
   */
  private function filters(?NodeInterface $node): array {
    if ($node === NULL || $node->isNew()) {
      return [[], NULL];
    }
    $id = (int) $node->id();
    return match ($node->bundle()) {
      AgendaCommun::ASSOCIATION_BUNDLE => [[AgendaCommun::FIELD_ASSOCIATION => $id], NULL],
      AgendaCommun::VENUE_BUNDLE => [[AgendaCommun::FIELD_VENUE => $id], NULL],
      AgendaCommun::EVENT_BUNDLE => [$this->eventFilters($node), $id],
      default => [[], NULL],
    };
  }

  /**
   * Filters for the events related to an event: same association or venue.
   *
   * @return array<string, int|string>
   *   Reference conditions.
   */
  private function eventFilters(NodeInterface $event): array {
    foreach ([AgendaCommun::FIELD_ASSOCIATION, AgendaCommun::FIELD_VENUE] as $field_name) {
      if (!$event->hasField($field_name)) {
        continue;
      }
      $target_id = $event->get($field_name)->getValue()[0]['target_id'] ?? NULL;
      if (is_int($target_id) || (is_string($target_id) && $target_id !== '')) {
        return [$field_name => $target_id];
      }
    }
    return [];
  }

  /**
   * Converts a stored datetime value (UTC) to a timestamp.
   */
  private function toTimestamp(mixed $value): ?int {
    if (!is_string($value) || $value === '') {
      return NULL;
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $value, new \DateTimeZone('UTC'));
    return $date === FALSE ? NULL : $date->getTimestamp();
  }

}
