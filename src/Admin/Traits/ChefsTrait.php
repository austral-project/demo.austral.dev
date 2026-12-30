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

namespace App\Admin\Traits;

use App\Entity\Chef;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;

/**
 * Chefs Trait.
 *
 * The chefs proposed by a field or by a filter, in the order of the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait ChefsTrait
{
  /**
   * chefs
   *
   * @param EntityRepository<Chef> $repository
   *
   * @return QueryBuilder
   */
  private function chefs(EntityRepository $repository): QueryBuilder
  {
    return $repository->createQueryBuilder('chef')
      ->leftJoin('chef.translates', 'chefTranslate')->addSelect('chefTranslate')
      ->orderBy('chef.position', 'ASC');
  }
}
