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

namespace App\Tests\Entity;

use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\RecipeTranslate;
use App\EntityManager\RecipeEntityManager;
use App\EventListener\RecipeDuplicateListener;
use App\Tests\Support\DatabaseTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A recipe in two languages, its ingredients in each of them, and its copy.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(Recipe::class)]
#[CoversClass(RecipeTranslate::class)]
#[CoversClass(RecipeDuplicateListener::class)]
final class RecipeTest extends KernelTestCase
{
  use DatabaseTrait;

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void
  {
    self::bootKernel();
    $this->createDatabase();
  }

  /**
   * testEachLanguageHasItsTextsAndItsIngredients
   *
   * @return void
   */
  public function testEachLanguageHasItsTextsAndItsIngredients(): void
  {
    $recipe = $this->reload($this->createRecipe());

    self::assertSame(['en', 'fr'], $recipe->getLanguages());
    self::assertSame('fr', $recipe->getTranslateReferent()?->getLanguage());
    $recipe->setCurrentLanguage('fr');
    self::assertSame('Tarte aux pommes', $recipe->getTitle());
    self::assertSame(['Pommes' => 1, 'Farine' => 2], $this->ingredients($recipe));
    $recipe->setCurrentLanguage('en');
    self::assertSame('Apple pie', $recipe->getTitle());
    self::assertSame(['Apples' => 1], $this->ingredients($recipe));
  }

  /**
   * testAnIngredientWithoutPositionComesLast
   *
   * @return void
   */
  public function testAnIngredientWithoutPositionComesLast(): void
  {
    $recipe = new Recipe()->setCurrentLanguage('fr')->setTitle('Crêpes');
    $recipe->addIngredient(new RecipeIngredient()->setName('Lait'));
    $recipe->addIngredient(new RecipeIngredient()->setName('Œufs'));

    self::assertSame(['Lait' => 1, 'Œufs' => 2], $this->ingredients($recipe));
  }

  /**
   * testTheIngredientsAreSortedByPosition
   *
   * @return void
   */
  public function testTheIngredientsAreSortedByPosition(): void
  {
    $recipe = $this->createRecipe()->setCurrentLanguage('fr');
    $recipe->addIngredient(new RecipeIngredient()->setName('Sucre'));
    $recipe->getIngredients()->first()->setPosition(9);
    $this->entityManager()->flush();
    self::assertSame(['Farine' => 2, 'Sucre' => 3, 'Pommes' => 9], $this->ingredients($this->reload($recipe)->setCurrentLanguage('fr')));
  }

  /**
   * testARemovedIngredientIsDeleted
   *
   * @return void
   */
  public function testARemovedIngredientIsDeleted(): void
  {
    $recipe = $this->createRecipe()->setCurrentLanguage('fr');
    $recipe->removeIngredient($recipe->getIngredients()->first());
    $this->entityManager()->flush();

    self::assertSame(['Farine' => 2], $this->ingredients($this->reload($recipe)->setCurrentLanguage('fr')));
    self::assertSame(2, $this->entityManager()->getRepository(RecipeIngredient::class)->count([]));
  }

  /**
   * testACopyHasItsOwnTranslationsAndIngredients
   *
   * @return void
   */
  public function testACopyHasItsOwnTranslationsAndIngredients(): void
  {
    $source = $this->reload($this->createRecipe());
    $recipes = self::getContainer()->get(RecipeEntityManager::class);
    $copy = $recipes->duplicate($source);
    self::assertInstanceOf(Recipe::class, $copy);
    $recipes->update($copy);
    self::assertNotSame($source->getId(), $copy->getId());

    $copy->setCurrentLanguage('fr')->getIngredients()->first()->setName('Poires');
    $this->entityManager()->flush();

    foreach ([[$copy, 'Poires'], [$source, 'Pommes']] as [$object, $name])
    {
      $recipe = $this->reload($object);
      self::assertSame(['en', 'fr'], $recipe->getLanguages());
      self::assertSame('Desserts', $recipe->getCategory()?->setCurrentLanguage('fr')->getName());
      self::assertSame([$name => 1, 'Farine' => 2], $this->ingredients($recipe->setCurrentLanguage('fr')));
      self::assertSame(['Apples' => 1], $this->ingredients($recipe->setCurrentLanguage('en')));
    }
    self::assertSame(6, $this->entityManager()->getRepository(RecipeIngredient::class)->count([]));
  }

  /**
   * ingredients
   *
   * @param Recipe $recipe
   *
   * @return array<string, int> positions by name, in the order of the recipe
   */
  private function ingredients(Recipe $recipe): array
  {
    $ingredients = [];
    foreach ($recipe->getIngredients() as $ingredient)
    {
      $ingredients[(string) $ingredient->getName()] = $ingredient->getPosition();
    }

    return $ingredients;
  }
}
