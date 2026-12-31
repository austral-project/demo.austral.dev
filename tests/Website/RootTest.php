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

use App\Controller\RootController;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The language of the visitors: French when their browser prefers it, English otherwise, also for the search engines.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(RootController::class)]
final class RootTest extends WebsiteTestCase
{
  /**
   * testTheRootGoesToTheLanguageOfTheBrowser
   *
   * @return void
   */
  public function testTheRootGoesToTheLanguageOfTheBrowser(): void
  {
    // The last one: a robot, without language
    foreach (['fr-FR,fr;q=0.9,en-US;q=0.8,en;q=0.7' => 'fr', 'fr-CA' => 'fr', 'en-US,en;q=0.9' => 'en', 'en-GB,en;q=0.9,fr;q=0.8' => 'en', 'de-DE,de;q=0.9' => 'en', '' => 'en'] as $accepted => $language)
    {
      $this->client->request('GET', '/?utm_source=news', server: ['HTTP_ACCEPT_LANGUAGE' => $accepted]);

      self::assertResponseRedirects("/{$language}?utm_source=news", 302, $accepted);
      self::assertResponseHeaderSame('Vary', 'Accept-Language');
      self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('private'));
    }
  }

  /**
   * testTheSearchEnginesGetEnglishByDefault
   *
   * @return void
   */
  public function testTheSearchEnginesGetEnglishByDefault(): void
  {
    foreach (['/fr/recettes', '/en/recipes'] as $path)
    {
      $links = $this->client->request('GET', $path)->filter('link[rel="alternate"][hreflang]')->extract(['hreflang', 'href']);

      self::assertResponseIsSuccessful();
      self::assertEqualsCanonicalizing([['en', 'http://demo.austral.dev/en/recipes'], ['fr', 'http://demo.austral.dev/fr/recettes'], ['x-default', 'http://demo.austral.dev/en/recipes']], $links);
    }
  }
}
