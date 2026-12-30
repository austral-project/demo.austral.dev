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

namespace App\Tests\Translation;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;

/**
 * The texts of the project exist in French and in English.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversNothing]
final class TranslationsTest extends TestCase
{
  /**
   * testTheTwoLanguagesHaveTheSameKeys
   *
   * @return void
   */
  public function testTheTwoLanguagesHaveTheSameKeys(): void
  {
    $files = glob(\dirname(__DIR__, 2).'/translations/*.fr.yaml') ?: self::fail('The project has no translation.');
    foreach ($files as $file)
    {
      $french = $this->messages($file, 'fr');
      $english = $this->messages(str_replace('.fr.yaml', '.en.yaml', $file), 'en');
      self::assertSame([], array_diff(array_keys($french), array_keys($english)), 'Without English text');
      self::assertSame([], array_diff(array_keys($english), array_keys($french)), 'Without French text');
      foreach ($french as $key => $text)
      {
        self::assertNotSame('', trim($text), "{$key} (fr)");
        self::assertNotSame('', trim($english[$key]), "{$key} (en)");
        self::assertSame($this->parameters($text), $this->parameters($english[$key]), "The parameters of {$key}");
      }
    }
  }

  /**
   * messages
   *
   * @param string $file
   * @param string $locale
   *
   * @return array<string, string>
   */
  private function messages(string $file, string $locale): array
  {
    return new YamlFileLoader()->load($file, $locale)->all('messages');
  }

  /**
   * parameters
   *
   * @param string $text
   *
   * @return list<string>
   */
  private function parameters(string $text): array
  {
    preg_match_all('/%\w+%/', $text, $matches);
    $parameters = array_values(array_unique($matches[0]));
    sort($parameters);

    return $parameters;
  }
}
