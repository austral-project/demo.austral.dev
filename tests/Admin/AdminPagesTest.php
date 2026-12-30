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

namespace App\Tests\Admin;

use App\Admin\ArticleAdmin;
use App\Admin\BookingAdmin;
use App\Admin\CategoryAdmin;
use App\Admin\ChefAdmin;
use App\Admin\RecipeAdmin;
use App\Admin\TagAdmin;
use App\Admin\WorkshopAdmin;
use App\Admin\WorkshopSessionAdmin;
use App\Entity\Article;
use App\Entity\Chef;
use App\Entity\Tag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every list and every form of the administration, in the two languages of the interface.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(ArticleAdmin::class)]
#[CoversClass(BookingAdmin::class)]
#[CoversClass(CategoryAdmin::class)]
#[CoversClass(ChefAdmin::class)]
#[CoversClass(RecipeAdmin::class)]
#[CoversClass(TagAdmin::class)]
#[CoversClass(WorkshopAdmin::class)]
#[CoversClass(WorkshopSessionAdmin::class)]
final class AdminPagesTest extends AdminTestCase
{
  /**
   * moduleProvider
   *
   * @return iterable<string, array{string, string, string}> path of the module, language of the interface, its name in it
   */
  public static function moduleProvider(): iterable
  {
    $modules = [
      'cooking/recipes' => ['Recettes', 'Recipes'],
      'cooking/categories' => ['Catégories', 'Categories'],
      'cooking/tags' => ['Étiquettes', 'Tags'],
      'cooking/chefs' => ['Chefs', 'Chefs'],
      'workshops/workshops' => ['Ateliers', 'Workshops'],
      'workshops/sessions' => ['Sessions', 'Sessions'],
      'workshops/bookings' => ['Réservations', 'Bookings'],
      'magazine/articles' => ['Articles', 'Articles'],
    ];
    foreach ($modules as $module => [$french, $english])
    {
      yield "{$module} fr" => [$module, 'fr', $french];
      yield "{$module} en" => [$module, 'en', $english];
    }
  }

  /**
   * testThePagesOfAModule
   * The list, empty then with entities, and the form of creation in each language of the content.
   *
   * @param string $module
   * @param string $language
   * @param string $name
   *
   * @return void
   */
  #[DataProvider('moduleProvider')]
  public function testThePagesOfAModule(string $module, string $language, string $name): void
  {
    $this->login($language);
    $this->assertPage("/austral-admin/{$module}", $language, $name);

    $this->createRecipe();
    $this->createBooking($this->createSession());
    $this->persist(new Tag()->setCurrentLanguage('fr')->setName('Rapide'));
    $this->persist(new Chef()->setName('Camille'));
    $this->persist(new Article()->setCurrentLanguage('fr')->setTitle('Le marché'));
    $this->assertPage("/austral-admin/{$module}", $language, $name);
    self::assertSelectorExists('a[href*="/edit"]', 'The list has a line.');

    foreach (['fr', 'en'] as $content)
    {
      $this->assertPage("/austral-admin/{$module}/new/{$content}", $language, $name);
    }
  }

  /**
   * testThePagesOfTheMenu
   *
   * @return void
   */
  public function testThePagesOfTheMenu(): void
  {
    $this->login();
    foreach (['' => "La Table d'Austral", 'cooking' => 'Cuisine', 'workshops' => 'Ateliers', 'magazine' => 'Magazine'] as $path => $name)
    {
      $this->client->followRedirects();
      $this->assertPage("/austral-admin/{$path}", 'fr', $name);
    }
  }

  /**
   * testAnonymousIsSentToTheLogin
   *
   * @return void
   */
  public function testAnonymousIsSentToTheLogin(): void
  {
    $this->client->request('GET', '/austral-admin/cooking/recipes');

    self::assertResponseRedirects('http://localhost/austral-admin/login');
  }

  /**
   * assertPage
   *
   * @param string $url
   * @param string $language
   * @param string $name
   *
   * @return void
   */
  private function assertPage(string $url, string $language, string $name): void
  {
    $page = $this->client->request('GET', $url);
    self::assertResponseIsSuccessful($url);
    self::assertSame($language, $page->filter('html')->attr('lang'));
    self::assertStringContainsString($name, $page->filter('body')->text());
    self::assertNoRawTranslation($page);
  }
}
