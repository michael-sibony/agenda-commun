<?php

declare(strict_types=1);

namespace Drupal\Tests\agenda_commun_core\Kernel;

use Drupal\agenda_commun_core\AgendaCommun;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\datetime_range\Plugin\Field\FieldType\DateRangeItem;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Creates the part of the content model the custom code relies on.
 *
 * The full model is in config/sync; the kernel tests only need the event
 * content type with its date, association and venue fields.
 */
abstract class AgendaCommunKernelTestBase extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'agenda_commun_core',
    'datetime',
    'datetime_range',
    'field',
    'filter',
    'node',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    date_default_timezone_set('UTC');
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'filter', 'node', 'agenda_commun_core']);
    $this->config('system.date')->set('timezone.default', 'UTC')->save();

    foreach ([AgendaCommun::EVENT_BUNDLE, AgendaCommun::ASSOCIATION_BUNDLE, AgendaCommun::VENUE_BUNDLE] as $bundle) {
      NodeType::create(['type' => $bundle, 'name' => ucfirst($bundle)])->save();
    }

    FieldStorageConfig::create([
      'field_name' => AgendaCommun::FIELD_DATE,
      'entity_type' => 'node',
      'type' => 'daterange',
      'settings' => ['datetime_type' => DateRangeItem::DATETIME_TYPE_DATETIME],
    ])->save();
    FieldConfig::create([
      'field_name' => AgendaCommun::FIELD_DATE,
      'entity_type' => 'node',
      'bundle' => AgendaCommun::EVENT_BUNDLE,
      'label' => 'Date',
    ])->save();

    $references = [
      AgendaCommun::FIELD_ASSOCIATION => AgendaCommun::ASSOCIATION_BUNDLE,
      AgendaCommun::FIELD_VENUE => AgendaCommun::VENUE_BUNDLE,
    ];
    foreach ($references as $field_name => $target_bundle) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'node',
        'type' => 'entity_reference',
        'settings' => ['target_type' => 'node'],
      ])->save();
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'node',
        'bundle' => AgendaCommun::EVENT_BUNDLE,
        'label' => $field_name,
        'settings' => [
          'handler' => 'default:node',
          'handler_settings' => ['target_bundles' => [$target_bundle => $target_bundle]],
        ],
      ])->save();
    }

    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * Creates an event.
   *
   * @param string $title
   *   The title.
   * @param string $start
   *   Start, relative to now (for example "+2 days 14:00") or absolute.
   * @param string $end
   *   End, in the same format.
   * @param \Drupal\node\NodeInterface|null $association
   *   The organizing association.
   * @param \Drupal\node\NodeInterface|null $venue
   *   The venue.
   * @param bool $published
   *   Whether the event is published.
   */
  protected function createEvent(string $title, string $start, string $end, ?NodeInterface $association = NULL, ?NodeInterface $venue = NULL, bool $published = TRUE): NodeInterface {
    $event = Node::create([
      'type' => AgendaCommun::EVENT_BUNDLE,
      'title' => $title,
      'status' => $published ? NodeInterface::PUBLISHED : NodeInterface::NOT_PUBLISHED,
      AgendaCommun::FIELD_DATE => ['value' => $this->storageDate($start), 'end_value' => $this->storageDate($end)],
      AgendaCommun::FIELD_ASSOCIATION => $association?->id(),
      AgendaCommun::FIELD_VENUE => $venue?->id(),
    ]);
    $event->save();
    return $event;
  }

  /**
   * Creates a published node of a given content type.
   */
  protected function createContent(string $bundle, string $title): NodeInterface {
    $node = Node::create(['type' => $bundle, 'title' => $title, 'status' => NodeInterface::PUBLISHED]);
    $node->save();
    return $node;
  }

  /**
   * Converts a date expression to the storage format of datetime fields.
   */
  protected function storageDate(string $expression): string {
    $now = $this->container->get('datetime.time')->getCurrentTime();
    $date = (new \DateTimeImmutable('@' . $now))->modify($expression);
    return $date->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
  }

}
