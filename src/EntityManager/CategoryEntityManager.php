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

use App\Entity\Category;
use Austral\EntityBundle\EntityManager\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Category Entity Manager.
 *
 * @extends EntityManager<Category>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class CategoryEntityManager extends EntityManager
{
  /**
   * CategoryEntityManager constructor
   *
   * @param EntityManagerInterface   $doctrineEntityManager
   * @param EventDispatcherInterface $eventDispatcher
   */
  public function __construct(EntityManagerInterface $doctrineEntityManager, EventDispatcherInterface $eventDispatcher)
  {
    parent::__construct($doctrineEntityManager, $eventDispatcher, Category::class);
  }
}
