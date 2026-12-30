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

use App\Entity\Workshop;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Workshop Repository.
 *
 * @extends EntityRepository<Workshop>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WorkshopRepository extends EntityRepository
{
  /**
   * loadSessions
   * The sessions of a workshop with their bookings, in one query.
   *
   * @param Workshop $workshop
   *
   * @return void
   */
  public function loadSessions(Workshop $workshop): void
  {
    $this->createQueryBuilder('root')
      ->leftJoin('root.sessions', 'sessions')->addSelect('sessions')
      ->leftJoin('sessions.bookings', 'bookings')->addSelect('bookings')
      ->where('root = :workshop')
      ->setParameter('workshop', $workshop)
      ->getQuery()
      ->getResult();
  }
}
