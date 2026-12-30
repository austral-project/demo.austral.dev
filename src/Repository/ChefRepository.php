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

use App\Entity\Chef;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Chef Repository.
 *
 * @extends EntityRepository<Chef>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ChefRepository extends EntityRepository
{
  /**
   * selectPublished
   * By position.
   *
   * @return list<Chef>
   */
  public function selectPublished(): array
  {
    return $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.isPublished = true')
      ->orderBy('root.position', 'ASC')
      ->getQuery()
      ->getResult();
  }
}
