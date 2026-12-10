<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core\Plugin\Validation\Constraint;

use Drupal\agenda_commun_core\AgendaCommun;
use Drupal\agenda_commun_core\DuplicateDetector;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Validates the AgendaCommunDuplicateEvent constraint.
 */
final class DuplicateEventConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(
    private readonly DuplicateDetector $duplicateDetector,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('agenda_commun_core.duplicate_detector'));
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$constraint instanceof DuplicateEventConstraint) {
      throw new UnexpectedTypeException($constraint, DuplicateEventConstraint::class);
    }
    if (!$value instanceof NodeInterface || $value->bundle() !== AgendaCommun::EVENT_BUNDLE) {
      return;
    }
    $duplicates = $this->duplicateDetector->findDuplicates($value);
    $duplicate = reset($duplicates);
    if ($duplicate === FALSE) {
      return;
    }
    $this->context->buildViolation($constraint->message)
      ->setParameter('%title', (string) $duplicate->label())
      ->atPath('title')
      ->addViolation();
  }

}
