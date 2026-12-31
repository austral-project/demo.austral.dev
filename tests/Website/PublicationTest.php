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

use App\Entity\Article;
use App\Entity\Austral\SeoBundle\UrlParameter;
use App\Entity\Interfaces\PublishedInterface;
use App\Entity\Recipe;
use App\Entity\Workshop;
use App\EventListener\PublicationAdminListener;
use App\EventListener\PublicationListener;
use App\Security\RecipeDocumentVoter;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\DomainBundle\Bridge\Seo\DomainUrlContextProvider;
use Austral\DomainBundle\EntityManager\DomainEntityManager;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\EntityFileBundle\File\Upload\FileUploader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The field isPublished of a recipe gives the status of its URLs, in the two languages.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(PublicationAdminListener::class)]
#[CoversClass(PublicationListener::class)]
#[CoversClass(RecipeDocumentVoter::class)]
final class PublicationTest extends WebsiteTestCase
{
  private const string LIST = '/austral-admin/cooking/recipes';

  /**
   * testADraftIsForTheBackOffice
   *
   * @return void
   */
  public function testADraftIsForTheBackOffice(): void
  {
    $this->assertStatus(404, '/fr/recettes/brouillon-test');
    $this->assertStatus(404, '/en/recipes/test-draft');
    $this->login();
    $this->assertStatus(200, '/fr/recettes/brouillon-test');
    self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
  }

  /**
   * publishedProvider
   *
   * @return iterable<string, array{class-string<PublishedInterface>, string, array<string, list<string>>}> class, key, pages that show the object by its address
   */
  public static function publishedProvider(): iterable
  {
    yield 'recipe' => [Recipe::class, 'test-tart', ['/fr/recettes/tarte-test' => ['/fr', '/fr/recettes'], '/en/recipes/test-tart' => ['/en', '/en/recipes']]];
    yield 'workshop' => [Workshop::class, 'test-workshop', ['/fr/ateliers/atelier-test' => ['/fr/ateliers', '/fr/recettes/ragout-test', '/fr/magazine/article-test'], '/en/workshops/test-workshop' => ['/en/workshops', '/en/recipes/test-stew']]];
    yield 'article' => [Article::class, 'test-article', ['/fr/magazine/article-test' => ['/fr/magazine'], '/en/magazine/test-article' => ['/en/magazine']]];
  }

  /**
   * testTheSiteForgetsWhatIsNotPublished
   * Its page, the lists and the sitemap, in the two languages. The sitemap has no page while the site is out of the search engines.
   *
   * @param class-string<PublishedInterface> $class
   * @param string                           $key
   * @param array<string, list<string>>      $addresses
   *
   * @return void
   */
  #[DataProvider('publishedProvider')]
  public function testTheSiteForgetsWhatIsNotPublished(string $class, string $key, array $addresses): void
  {
    $domains = self::getContainer()->get(DomainEntityManager::class);
    $site = $domains->getRepository()->findOneBy(['keyname' => 'demo']) ?? self::fail('The site does not exist.');
    $domains->update($site->setConfigKey(DomainUrlContextProvider::CONFIG_KEY_IS_INDEX, true));
    self::getContainer()->get(DomainUrlContextProvider::class)->reset();
    foreach ([true, false] as $isPublished)
    {
      $this->content($class, $key)->setIsPublished($isPublished);
      $this->entityManager()->flush();
      $this->entityManager()->clear();
      $sitemap = $this->sitemap();
      foreach ($addresses as $address => $pages)
      {
        $this->assertStatus($isPublished ? 200 : 404, $address);
        self::assertSame($isPublished, \in_array("http://demo.austral.dev{$address}", $sitemap, true), "{$address} in the sitemap");
        foreach ($pages as $url)
        {
          $page = $this->client->request('GET', $url);
          self::assertResponseIsSuccessful($url);
          self::assertSame($isPublished, $page->filter("main a[href^=\"{$address}\"]")->count() > 0, "{$address} in {$url}");
        }
      }
    }
  }

  /**
   * testTheListPublishes
   *
   * @return void
   */
  public function testTheListPublishes(): void
  {
    $this->login();
    $id = $this->content(Recipe::class, 'test-draft')->getId();
    $this->post(self::LIST, self::LIST."/{$id}/toggle/isPublished?value=1");
    self::assertResponseIsSuccessful();
    $this->assertStatuses(PublicationStatus::Published, $this->content(Recipe::class, 'test-draft'));

    $this->post(self::LIST, self::LIST.'/batch', ['action' => 'change.isPublished', 'value' => '0', 'ids' => [$id, $this->content(Recipe::class, 'test-tart')->getId()]]);
    self::assertResponseIsSuccessful();
    foreach (['test-draft', 'test-tart'] as $key)
    {
      $this->assertStatuses(PublicationStatus::Draft, $this->content(Recipe::class, $key));
    }
    $this->client->getCookieJar()->clear();
    $this->assertStatus(404, '/fr/recettes/tarte-test');
    self::assertStringNotContainsString('Tarte test', $this->client->request('GET', '/fr')->filter('main')->text());
  }

  /**
   * testTheFormPublishes
   * In one language: the URLs of the two follow. The status of seo-bundle is not in the form any more.
   *
   * @return void
   */
  public function testTheFormPublishes(): void
  {
    $this->login();
    $recipe = $this->content(Recipe::class, 'test-tart');
    $form = $this->client->request('GET', self::LIST."/{$recipe->getId()}/edit/en")->filter('form[name="form"]')->form();
    self::assertArrayNotHasKey('urlParameterStatus', $form->getPhpValues()['form']);
    $isPublished = $form['form[isPublished]'];
    self::assertInstanceOf(ChoiceFormField::class, $isPublished);
    $isPublished->untick();
    $this->client->submit($form);
    self::assertResponseRedirects();
    $this->assertStatuses(PublicationStatus::Draft, $this->content(Recipe::class, 'test-tart'));
  }

  /**
   * testTheUrlsCannotDiffer
   * Changed alone, a URL gets back the status of its recipe.
   *
   * @return void
   */
  public function testTheUrlsCannotDiffer(): void
  {
    $recipe = $this->content(Recipe::class, 'test-tart');
    foreach ($this->urls($recipe) as $url)
    {
      $url->setStatus(PublicationStatus::Unpublished);
    }
    $this->entityManager()->flush();
    $this->assertStatuses(PublicationStatus::Published, $recipe);
  }

  /**
   * testANewRecipeAndACopy
   *
   * @return void
   */
  public function testANewRecipeAndACopy(): void
  {
    $recipe = $this->createRecipe();
    $this->assertStatuses(PublicationStatus::Draft, $recipe);

    $this->login();
    $id = $this->content(Recipe::class, 'test-tart')->getId();
    $this->client->submit($this->client->request('GET', self::LIST."/{$id}/edit/fr")->filter('#austral-admin-action-duplicate')->form());
    self::assertResponseRedirects();
    $this->entityManager()->clear();
    $copy = array_find($this->entityManager()->getRepository(Recipe::class)->findAll(), static fn (Recipe $other): bool => 'Tarte test' === $other->setCurrentLanguage('fr')->getTitle() && $id !== $other->getId()) ?? self::fail('The recipe is not copied.');
    self::assertFalse($copy->getIsPublished());
    $this->assertStatuses(PublicationStatus::Draft, $copy);
  }

  /**
   * testThePdfOfARecipe
   * Private: everybody downloads the one of a published recipe only.
   *
   * @return void
   */
  public function testThePdfOfARecipe(): void
  {
    $recipe = $this->content(Recipe::class, 'test-tart');
    $path = (string) tempnam(sys_get_temp_dir(), 'demo-test');
    file_put_contents($path, '%PDF-1.4');
    $mapping = self::getContainer()->get(Mapping::class)->getFieldsMappingByFieldname(Recipe::class, FieldFileMapping::class, 'document');
    self::getContainer()->get(FileUploader::class)->uploadFile($mapping, $recipe, new UploadedFile($path, 'tart.pdf', test: true));
    $this->entityManager()->flush();

    $url = (string) $this->client->request('GET', '/fr/recettes/tarte-test')->filter('a[href*="/download/"]')->attr('href');
    $this->assertStatus(200, $url);
    $this->content(Recipe::class, 'test-tart')->setIsPublished(false);
    $this->entityManager()->flush();
    $this->assertStatus(401, $url);
  }

  /**
   * sitemap
   *
   * @return list<string> addresses of the sitemaps of all the languages
   */
  private function sitemap(): array
  {
    $read = function (string $url): array {
      $this->assertStatus(200, $url);

      return array_map(strval(...), new \SimpleXMLElement((string) $this->client->getResponse()->getContent())->xpath('//*[local-name()="loc"]') ?: []);
    };

    return array_merge(...array_map($read, $read('/sitemap.xml')));
  }

  /**
   * assertStatuses
   *
   * @param PublicationStatus  $status
   * @param PublishedInterface $object
   *
   * @return void
   */
  private function assertStatuses(PublicationStatus $status, PublishedInterface $object): void
  {
    $this->entityManager()->clear();
    self::assertSame(['en' => $status, 'fr' => $status], array_map(static fn (UrlParameter $url): PublicationStatus => $url->getStatus(), $this->urls($object)));
  }

  /**
   * urls
   *
   * @param PublishedInterface $object
   *
   * @return array<string, UrlParameter> by language
   */
  private function urls(PublishedInterface $object): array
  {
    $urls = $this->entityManager()->getRepository(UrlParameter::class)->findBy(['objectClass' => $object::class, 'objectId' => $object->getId()], ['language' => 'ASC']);

    return array_combine(array_map(static fn (UrlParameter $url): string => (string) $url->getLanguage(), $urls), $urls);
  }
}
