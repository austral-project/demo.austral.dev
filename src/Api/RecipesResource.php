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

namespace App\Api;

use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\Tag;
use App\Enum\RecipeLevel;
use Austral\ApiBundle\Context\ApiContext;
use Doctrine\ORM\QueryBuilder;

/**
 * Recipes Resource.
 * The recipes, with filters in the address.
 *
 * @extends AbstractContentResource<Recipe>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RecipesResource extends AbstractContentResource
{
  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'recipes';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The recipes: by category, by level, by title.';
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionParameters(): array
  {
    return [
      ['name' => 'category', 'in' => 'query', 'required' => false, 'description' => 'Id of a category (resource "categories").', 'schema' => ['type' => 'string']],
      ['name' => 'level', 'in' => 'query', 'required' => false, 'description' => 'Level; an unknown one gives no recipe.', 'schema' => ['type' => 'string', 'enum' => array_column(RecipeLevel::cases(), 'value')]],
      ['name' => 'search', 'in' => 'query', 'required' => false, 'description' => 'Text in the title.', 'schema' => ['type' => 'string']],
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      'level' => ['type' => 'string', 'enum' => array_column(RecipeLevel::cases(), 'value')],
      'duration' => ['type' => ['integer', 'null'], 'description' => 'Minutes.'],
      'servings' => ['type' => 'integer'],
      'isFeatured' => ['type' => 'boolean'],
      'publishedAt' => ['type' => ['string', 'null'], 'format' => 'date-time'],
      'category' => self::referenceSchema(),
      'content' => ['type' => ['string', 'null'], 'description' => 'The preparation, a step by paragraph. Not in the list.'],
      'ingredients' => ['type' => 'array', 'description' => 'For the servings. Not in the list.', 'items' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'quantity' => ['type' => ['number', 'null']], 'unit' => ['type' => ['string', 'null']]]]],
      'tags' => ['type' => 'array', 'description' => 'Not in the list.', 'items' => self::referenceSchema()],
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function order(QueryBuilder $queryBuilder, ApiContext $context): QueryBuilder
  {
    $queryBuilder->leftJoin('root.category', 'category')->addSelect('category')
      ->leftJoin('category.translates', 'categoryTranslates')->addSelect('categoryTranslates')
      ->orderBy('root.position', 'ASC');
    foreach (['category' => 'category.id', 'level' => 'root.level'] as $name => $field)
    {
      $value = $context->getQuery($name);
      if (null !== $value)
      {
        $queryBuilder->andWhere("{$field} = :{$name}")->setParameter($name, $value);
      }
    }
    $search = $context->getQuery('search');
    if (null !== $search)
    {
      $queryBuilder->andWhere("LOWER(translate.title) LIKE :search ESCAPE '!'")
        ->setParameter('search', '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%');
    }

    return $queryBuilder;
  }

  /**
   * {@inheritDoc}
   */
  protected function details(object $content, ApiContext $context): array
  {
    return [
      'content' => $content->getContent(),
      'ingredients' => array_values($content->getIngredients()->map(static fn (RecipeIngredient $ingredient): array => [
        'name' => $ingredient->getName(),
        'quantity' => $ingredient->getAmount(),
        'unit' => $ingredient->getUnit(),
      ])->toArray()),
      'tags' => array_values($content->getTags()->map(fn (Tag $tag): ?array => $this->contents->normalize($tag))->toArray()),
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function getEntityClass(): string
  {
    return Recipe::class;
  }
}
