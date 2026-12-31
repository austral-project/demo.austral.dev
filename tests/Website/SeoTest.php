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

use App\Entity\Austral\WebsiteBundle\Page;
use App\Entity\Recipe;
use App\Website\SeoInstaller;
use App\Website\SiteInstaller;
use Austral\DomainBundle\Bridge\Seo\DomainUrlContextProvider;
use Austral\DomainBundle\EntityManager\DomainEntityManager;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * What the search engines and the social networks read, and what the back office shows of it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(SeoInstaller::class)]
#[CoversClass(SiteInstaller::class)]
final class SeoTest extends WebsiteTestCase
{
  /**
   * testTheHeadOfAPage
   *
   * @return void
   */
  public function testTheHeadOfAPage(): void
  {
    $this->assertStatus(200, '/fr/recettes/tarte-test');
    self::assertPageTitleSame("Recette de tarte - La Table d'Austral");
    self::assertSame('Description tarte', $this->meta('name', 'description'));
    self::assertSame('Partage tarte', $this->meta('property', 'og:title'));
    self::assertSame('Texte partage tarte', $this->meta('property', 'og:description'));
    self::assertStringContainsString('/socialImage/', $this->meta('property', 'og:image'));
    self::assertSame('summary_large_image', $this->meta('name', 'twitter:card'));

    $this->assertStatus(200, '/en');
    self::assertPageTitleSame("Home title - La Table d'Austral");
    self::assertSame('Home sharing', $this->meta('property', 'og:title'));
  }

  /**
   * testAPageWithoutSeo
   * A recipe created in the back office: its summary and its image.
   *
   * @return void
   */
  public function testAPageWithoutSeo(): void
  {
    $this->assertStatus(200, '/fr/recettes/ragout-test');
    self::assertPageTitleSame("Ragoût test - La Table d'Austral");
    self::assertSame('Un ragoût.', $this->meta('name', 'description'));
    self::assertStringContainsString('/recipe/', $this->meta('property', 'og:image'));
  }

  /**
   * testOnlyTheEmptyFieldsAreWritten
   *
   * @return void
   */
  public function testOnlyTheEmptyFieldsAreWritten(): void
  {
    $url = $this->url(Recipe::class, (string) $this->content(Recipe::class, 'test-tart')->getId());
    $image = $url->getSocialImage();
    self::assertNotNull($image);
    $url->setSeoTitle('Mon titre')->setSeoDescription(null);
    $this->entityManager()->flush();

    self::assertStringContainsString('SEO of the URLs: 1 created.', $this->install());
    $url = $this->url(Recipe::class, (string) $url->getObjectId());
    self::assertSame('Mon titre', $url->getSeoTitle());
    self::assertSame('Description tarte', $url->getSeoDescription());
    self::assertSame($image, $url->getSocialImage());
  }

  /**
   * testTheSiteIsOutOfTheSearchEngines
   * By the pages, not by robots.txt: the social networks read the pages. What is chosen in the back office is kept.
   *
   * @return void
   */
  public function testTheSiteIsOutOfTheSearchEngines(): void
  {
    $this->assertStatus(200, '/fr');
    self::assertSame('noindex, nofollow', $this->meta('name', 'robots'));

    $domains = self::getContainer()->get(DomainEntityManager::class);
    $site = $domains->getRepository()->findOneBy(['keyname' => 'demo']) ?? self::fail('The site does not exist.');
    $domains->update($site->setConfigKey(DomainUrlContextProvider::CONFIG_KEY_IS_INDEX, true)->setConfigKey(DomainUrlContextProvider::CONFIG_KEY_IS_FOLLOW, null));
    $this->install();
    $site = $domains->getRepository()->findOneBy(['keyname' => 'demo']) ?? self::fail('The site does not exist.');
    self::assertTrue($site->getConfigKey(DomainUrlContextProvider::CONFIG_KEY_IS_INDEX));
    self::assertFalse($site->getConfigKey(DomainUrlContextProvider::CONFIG_KEY_IS_FOLLOW));
  }

  /**
   * testTheErrorPage
   *
   * @return void
   */
  public function testTheErrorPage(): void
  {
    $page = $this->entityManager()->getRepository(Page::class)->findOneBy(['keyname' => 'error-404']) ?? self::fail('The page does not exist.');
    $url = $this->url(Page::class, (string) $page->getId());
    self::assertFalse($url->getIsIndex());
    self::assertFalse($url->getInSitemap());
  }

  /**
   * url
   *
   * @param class-string $class
   * @param string       $id
   *
   * @return UrlParameterInterface<object> the French URL of an object
   */
  private function url(string $class, string $id): UrlParameterInterface
  {
    return $this->entityManager()->getRepository(UrlParameterInterface::class)->findOneBy(['objectClass' => $class, 'objectId' => $id, 'language' => 'fr']) ?? self::fail('The URL does not exist.');
  }

  /**
   * meta
   *
   * @param string $attribute
   * @param string $name
   *
   * @return string
   */
  private function meta(string $attribute, string $name): string
  {
    return (string) $this->client->getCrawler()->filter("meta[{$attribute}=\"{$name}\"]")->attr('content');
  }
}
