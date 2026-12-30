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

use App\Entity\Recipe;
use App\Entity\WorkshopSession;
use App\Enum\SessionStatus;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Workshop Session Repository.
 *
 * @extends EntityRepository<WorkshopSession>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WorkshopSessionRepository extends EntityRepository
{
  /**
   * selectUpcoming
   * The open sessions to come of the workshops published that have a translation in the language, the full ones too, by date.
   *
   * @param string             $language
   * @param \DateTimeInterface $now
   * @param Recipe|null        $recipe   those of the workshops that make this recipe
   *
   * @return list<WorkshopSession>
   */
  public function selectUpcoming(string $language, \DateTimeInterface $now, ?Recipe $recipe = null): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->innerJoin('root.workshop', 'workshop')->addSelect('workshop')
      ->innerJoin('workshop.translates', 'translate', 'WITH', 'translate.language = :language')
      ->leftJoin('workshop.translates', 'translates')->addSelect('translates')
      ->leftJoin('workshop.chef', 'chef')->addSelect('chef')
      ->leftJoin('chef.translates', 'chefTranslates')->addSelect('chefTranslates')
      ->leftJoin('root.bookings', 'bookings')->addSelect('bookings')
      ->where('root.startAt > :now')
      ->andWhere('root.status = :status')
      ->andWhere('workshop.isPublished = true')
      ->setParameter('language', $language)
      ->setParameter('now', $now)
      ->setParameter('status', SessionStatus::Open)
      ->orderBy('root.startAt', 'ASC');
    if (null !== $recipe)
    {
      $queryBuilder->andWhere(':recipe MEMBER OF workshop.recipes')->setParameter('recipe', $recipe);
    }

    return $queryBuilder->getQuery()->getResult();
  }
}
