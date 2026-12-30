<?php

/*
 * This file is part of the demo.austral.dev project.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace App\Website;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Date Formatter.
 *
 * The dates and the durations of the site, from its translations (website.date): the PHP image of Austral has the ICU data of
 * English only, IntlDateFormatter would write French in English.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DateFormatter
{
  /**
   * DateFormatter constructor
   *
   * @param TranslatorInterface $translator
   */
  public function __construct(private TranslatorInterface $translator)
  {
  }

  /**
   * format
   *
   * @param \DateTimeInterface $date
   * @param string             $format        key of website.date.formats
   * @param bool               $isCapitalized for the start of a sentence
   *
   * @return string
   */
  public function format(\DateTimeInterface $date, string $format, bool $isCapitalized = false): string
  {
    $text = $this->trans("website.date.formats.{$format}", [
      '%day%' => $date->format('j'),
      '%ordinal%' => '1' === $date->format('j') ? $this->trans('website.date.first') : $date->format('j'),
      '%weekday%' => $this->trans("website.date.weekdays.{$date->format('N')}"),
      '%month%' => $this->trans("website.date.months.{$date->format('n')}"),
      '%short_month%' => $this->trans("website.date.short_months.{$date->format('n')}"),
      '%time%' => $this->time($date),
    ]);

    return $isCapitalized ? mb_ucfirst($text) : $text;
  }

  /**
   * duration
   *
   * @param int $minutes
   *
   * @return string
   */
  public function duration(int $minutes): string
  {
    $parameters = ['%hours%' => (string) intdiv($minutes, 60), '%minutes%' => \sprintf('%02d', $minutes % 60)];

    return match (true)
    {
      $minutes < 60 => $this->trans('website.duration.minutes', ['%minutes%' => (string) $minutes]),
      0 === $minutes % 60 => $this->trans('website.duration.hours', $parameters),
      default => $this->trans('website.duration.hours_minutes', $parameters),
    };
  }

  /**
   * time
   *
   * @param \DateTimeInterface $date
   *
   * @return string
   */
  private function time(\DateTimeInterface $date): string
  {
    return $this->trans('00' === $date->format('i') ? 'website.date.hour' : 'website.date.hour_minute', ['%hour%' => $date->format('G'), '%minute%' => $date->format('i')]);
  }

  /**
   * trans
   *
   * @param string                $key
   * @param array<string, string> $parameters
   *
   * @return string
   */
  private function trans(string $key, array $parameters = []): string
  {
    return $this->translator->trans($key, $parameters, 'austral');
  }
}
