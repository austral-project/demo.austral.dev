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

use App\ContentBlock\ChefsProvider;
use App\Entity\Chef;
use App\Entity\Traits\PublishedChefTrait;
use Austral\TrashBundle\Trash\TrashManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The site names a chef while he is published only.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(ChefsProvider::class)]
#[CoversTrait(PublishedChefTrait::class)]
final class ChefTest extends WebsiteTestCase
{
  private const array URLS = ['/fr', '/fr/recettes/tarte-test', '/fr/ateliers', '/fr/ateliers/atelier-test', '/fr/chefs', '/fr/magazine', '/fr/magazine/article-test'];

  /**
   * hiddenProvider
   *
   * @return iterable<string, array{bool}> the chef is in the trash
   */
  public static function hiddenProvider(): iterable
  {
    yield 'not published' => [false];
    yield 'in the trash' => [true];
  }

  /**
   * testAChefNotPublishedIsNotNamed
   * In the pages, in the lists and in the structured data. What he wrote in a block goes with him.
   *
   * @param bool $isTrashed
   *
   * @return void
   */
  #[DataProvider('hiddenProvider')]
  public function testAChefNotPublishedIsNotNamed(bool $isTrashed): void
  {
    $chef = $this->content(Chef::class, 'paul');
    $texts = [(string) $chef->getName(), (string) $chef->setCurrentLanguage('fr')->getShort(), 'Une phrase.'];
    $image = (string) $chef->getImage();
    foreach (self::URLS as $url)
    {
      $this->assertStatus(200, $url);
      self::assertStringContainsString($texts[0], (string) $this->client->getResponse()->getContent(), $url);
    }

    $chef = $this->content(Chef::class, 'paul');
    if ($isTrashed)
    {
      self::getContainer()->get(TrashManager::class)->trash($chef);
    }
    else
    {
      $chef->setIsPublished(false);
      $this->entityManager()->flush();
    }
    foreach (self::URLS as $url)
    {
      $this->entityManager()->clear();
      $this->assertStatus(200, $url);
      foreach ([...$texts, pathinfo($image, \PATHINFO_FILENAME)] as $text)
      {
        self::assertStringNotContainsString($text, (string) $this->client->getResponse()->getContent(), $url);
      }
    }
  }
}
