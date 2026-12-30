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

namespace App\Tests\Website;

use App\Website\DateFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * The dates and the durations, in French and in English.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(DateFormatter::class)]
final class DateFormatterTest extends TestCase
{
  /**
   * testADate
   *
   * @param string $locale
   * @param string $format
   * @param string $date
   * @param string $expected
   *
   * @return void
   */
  #[TestWith(['fr', 'full', '2027-01-23 14:00', "samedi 23 janvier, 14\u{a0}h"])]
  #[TestWith(['fr', 'full', '2027-01-14 18:30', "jeudi 14 janvier, 18\u{a0}h\u{a0}30"])]
  #[TestWith(['fr', 'day', '2027-02-01', '1er février'])]
  #[TestWith(['fr', 'short', '2027-01-09', '9 janv.'])]
  #[TestWith(['en', 'full', '2027-01-23 14:00', 'Saturday 23 January, 14:00'])]
  #[TestWith(['en', 'full', '2027-01-14 18:30', 'Thursday 14 January, 18:30'])]
  #[TestWith(['en', 'day', '2027-02-01', '1 February'])]
  public function testADate(string $locale, string $format, string $date, string $expected): void
  {
    self::assertSame($expected, $this->formatter($locale)->format(new \DateTimeImmutable($date), $format));
  }

  /**
   * testTheStartOfASentence
   *
   * @return void
   */
  public function testTheStartOfASentence(): void
  {
    self::assertSame('Août', $this->formatter('fr')->format(new \DateTimeImmutable('2027-08-03'), 'month', true));
  }

  /**
   * testADuration
   *
   * @param int    $minutes
   * @param string $expected
   *
   * @return void
   */
  #[TestWith([45, "45\u{a0}min"])]
  #[TestWith([60, "1\u{a0}h"])]
  #[TestWith([65, "1\u{a0}h\u{a0}05"])]
  #[TestWith([90, "1\u{a0}h\u{a0}30"])]
  public function testADuration(int $minutes, string $expected): void
  {
    self::assertSame($expected, $this->formatter('fr')->duration($minutes));
  }

  /**
   * formatter
   *
   * @param string $locale
   *
   * @return DateFormatter
   */
  private function formatter(string $locale): DateFormatter
  {
    $translator = new Translator($locale);
    $translator->addLoader('yaml', new YamlFileLoader());
    $translator->addResource('yaml', \dirname(__DIR__, 2)."/translations/austral.{$locale}.yaml", $locale, 'austral');

    return new DateFormatter($translator);
  }
}
