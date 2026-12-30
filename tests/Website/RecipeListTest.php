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

use App\ContentBlock\RecipeListProvider;
use App\Entity\Recipe;
use App\Website\Catalog;
use App\Website\RecipeCriteria;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The filters and the pages of the list of the recipes, in its address: they work without script.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(Catalog::class)]
#[CoversClass(RecipeCriteria::class)]
#[CoversClass(RecipeListProvider::class)]
final class RecipeListTest extends WebsiteTestCase
{
  /**
   * filterProvider
   *
   * @return iterable<string, array{string, list<string>}> parameters, titles
   */
  public static function filterProvider(): iterable
  {
    yield 'without filter, no draft' => ['', ['Tarte test', 'Ragoût test']];
    yield 'a title' => ['?search=TARTE', ['Tarte test']];
    yield 'an ingredient' => ['?search=carotte', ['Ragoût test']];
    yield 'an ingredient of a draft' => ['?search=pomme', ['Tarte test']];
    yield 'the characters of LIKE' => ['?search=%25', []];
    yield 'a category' => ['?category=desserts', ['Tarte test']];
    yield 'a level' => ['?level=hard', ['Ragoût test']];
    yield 'two filters' => ['?level=hard&category=desserts', []];
    yield 'unknown values' => ['?level=x&category=x&page=x', ['Tarte test', 'Ragoût test']];
    yield 'lists' => ['?level[]=x&category[]=x&search[]=x&page[]=x', ['Tarte test', 'Ragoût test']];
  }

  /**
   * testTheFilters
   *
   * @param string       $query
   * @param list<string> $titles
   *
   * @return void
   */
  #[DataProvider('filterProvider')]
  public function testTheFilters(string $query, array $titles): void
  {
    $page = $this->client->request('GET', "/fr/recettes{$query}");
    self::assertResponseIsSuccessful();
    self::assertSame($titles, $page->filter('#recipe-results li strong')->extract(['_text']));
    self::assertSame([] === $titles, str_contains($page->filter('#recipe-results')->text(), 'Rien ici.'));
  }

  /**
   * searchProvider
   *
   * @return iterable<string, array{string, list<string>}> text, titles
   */
  public static function searchProvider(): iterable
  {
    yield 'a percent sign' => ['0%', ['Chocolat 100% noir']];
    yield 'a percent sign is not a joker' => ['choco%noir', []];
    yield 'an underscore' => ['_', ['Pain_maison']];
    yield 'an underscore is not a joker' => ['t_rte', []];
    yield 'the escape character' => ['vite !', ["Gigot d'agneau vite !"]];
    yield 'an apostrophe' => ["d'agneau", ["Gigot d'agneau vite !"]];
    yield 'an injection' => ["' OR 1=1 --", []];
    yield 'a tag' => ['"><b>', []];
    yield 'an invalid text' => ["\xFF", []];
  }

  /**
   * testTheCharactersOfTheSearch
   *
   * @param string       $search
   * @param list<string> $titles
   *
   * @return void
   */
  #[DataProvider('searchProvider')]
  public function testTheCharactersOfTheSearch(string $search, array $titles): void
  {
    foreach (['Chocolat 100% noir', 'Pain_maison', "Gigot d'agneau vite !"] as $index => $title)
    {
      $this->entityManager()->persist(new Recipe()->setCurrentLanguage('fr')->setTitle($title)->setIsPublished(true)->setPosition(10 + $index));
    }
    $this->entityManager()->flush();
    $page = $this->client->request('GET', '/fr/recettes?'.http_build_query(['search' => $search]));
    self::assertResponseIsSuccessful();
    self::assertSame($titles, $page->filter('#recipe-results li strong')->extract(['_text']));
    self::assertCount(0, $page->filter('main b'));
  }

  /**
   * testThePageIsANumber
   * Another value is the first page; after the last one, the list is whole.
   *
   * @return void
   */
  public function testThePageIsANumber(): void
  {
    for ($index = 1; $index <= 13; ++$index)
    {
      $this->entityManager()->persist(new Recipe()->setCurrentLanguage('fr')->setTitle("Soupe {$index}")->setIsPublished(true)->setPosition(10 + $index));
    }
    $this->entityManager()->flush();
    foreach (['0' => 12, '-1' => 12, '1.5' => 12, 'x' => 12, '2' => 13, '999' => 13, '768614336404564651' => 13, '99999999999999999999' => 13] as $number => $count)
    {
      $page = $this->client->request('GET', "/fr/recettes?search=soupe&page={$number}");
      self::assertResponseIsSuccessful((string) $number);
      self::assertCount($count, $page->filter('#recipe-results li'), (string) $number);
    }
  }

  /**
   * testTheFiltersAreKept
   *
   * @return void
   */
  public function testTheFiltersAreKept(): void
  {
    $page = $this->client->request('GET', '/fr/recettes?search=tarte&category=desserts&page=2');
    self::assertSame('tarte', $page->filter('input[name="search"]')->attr('value'));
    self::assertSame('desserts', $page->filter('input[name="category"]')->attr('value'));
    self::assertSame(['Desserts', 'Tous'], $page->filter('#recipe-filters a[aria-current]')->extract(['_text']));
    self::assertSame('/fr/recettes?search=tarte&category=desserts&level=easy', $page->filter('[data-filter="level-2"]')->attr('href'));
    $this->client->submit($page->filter('[data-recipe-search]')->form(), ['search' => 'ragoût']);
    self::assertSelectorTextContains('#recipe-results', 'Rien ici.');
  }

  /**
   * testThePages
   * Twelve recipes, then the link adds the next ones, with the filters.
   *
   * @return void
   */
  public function testThePages(): void
  {
    for ($index = 1; $index <= 14; ++$index)
    {
      $this->entityManager()->persist(new Recipe()->setCurrentLanguage('fr')->setTitle("Soupe {$index}")->setIsPublished(true)->setPosition(10 + $index));
    }
    $this->entityManager()->flush();
    $page = $this->client->request('GET', '/fr/recettes?search=soupe');
    self::assertCount(12, $page->filter('#recipe-results li'));
    self::assertSelectorTextContains('[role="status"]', '14 recettes');
    $link = $page->filter('[data-recipe-more]');
    self::assertSame('/fr/recettes?search=soupe&page=2', $link->attr('href'));

    $page = $this->client->request('GET', (string) $link->attr('href'));
    self::assertCount(14, $page->filter('#recipe-results li'));
    self::assertCount(0, $page->filter('[data-recipe-more]'));
  }
}
