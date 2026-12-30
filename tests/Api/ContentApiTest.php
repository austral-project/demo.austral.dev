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

namespace App\Tests\Api;

use App\Api\AbstractContentResource;
use App\Api\ArticlesResource;
use App\Api\BlockDataExtension;
use App\Api\CategoriesResource;
use App\Api\ChefsResource;
use App\Api\ContentNormalizer;
use App\Api\RecipesResource;
use App\Api\WorkshopsResource;
use App\Entity\Austral\ContentBlockBundle\EditorComponent;
use App\Entity\Chef;
use App\Entity\Recipe;
use App\Entity\Workshop;
use App\Tests\Website\WebsiteTestCase;
use App\Website\ComponentInstaller;
use App\Website\ContentId;
use Austral\ApiBundle\Security\ApiTokenIssuer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The contents of the site in the API: what is given, and what is not.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(AbstractContentResource::class)]
#[CoversClass(ArticlesResource::class)]
#[CoversClass(BlockDataExtension::class)]
#[CoversClass(CategoriesResource::class)]
#[CoversClass(ChefsResource::class)]
#[CoversClass(ComponentInstaller::class)]
#[CoversClass(ContentNormalizer::class)]
#[CoversClass(RecipesResource::class)]
#[CoversClass(WorkshopsResource::class)]
final class ContentApiTest extends WebsiteTestCase
{
  /**
   * testEverythingNeedsAToken
   *
   * @return void
   */
  public function testEverythingNeedsAToken(): void
  {
    foreach (['recipes', 'articles', 'workshops', 'chefs', 'categories'] as $name)
    {
      $this->assertStatus(401, "/api/v1/{$name}");
    }
  }

  /**
   * filterProvider
   *
   * @return iterable<string, array{string, list<string>}> parameters, titles
   */
  public static function filterProvider(): iterable
  {
    yield 'without filter, no draft' => ['language=fr', ['Tarte test', 'Ragoût test']];
    yield 'in English' => ['language=en', ['Test tart', 'Test stew']];
    yield 'a title' => ['language=fr&search=TARTE', ['Tarte test']];
    yield 'the characters of LIKE' => ['language=fr&search=%25', []];
    yield 'a level' => ['language=fr&level=hard', ['Ragoût test']];
    yield 'an unknown level' => ['language=fr&level=x', []];
    yield 'an unknown category' => ['language=fr&category=x', []];
  }

  /**
   * testTheRecipes
   *
   * @param string       $query
   * @param list<string> $titles
   *
   * @return void
   */
  #[DataProvider('filterProvider')]
  public function testTheRecipes(string $query, array $titles): void
  {
    self::assertSame($titles, array_column($this->api("recipes?{$query}"), 'title'));
  }

  /**
   * testTheCategoriesFilterTheRecipes
   *
   * @return void
   */
  public function testTheCategoriesFilterTheRecipes(): void
  {
    $categories = $this->api('categories?language=fr');
    self::assertCount(2, $categories);
    foreach ($categories as $category)
    {
      $recipes = $this->api("recipes?language=fr&category={$category['id']}");
      self::assertCount(1, $recipes);
      self::assertSame($category, $recipes[0]['category']);
    }
  }

  /**
   * testARecipe
   *
   * @return void
   */
  public function testARecipe(): void
  {
    $recipe = $this->api('recipes/'.ContentId::of('Recipe', 'test-tart').'?language=en');
    self::assertSame('Test tart', $recipe['title']);
    self::assertSame('en', $recipe['language']);
    self::assertSame("Cut.\nBake.", $recipe['content']);
    self::assertSame([['name' => 'Apples', 'quantity' => 1.5, 'unit' => 'kg'], ['name' => 'Salt', 'quantity' => null, 'unit' => 'a pinch']], $recipe['ingredients']);
    self::assertCount(1, $recipe['tags']);
    self::assertSame($this->api('categories?language=en')[0], $recipe['category']);
    self::assertSame('The tart', $recipe['image']['alt']);
    self::assertStringContainsString('/en/', $recipe['url']);
    self::assertArrayHasKey('title', $recipe['seo']);
    self::assertArrayNotHasKey('document', $recipe);
  }

  /**
   * testADraftNeedsThePreview
   *
   * @return void
   */
  public function testADraftNeedsThePreview(): void
  {
    $path = 'recipes/'.ContentId::of('Recipe', 'test-draft').'?language=fr';
    $this->api($path, status: 404);
    self::assertSame('draft', $this->api($path, true)['status']);
    self::assertContains('Brouillon test', array_column($this->api('recipes?language=fr', true), 'title'));
    $this->api('recipes/unknown', status: 404);
  }

  /**
   * testAWorkshopWithoutTheBookings
   *
   * @return void
   */
  public function testAWorkshopWithoutTheBookings(): void
  {
    $this->persist($this->content(Recipe::class, 'test-stew')->setIsPublished(false));
    $id = $this->api('workshops?language=fr')[0]['id'];
    $workshop = $this->api("workshops/{$id}?language=fr");
    self::assertSame(['Tarte test'], array_column($workshop['recipes'], 'title'));
    self::assertNotEmpty($workshop['sessions']);
    self::assertSame(['id', 'startAt', 'endAt', 'capacity', 'seatsLeft'], array_keys($workshop['sessions'][0]));
    self::assertStringNotContainsStringIgnoringCase('booking', (string) json_encode($workshop['sessions']));

    $this->persist($this->content(Workshop::class, 'test-workshop')->setIsPublished(false));
    self::assertSame([], $this->api('workshops?language=fr'));
  }

  /**
   * testAChefNotPublishedIsNowhere
   *
   * @return void
   */
  public function testAChefNotPublishedIsNowhere(): void
  {
    $chef = $this->api('chefs?language=fr')[0];
    self::assertArrayHasKey('biography', $this->api("chefs/{$chef['id']}?language=fr"));
    self::assertSame($chef['name'], $this->api('recipes?language=fr')[0]['chef']['name']);

    $this->persist($this->content(Chef::class, 'paul')->setIsPublished(false));
    $this->api("chefs/{$chef['id']}?language=fr", status: 404);
    self::assertNull($this->api('recipes?language=fr')[0]['chef']);
  }

  /**
   * testTheBlocks
   * Those of the articles and of the pages, with the contents that their data providers give.
   *
   * @return void
   */
  public function testTheBlocks(): void
  {
    $article = $this->api('articles/'.ContentId::of('Article', 'test-article').'?language=fr');
    self::assertContains('site-quote', array_column($article['blocks']['master'], 'keyname'));

    foreach (['fr' => 'Tarte test', 'en' => 'Test tart'] as $language => $title)
    {
      $data = [];
      foreach ($this->api("pages?language={$language}") as $page)
      {
        foreach ($this->api("pages/{$page['id']}?language={$language}")['blocks']['master'] ?? [] as $block)
        {
          $data = array_merge_recursive($data, $block['data']);
        }
      }
      self::assertContains($title, array_column($data['recipes'] ?? [], 'title'));
      self::assertStringNotContainsString('{}', (string) $this->client->getResponse()->getContent());
    }
  }

  /**
   * testAComponentInstalledBeforeTheApi
   *
   * @return void
   */
  public function testAComponentInstalledBeforeTheApi(): void
  {
    $component = $this->entityManager()->getRepository(EditorComponent::class)->findOneBy(['keyname' => 'site-quote']) ?? self::fail('No component.');
    self::assertTrue($component->getTemplates()['api'] ?? null);
    $this->persist($component->setTemplate('api', null)->setTemplate('web', 'website/changed.html.twig'));

    $this->install();
    $component = $this->entityManager()->getRepository(EditorComponent::class)->findOneBy(['keyname' => 'site-quote']);
    self::assertSame('website/changed.html.twig', $component?->getTemplate('web'));
    self::assertTrue($component->getTemplates()['api'] ?? null);
  }

  /**
   * testTheDescription
   *
   * @return void
   */
  public function testTheDescription(): void
  {
    $this->client->request('GET', '/api/v1/openapi.json', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token(false)]);
    self::assertResponseIsSuccessful();
    $description = json_decode((string) $this->client->getResponse()->getContent(), true);
    foreach (['/recipes', '/recipes/{id}', '/articles', '/workshops', '/chefs', '/categories'] as $path)
    {
      self::assertNotEmpty(array_filter(array_keys($description['paths']), static fn (string $name): bool => str_ends_with($name, $path)), $path);
    }
  }

  /**
   * api
   *
   * @param string $path
   * @param bool   $isPreview
   * @param int    $status
   *
   * @return array<mixed> the data
   */
  private function api(string $path, bool $isPreview = false, int $status = 200): array
  {
    $this->client->request('GET', "/api/v1/{$path}", server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($isPreview)]);
    self::assertResponseStatusCodeSame($status, $path);

    return json_decode((string) $this->client->getResponse()->getContent(), true)['data'] ?? [];
  }

  /**
   * token
   *
   * @param bool $isPreview
   *
   * @return string
   */
  private function token(bool $isPreview): string
  {
    return self::getContainer()->get(ApiTokenIssuer::class)->issue('Test', 1, $isPreview)->token;
  }
}
