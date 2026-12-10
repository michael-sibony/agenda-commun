<?php

declare(strict_types=1);

namespace Drupal\agenda_commun_migrate\Plugin\migrate\process;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateException;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds a datetime value from a number of days after today and a time.
 *
 * The sample events are dated relative to the import day, so the agenda shows
 * upcoming events whenever the site is installed. The time is local (site
 * timezone, daylight saving time included); the value is returned in UTC, the
 * storage timezone of datetime fields.
 *
 * Example:
 * @code
 * field_date/value:
 *   plugin: agenda_commun_relative_date
 *   source:
 *     - days
 *     - time
 *   timezone: Europe/Paris
 * @endcode
 *
 * With days = 3 and time = "14:30", the result is the date three days after
 * today at 14:30 in Paris, for example "2026-03-17T13:30:00".
 */
#[MigrateProcess(id: 'agenda_commun_relative_date')]
final class RelativeDate extends ProcessPluginBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs the plugin.
   *
   * @param array<string, mixed> $configuration
   *   The plugin configuration; "timezone" is optional.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param string $siteTimezone
   *   The default timezone of the site.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected TimeInterface $time,
    protected string $siteTimezone,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * Creates the plugin from the container.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $timezone = $container->get('config.factory')->get('system.date')->get('timezone.default');
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('datetime.time'),
      is_string($timezone) && $timezone !== '' ? $timezone : date_default_timezone_get(),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): string {
    if (!is_array($value) || count($value) !== 2) {
      throw new MigrateException(sprintf('%s expects a number of days and a time, for example [3, "14:30"].', $this->getPluginId()));
    }
    [$days, $time] = array_values($value);
    if (!is_numeric($days) || !is_string($time) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches) !== 1) {
      throw new MigrateException(sprintf('%s: invalid value "%s %s".', $this->getPluginId(), print_r($days, TRUE), print_r($time, TRUE)));
    }

    $configured = $this->configuration['timezone'] ?? NULL;
    $timezone = new \DateTimeZone(is_string($configured) && $configured !== '' ? $configured : $this->siteTimezone);
    $date = (new \DateTimeImmutable('@' . $this->time->getCurrentTime()))
      ->setTimezone($timezone)
      ->setTime(0, 0)
      ->modify(sprintf('%+d days', (int) $days))
      ->setTime((int) $matches[1], (int) $matches[2]);

    return $date->setTimezone(new \DateTimeZone('UTC'))->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
  }

}
