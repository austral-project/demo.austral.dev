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

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Enum\RecipeLevel;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Recipe Repository.
 *
 * @extends EntityRepository<Recipe>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RecipeRepository extends EntityRepository
{
  /**
   * selectPublished
   * The recipes published that have a translation in the language, by position.
   *
   * @param string           $language
   * @param string           $search     in the title or in the ingredients
   * @param Category|null    $category
   * @param RecipeLevel|null $level
   * @param bool             $isFeatured the featured ones only
   * @param int|null         $limit
   *
   * @return list<Recipe>
   */
  public function selectPublished(string $language, string $search = '', ?Category $category = null, ?RecipeLevel $level = null, bool $isFeatured = false, ?int $limit = null): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->innerJoin('root.translates', 'translate', 'WITH', 'translate.language = :language')
      ->where('root.isPublished = true')
      ->setParameter('language', $language)
      ->orderBy('root.position', 'ASC')
      ->setMaxResults($limit);
    if ('' !== $search)
    {
      $queryBuilder->andWhere(\sprintf("LOWER(translate.title) LIKE :search ESCAPE '!' OR EXISTS (SELECT ingredient.id FROM %s ingredient WHERE ingredient.translate = translate AND LOWER(ingredient.name) LIKE :search ESCAPE '!')", RecipeIngredient::class))
        ->setParameter('search', '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%');
    }
    if (null !== $category)
    {
      $queryBuilder->andWhere('root.category = :category')->setParameter('category', $category);
    }
    if (null !== $level)
    {
      $queryBuilder->andWhere('root.level = :level')->setParameter('level', $level);
    }
    if ($isFeatured)
    {
      $queryBuilder->andWhere('root.isFeatured = true');
    }

    return $this->withRelations($queryBuilder->getQuery()->getResult());
  }

  /**
   * selectChosen
   * Recipes in the order of their ids, without those that are not published or have no translation in the language.
   *
   * @param string       $language
   * @param list<string> $ids
   *
   * @return list<Recipe>
   */
  public function selectChosen(string $language, array $ids): array
  {
    if ([] === $ids)
    {
      return [];
    }
    $recipes = $this->createQueryBuilder('root', 'root.id')
      ->innerJoin('root.translates', 'translate', 'WITH', 'translate.language = :language')
      ->where('root.isPublished = true')
      ->andWhere('root.id IN (:ids)')
      ->setParameter('language', $language)
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();

    return $this->withRelations(array_values(array_intersect_key(array_replace(array_flip($ids), $recipes), $recipes)));
  }

  /**
   * loadTags
   * The tags of a recipe with their names, in one query.
   *
   * @param Recipe $recipe
   *
   * @return void
   */
  public function loadTags(Recipe $recipe): void
  {
    $this->createQueryBuilder('root')
      ->leftJoin('root.tags', 'tags')->addSelect('tags')
      ->leftJoin('tags.translates', 'tagTranslates')->addSelect('tagTranslates')
      ->where('root = :recipe')
      ->setParameter('recipe', $recipe)
      ->getQuery()
      ->getResult();
  }

  /**
   * withRelations
   * Loads what the lists show in one more query: with the limit, a join on the translations would cut the list.
   *
   * @param list<Recipe> $recipes
   *
   * @return list<Recipe>
   */
  private function withRelations(array $recipes): array
  {
    if ([] !== $recipes)
    {
      $this->createQueryBuilder('root')
        ->leftJoin('root.translates', 'translates')->addSelect('translates')
        ->leftJoin('root.category', 'category')->addSelect('category')
        ->leftJoin('category.translates', 'categoryTranslates')->addSelect('categoryTranslates')
        ->where('root IN (:recipes)')
        ->setParameter('recipes', $recipes)
        ->getQuery()
        ->getResult();
    }

    return $recipes;
  }
}
