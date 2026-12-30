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

use App\Entity\Austral\ContentBlockBundle\ComponentValue;
use App\Entity\Austral\WebsiteBundle\Page;
use App\Entity\Recipe;
use App\Handler\WebsiteHandler;
use App\Twig\WebsiteExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Every page of the site, in the two languages.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(WebsiteHandler::class)]
#[CoversClass(WebsiteExtension::class)]
final class PagesTest extends WebsiteTestCase
{
  /**
   * pageProvider
   *
   * @return iterable<string, array{string, string, string}> address, its title (H1), the same page in the other language
   */
  public static function pageProvider(): iterable
  {
    yield 'homepage' => ['/fr', 'Bienvenue', '/en'];
    yield 'homepage in English' => ['/en', 'Welcome', '/fr'];
    yield 'recipes' => ['/fr/recettes', 'Les recettes', '/en/recipes'];
    yield 'recipe' => ['/fr/recettes/tarte-test', 'Tarte test', '/en/recipes/test-tart'];
    yield 'recipe in English' => ['/en/recipes/test-tart', 'Test tart', '/fr/recettes/tarte-test'];
    yield 'workshops' => ['/fr/ateliers', 'Ateliers', '/en/workshops'];
    yield 'workshop' => ['/fr/ateliers/atelier-test', 'Atelier test', '/en/workshops/test-workshop'];
    yield 'workshop in English' => ['/en/workshops/test-workshop', 'Test workshop', '/fr/ateliers/atelier-test'];
    yield 'chefs' => ['/fr/chefs', 'Chefs', '/en/chefs'];
    yield 'magazine' => ['/fr/magazine', 'Magazine', '/en/magazine'];
    yield 'article' => ['/fr/magazine/article-test', 'Article test', '/en/magazine/test-article'];
    yield 'article in English' => ['/en/magazine/test-article', 'Test article', '/fr/magazine/article-test'];
  }

  /**
   * testAPage
   *
   * @param string $url
   * @param string $title
   * @param string $other
   *
   * @return void
   */
  #[DataProvider('pageProvider')]
  public function testAPage(string $url, string $title, string $other): void
  {
    $page = $this->client->request('GET', $url);
    self::assertResponseIsSuccessful($url);
    self::assertCount(1, $page->filter('h1'));
    self::assertSame($title, trim($page->filter('h1')->text()));
    self::assertSame($other, $page->filter('#site-languages a')->attr('href'));
    self::assertNoRawTranslation($page);

    // The policy of the site blocks the inline styles, and the scripts without nonce
    self::assertResponseHasHeader('Content-Security-Policy');
    self::assertCount(0, $page->filter('[style], [onclick], style:not([nonce]), script:not([nonce]):not([src])'));
    foreach ($page->filter('img')->extract(['alt', 'src']) as [, $source])
    {
      self::assertNotSame('', $source);
    }
  }

  /**
   * testARecipeWithoutTranslation
   * It is not in the list of the other language, whose link goes to the homepage.
   *
   * @return void
   */
  public function testARecipeWithoutTranslation(): void
  {
    $this->persist(new Recipe()->setCurrentLanguage('fr')->setTitle('Soupe du jour')->setIsPublished(true)->setPosition(10));
    $this->entityManager()->clear();
    self::assertSame('/en', $this->client->request('GET', '/fr/recettes/soupe-du-jour')->filter('#site-languages a')->attr('href'));
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Soupe du jour', $this->client->request('GET', '/fr/recettes')->filter('#recipe-results')->text());
    self::assertStringNotContainsString('Soupe du jour', $this->client->request('GET', '/en/recipes')->filter('#recipe-results')->text());
    $this->assertStatus(404, '/en/recipes/soupe-du-jour');
  }

  /**
   * testTheSectionOfTheMenuIsMarked
   *
   * @return void
   */
  public function testTheSectionOfTheMenuIsMarked(): void
  {
    foreach (['/fr/recettes' => 'page', '/fr/recettes/tarte-test' => 'true', '/fr/chefs' => null] as $url => $current)
    {
      self::assertSame($current, $this->client->request('GET', $url)->filter('#site-menu a')->attr('aria-current'), $url);
    }
  }

  /**
   * testAMissingPageHasTheTemplateOfTheSite
   *
   * @return void
   */
  public function testAMissingPageHasTheTemplateOfTheSite(): void
  {
    $this->assertStatus(404, '/fr/inconnue');
    self::assertSelectorTextSame('h1', 'Cette page a brûlé');
    self::assertSelectorExists('#site-menu');
    $this->assertStatus(404, '/en/nothing');
    self::assertSelectorTextSame('h1', 'This page got burnt');
  }

  /**
   * testARecipe
   * Its quantities can be read without script, and its next workshop is shown.
   *
   * @return void
   */
  public function testARecipe(): void
  {
    $page = $this->client->request('GET', '/fr/recettes/tarte-test');
    self::assertSame('1,5', trim($page->filter('[data-quantity]')->text()));
    self::assertSame('1.5', $page->filter('[data-quantity]')->attr('data-quantity'));
    self::assertSelectorTextContains('[data-servings]', 'une pincée');
    self::assertSelectorTextContains('main', 'Il reste 2 places.');
    self::assertSelectorExists('a[href="/fr/ateliers/atelier-test"]');

    $data = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, 512, \JSON_THROW_ON_ERROR)['@graph'];
    self::assertSame('Recipe', $data[0]['@type']);
    self::assertSame('PT70M', $data[0]['totalTime']);
    self::assertSame(['1.5 kg Pommes', 'une pincée Sel'], $data[0]['recipeIngredient']);
  }

  /**
   * testTheTextsAreEscaped
   *
   * @return void
   */
  public function testTheTextsAreEscaped(): void
  {
    $recipe = $this->content(Recipe::class, 'test-tart')->setCurrentLanguage('fr')->setTitle('<b>Tarte</b>')->setContent('<script>alert(1)</script>');
    $this->persist($recipe);
    foreach (['/fr', '/fr/recettes', '/fr/recettes/tarte-test'] as $url)
    {
      $page = $this->client->request('GET', $url);
      self::assertStringContainsString('<b>Tarte</b>', $page->filter('main')->text());
      self::assertCount(0, $page->filter('main b, main script:not([src])'));
    }
  }

  /**
   * testAPageSavedWithoutChangeKeepsItsBlocks
   * The contents of the blocks are saved as the lists of the back office have them: with another key, the first save would remove them,
   * and the image of the homepage with them.
   *
   * @param string $language
   *
   * @return void
   */
  #[TestWith(['fr'])]
  #[TestWith(['en'])]
  public function testAPageSavedWithoutChangeKeepsItsBlocks(string $language): void
  {
    $this->login();
    $values = fn (): array => array_column($this->entityManager()->createQuery('SELECT value.id, value.data, value.content, value.linkEntityKey FROM '.ComponentValue::class.' value ORDER BY value.id')->getArrayResult(), null, 'id');
    $before = $values();
    $page = $this->entityManager()->getRepository(Page::class)->findOneBy(['keyname' => 'homepage']) ?? self::fail('No homepage.');
    $form = $this->client->request('GET', "/austral-admin/pages-manage/demo/{$page->getId()}/edit/{$language}")->filter('[name="form[name]"]')->closest('form')?->form() ?? self::fail('No form.');
    $this->client->submit($form);
    self::assertResponseRedirects();
    $this->entityManager()->clear();
    self::assertEquals($before, $values());
  }
}
