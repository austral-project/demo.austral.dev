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

namespace App\Website;

use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Chef;
use App\Entity\Recipe;
use App\Entity\Workshop;
use App\Entity\WorkshopSession;
use App\Repository\ArticleRepository;
use App\Repository\CategoryRepository;
use App\Repository\ChefRepository;
use App\Repository\RecipeRepository;
use App\Repository\WorkshopRepository;
use App\Repository\WorkshopSessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Catalog.
 *
 * What the site shows in a language: the objects published, with what their lists need.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Catalog
{
  /**
   * Catalog constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param ClockInterface         $clock
   */
  public function __construct(
    private EntityManagerInterface $entityManager,
    private ClockInterface $clock,
  ) {
  }

  /**
   * recipes
   *
   * @param string         $language
   * @param RecipeCriteria $criteria
   *
   * @return list<Recipe>
   */
  public function recipes(string $language, RecipeCriteria $criteria = new RecipeCriteria()): array
  {
    return $this->recipeRepository()->selectPublished($language, $criteria->search, $criteria->category, $criteria->level);
  }

  /**
   * featuredRecipes
   *
   * @param string $language
   * @param int    $limit
   *
   * @return list<Recipe>
   */
  public function featuredRecipes(string $language, int $limit): array
  {
    return $this->recipeRepository()->selectPublished($language, isFeatured: true, limit: $limit);
  }

  /**
   * chosenRecipes
   *
   * @param string       $language
   * @param list<string> $ids
   *
   * @return list<Recipe> in the order of the ids
   */
  public function chosenRecipes(string $language, array $ids): array
  {
    return $this->recipeRepository()->selectChosen($language, $ids);
  }

  /**
   * loadRecipe
   * What the page of a recipe shows.
   *
   * @param Recipe $recipe
   *
   * @return void
   */
  public function loadRecipe(Recipe $recipe): void
  {
    $this->recipeRepository()->loadTags($recipe);
  }

  /**
   * loadWorkshop
   * What the page of a workshop shows.
   *
   * @param Workshop $workshop
   *
   * @return void
   */
  public function loadWorkshop(Workshop $workshop): void
  {
    $repository = $this->entityManager->getRepository(Workshop::class);
    \assert($repository instanceof WorkshopRepository);
    $repository->loadSessions($workshop);
  }

  /**
   * categories
   *
   * @return list<Category> those of the recipes
   */
  public function categories(): array
  {
    $repository = $this->entityManager->getRepository(Category::class);
    \assert($repository instanceof CategoryRepository);

    return $repository->selectWithRecipes();
  }

  /**
   * chefs
   *
   * @return list<Chef>
   */
  public function chefs(): array
  {
    $repository = $this->entityManager->getRepository(Chef::class);
    \assert($repository instanceof ChefRepository);

    return $repository->selectPublished();
  }

  /**
   * articles
   *
   * @param string $language
   *
   * @return list<Article>
   */
  public function articles(string $language): array
  {
    $repository = $this->entityManager->getRepository(Article::class);
    \assert($repository instanceof ArticleRepository);

    return $repository->selectPublished($language);
  }

  /**
   * sessions
   * The next sessions, the full ones too.
   *
   * @param string      $language
   * @param Recipe|null $recipe   those of the workshops that make this recipe
   *
   * @return list<WorkshopSession>
   */
  public function sessions(string $language, ?Recipe $recipe = null): array
  {
    $repository = $this->entityManager->getRepository(WorkshopSession::class);
    \assert($repository instanceof WorkshopSessionRepository);

    return $repository->selectUpcoming($language, $this->clock->now(), $recipe);
  }

  /**
   * recipeRepository
   *
   * @return RecipeRepository
   */
  private function recipeRepository(): RecipeRepository
  {
    $repository = $this->entityManager->getRepository(Recipe::class);
    \assert($repository instanceof RecipeRepository);

    return $repository;
  }
}
