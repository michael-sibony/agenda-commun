<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_core\Plugin\Field\FieldFormatter;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Displays a date range as a sentence, the way people say it.
 *
 * - "Saturday 14 March 2026, from 14:00 to 18:00" for an event on one day.
 * - "From Saturday 14 March 2026 at 09:00 to Sunday 15 March 2026 at 17:00"
 *   for an event over several days.
 *
 * Each date is wrapped in a <time> element carrying the ISO 8601 value, which
 * keeps the information readable by assistive technologies and machines.
 */
#[FieldFormatter(
  id: 'agenda_commun_date_range',
  label: new TranslatableMarkup('Readable date range'),
  field_types: ['daterange'],
)]
final class ReadableDateRangeFormatter extends FormatterBase {

  /**
   * Formats the dates.
   */
  private DateFormatterInterface $dateFormatter;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->dateFormatter = $container->get('date.formatter');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings(): array {
    return [
      'day_format' => 'l j F Y',
      'time_format' => 'H:i',
    ] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $form['day_format'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Day format'),
      '#description' => $this->t('PHP date format, for example %format.', ['%format' => 'l j F Y']),
      '#default_value' => $this->getSetting('day_format'),
      '#required' => TRUE,
    ];
    $form['time_format'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Time format'),
      '#description' => $this->t('PHP date format, for example %format.', ['%format' => 'H:i']),
      '#default_value' => $this->getSetting('time_format'),
      '#required' => TRUE,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary(): array {
    return [
      $this->t('Day: @day, time: @time', [
        '@day' => $this->getSetting('day_format'),
        '@time' => $this->getSetting('time_format'),
      ]),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];
    foreach ($items as $delta => $item) {
      $values = $item->getValue();
      $start = $this->parse($values['value'] ?? NULL);
      if ($start === NULL) {
        continue;
      }
      $end = $this->parse($values['end_value'] ?? NULL) ?? $start;
      $elements[$delta] = [
        '#markup' => $this->describe($start, $end),
        '#cache' => ['contexts' => ['timezone']],
      ];
    }
    return $elements;
  }

  /**
   * Builds the sentence describing a date range.
   *
   * @param array{0: int, 1: bool} $start
   *   Start timestamp and whether the value has a time.
   * @param array{0: int, 1: bool} $end
   *   End timestamp and whether the value has a time.
   */
  private function describe(array $start, array $end): MarkupInterface {
    [$start_time, $start_has_time] = $start;
    [$end_time, $end_has_time] = $end;
    $day = (string) $this->getSetting('day_format');
    $time = (string) $this->getSetting('time_format');
    $same_day = $this->dateFormatter->format($start_time, 'custom', 'Y-m-d') === $this->dateFormatter->format($end_time, 'custom', 'Y-m-d');

    if (!$start_has_time || !$end_has_time) {
      if ($same_day) {
        return $this->tag($start_time, $day);
      }
      return $this->t('From @start_day to @end_day', [
        '@start_day' => $this->tag($start_time, $day),
        '@end_day' => $this->tag($end_time, $day),
      ]);
    }
    if ($start_time === $end_time) {
      return $this->t('@day at @time', [
        '@day' => $this->tag($start_time, $day),
        '@time' => $this->tag($start_time, $time),
      ]);
    }
    if ($same_day) {
      return $this->t('@day, from @start to @end', [
        '@day' => $this->tag($start_time, $day),
        '@start' => $this->tag($start_time, $time),
        '@end' => $this->tag($end_time, $time),
      ]);
    }
    return $this->t('From @start_day at @start_time to @end_day at @end_time', [
      '@start_day' => $this->tag($start_time, $day),
      '@start_time' => $this->tag($start_time, $time),
      '@end_day' => $this->tag($end_time, $day),
      '@end_time' => $this->tag($end_time, $time),
    ]);
  }

  /**
   * Wraps a formatted date in a <time> element.
   */
  private function tag(int $timestamp, string $format): Markup {
    return Markup::create(sprintf(
      '<time datetime="%s">%s</time>',
      Html::escape($this->dateFormatter->format($timestamp, 'custom', 'c')),
      Html::escape($this->dateFormatter->format($timestamp, 'custom', $format)),
    ));
  }

  /**
   * Parses a stored value: "Y-m-d\TH:i:s" (UTC) or "Y-m-d" (all day).
   *
   * @return array{0: int, 1: bool}|null
   *   The timestamp and whether the value has a time, or NULL.
   */
  private function parse(mixed $value): ?array {
    if (!is_string($value) || $value === '') {
      return NULL;
    }
    $has_time = strlen($value) > 10;
    $date = $has_time
      ? \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $value, new \DateTimeZone('UTC'))
      : \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone(date_default_timezone_get()));
    return $date === FALSE ? NULL : [$date->getTimestamp(), $has_time];
  }

}
