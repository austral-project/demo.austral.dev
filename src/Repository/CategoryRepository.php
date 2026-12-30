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
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Category Repository.
 *
 * @extends EntityRepository<Category>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class CategoryRepository extends EntityRepository
{
  /**
   * selectWithRecipes
   * The categories that have a published recipe, by position.
   *
   * @return list<Category>
   */
  public function selectWithRecipes(): array
  {
    return $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('EXISTS (SELECT recipe.id FROM '.Recipe::class.' recipe WHERE recipe.category = root AND recipe.isPublished = true)')
      ->orderBy('root.position', 'ASC')
      ->getQuery()
      ->getResult();
  }
}
