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

namespace App\EntityManager;

use App\Entity\WorkshopSession;
use Austral\EntityBundle\EntityManager\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Workshop Session Entity Manager.
 *
 * @extends EntityManager<WorkshopSession>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WorkshopSessionEntityManager extends EntityManager
{
  /**
   * WorkshopSessionEntityManager constructor
   *
   * @param EntityManagerInterface   $doctrineEntityManager
   * @param EventDispatcherInterface $eventDispatcher
   */
  public function __construct(EntityManagerInterface $doctrineEntityManager, EventDispatcherInterface $eventDispatcher)
  {
    parent::__construct($doctrineEntityManager, $eventDispatcher, WorkshopSession::class);
  }

  /**
   * retrieveFresh
   * The session with the values of the database, also written in the object already loaded.
   *
   * @param WorkshopSession $session
   *
   * @return WorkshopSession|null null when it is deleted or in the trash
   */
  public function retrieveFresh(WorkshopSession $session): ?WorkshopSession
  {
    return $this->createQueryBuilder()
      ?->where('root.id = :id')
      ->setParameter('id', $session->getId())
      ->getQuery()
      ->setHint(Query::HINT_REFRESH, true)
      ->getOneOrNullResult();
  }
}
