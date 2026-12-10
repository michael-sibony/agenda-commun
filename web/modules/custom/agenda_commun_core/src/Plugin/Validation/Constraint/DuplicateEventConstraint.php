<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Refuses an event that is already published for the same day and venue.
 *
 * Added to the node entity type by agenda_commun_core_entity_type_alter(); it
 * only applies to events.
 */
#[Constraint(
  id: 'AgendaCommunDuplicateEvent',
  label: new TranslatableMarkup('Duplicate event', [], ['context' => 'Validation']),
  type: ['entity:node'],
)]
final class DuplicateEventConstraint extends SymfonyConstraint {

  #[HasNamedArguments]
  public function __construct(
    public string $message = 'An event with a very similar title is already published for the same day and venue: %title. Edit that event instead of creating a duplicate.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct(groups: $groups, payload: $payload);
  }

}
