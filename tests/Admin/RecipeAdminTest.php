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

use App\Admin\RecipeAdmin;
use App\Entity\Category;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\Tag;
use App\Enum\RecipeLevel;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The recipes in the administration: creation, translation, copy and changes from the list.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(RecipeAdmin::class)]
final class RecipeAdminTest extends AdminTestCase
{
  /**
   * {@inheritDoc}
   */
  protected function setUp(): void
  {
    parent::setUp();
    $this->login();
  }

  /**
   * testARecipeIsCreated
   *
   * @return void
   */
  public function testARecipeIsCreated(): void
  {
    $this->createRecipe();
    $category = $this->entityManager()->getRepository(Category::class)->findOneBy([]) ?? self::fail();
    $form = $this->client->request('GET', '/austral-admin/cooking/recipes/new/fr')->filter('form[name="form"]')->form();
    $values = $form->getPhpValues();
    $values['form'] = array_replace($values['form'], [
      'title' => 'Crêpes',
      'content' => 'Mélanger, puis laisser reposer.',
      'servings' => '6',
      'level' => RecipeLevel::Hard->value,
      'category' => $category->getId(),
      'isPublished' => '1',
      'ingredients' => [
        ['position' => '2', 'name' => 'Œufs', 'quantity' => '3', 'unit' => ''],
        ['position' => '1', 'name' => 'Farine', 'quantity' => '250.5', 'unit' => 'g'],
      ],
    ]);
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseRedirects();

    $this->entityManager()->clear();
    $recipe = $this->entityManager()->getRepository(Recipe::class)->findOneBy(['level' => RecipeLevel::Hard]) ?? self::fail('The recipe is not saved.');
    $recipe->setCurrentLanguage('fr');
    self::assertSame(['fr'], $recipe->getLanguages());
    self::assertSame('Crêpes', $recipe->getTitle());
    self::assertSame('Mélanger, puis laisser reposer.', $recipe->getContent());
    self::assertSame(6, $recipe->getServings());
    self::assertSame($category->getId(), $recipe->getCategory()?->getId());
    self::assertTrue($recipe->getIsPublished());
    self::assertSame(2, $recipe->getPosition(), 'A new recipe comes last.');
    self::assertSame(['Farine', 'Œufs'], array_map(strval(...), $recipe->getIngredients()->toArray()));
    self::assertEquals(250.5, $recipe->getIngredients()->first()->getQuantity());

    self::assertNoRawTranslation($this->client->followRedirect());
    self::assertResponseIsSuccessful();
  }

  /**
   * testAnIngredientSentWithoutPosition
   * As when the script of the sortable list has not run.
   *
   * @return void
   */
  public function testAnIngredientSentWithoutPosition(): void
  {
    $form = $this->client->request('GET', '/austral-admin/cooking/recipes/new/fr')->filter('form[name="form"]')->form();
    $values = $form->getPhpValues();
    $values['form'] = array_replace($values['form'], ['title' => 'Crêpes', 'ingredients' => [['position' => '', 'name' => 'Farine', 'quantity' => '', 'unit' => '']]]);
    $this->client->request('POST', $form->getUri(), $values);

    self::assertResponseRedirects();
    self::assertSame(1, $this->entityManager()->getRepository(RecipeIngredient::class)->count([]));
  }

  /**
   * testThePositionOfAnIngredientIsBounded
   *
   * @return void
   */
  public function testThePositionOfAnIngredientIsBounded(): void
  {
    $form = $this->client->request('GET', '/austral-admin/cooking/recipes/new/fr')->filter('form[name="form"]')->form();
    $values = $form->getPhpValues();
    $values['form'] = array_replace($values['form'], ['title' => 'Crêpes', 'ingredients' => [
      ['position' => '99999999999', 'name' => 'Farine', 'quantity' => '', 'unit' => ''],
      ['position' => '-3', 'name' => 'Lait', 'quantity' => '', 'unit' => ''],
    ]]);
    $this->client->request('POST', $form->getUri(), $values);

    self::assertResponseRedirects();
    self::assertSame([10000, 10001], array_map(static fn (RecipeIngredient $ingredient): int => $ingredient->getPosition(), $this->entityManager()->getRepository(RecipeIngredient::class)->findBy([], ['position' => 'ASC'])));
  }

  /**
   * testTheTagsAreSortedInTheLanguage
   *
   * @return void
   */
  public function testTheTagsAreSortedInTheLanguage(): void
  {
    foreach ([['Abricot', 'Zest'], ['Zeste', 'Apricot']] as [$french, $english])
    {
      $tag = new Tag()->setCurrentLanguage('fr')->setName($french)->setCurrentLanguage('en');
      $tag->createNewTranslateByLanguage();
      $this->persist($tag->setName($english));
    }
    $this->entityManager()->clear();
    foreach (['fr' => ['Abricot', 'Zeste'], 'en' => ['Apricot', 'Zest']] as $language => $names)
    {
      foreach (["/austral-admin/cooking/tags/{$language}" => 'tbody', "/austral-admin/cooking/recipes/new/{$language}" => 'select[name="form[tags][]"]'] as $url => $selector)
      {
        self::assertMatchesRegularExpression("/{$names[0]}.*{$names[1]}/s", $this->client->request('GET', $url)->filter($selector)->text(), $url);
      }
    }
  }

  /**
   * testARecipeWithoutTitleIsRefused
   *
   * @return void
   */
  public function testARecipeWithoutTitleIsRefused(): void
  {
    $form = $this->client->request('GET', '/austral-admin/cooking/recipes/new/fr')->filter('form[name="form"]')->form();
    $this->client->submit($form, ['form[title]' => '']);

    self::assertResponseStatusCodeSame(422);
    self::assertSame(0, $this->entityManager()->getRepository(Recipe::class)->count([]));
  }

  /**
   * testATranslationIsCreatedFromTheFirstLanguage
   *
   * @return void
   */
  public function testATranslationIsCreatedFromTheFirstLanguage(): void
  {
    $recipe = $this->persist(new Recipe()->setCurrentLanguage('fr')->setTitle('Crêpes')->addIngredient(new RecipeIngredient()->setName('Farine')->setPosition(1)));
    $url = "/austral-admin/cooking/recipes/{$recipe->getId()}";
    $token = $this->client->request('GET', "{$url}/edit/en")->filter('meta[name="austral-admin-csrf-token"]')->attr('content');
    self::assertResponseIsSuccessful();
    $this->client->request('POST', "{$url}/translate/en", ['_token' => $token]);
    self::assertResponseRedirects("{$url}/edit/en");
    $this->client->submit($this->client->followRedirect()->filter('form[name="form"]')->form(), ['form[title]' => 'Pancakes', 'form[ingredients][0][name]' => 'Flour']);
    self::assertResponseRedirects();

    foreach (['fr' => ['Crêpes', 'Farine'], 'en' => ['Pancakes', 'Flour']] as $language => [$title, $ingredient])
    {
      $recipe = $this->reload($recipe)->setCurrentLanguage($language);
      self::assertSame($title, $recipe->getTitle());
      self::assertSame([$ingredient], array_map(strval(...), $recipe->getIngredients()->toArray()));
    }
  }

  /**
   * testARecipeIsDuplicated
   *
   * @return void
   */
  public function testARecipeIsDuplicated(): void
  {
    $url = "/austral-admin/cooking/recipes/{$this->createRecipe()->getId()}";
    $this->client->submit($this->client->request('GET', "{$url}/edit/fr")->filter('#austral-admin-action-duplicate')->form());
    self::assertResponseRedirects();

    self::assertSame(2, $this->entityManager()->getRepository(Recipe::class)->count([]));
    self::assertSame(6, $this->entityManager()->getRepository(RecipeIngredient::class)->count([]));
    $this->client->followRedirect();
    self::assertInputValueSame('form[title]', 'Tarte aux pommes');
  }

  /**
   * testTheListChangesTheRecipes
   * One recipe from its line, then the selection.
   *
   * @return void
   */
  public function testTheListChangesTheRecipes(): void
  {
    $list = '/austral-admin/cooking/recipes';
    $recipes = [$this->createRecipe(), $this->createRecipe()];
    $this->post($list, "{$list}/{$recipes[0]->getId()}/toggle/level?value=hard");
    self::assertResponseIsSuccessful();
    self::assertSame(RecipeLevel::Hard, $this->reload($recipes[0])->getLevel());
    self::assertSame(RecipeLevel::Easy, $this->reload($recipes[1])->getLevel());

    $ids = array_map(static fn (Recipe $recipe): string => $recipe->getId(), $recipes);
    $data = $this->post($list, "{$list}/batch", ['action' => 'change.isPublished', 'value' => '1', 'ids' => $ids]);
    self::assertResponseIsSuccessful();
    self::assertSame(2, $data['count']);
    foreach ($recipes as $recipe)
    {
      self::assertTrue($this->reload($recipe)->getIsPublished());
    }
  }

  /**
   * testTheFiltersOfTheList
   *
   * @return void
   */
  public function testTheFiltersOfTheList(): void
  {
    $this->createRecipe();
    $form = $this->client->request('GET', '/austral-admin/cooking/recipes')->filter('form[method="get"]')->form();
    $field = array_values(array_filter(array_keys($form->all()), static fn (string $name): bool => str_contains($name, 'search')))[0] ?? self::fail('The list has no search.');
    foreach (['pommes' => true, 'chocolat' => false] as $search => $found)
    {
      $this->client->submit($form, [$field => $search]);
      self::assertResponseIsSuccessful();
      self::assertSame($found, str_contains((string) $this->client->getResponse()->getContent(), 'Tarte aux pommes'));
    }
  }
}
