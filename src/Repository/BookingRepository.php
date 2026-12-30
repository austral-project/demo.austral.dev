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

use App\Entity\Booking;
use App\Entity\WorkshopSession;
use App\Enum\BookingStatus;
use Austral\EntityBundle\Repository\EntityRepository;
use Doctrine\DBAL\LockMode;

/**
 * Booking Repository.
 *
 * @extends EntityRepository<Booking>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class BookingRepository extends EntityRepository
{
  /**
   * countSeats
   * The seats taken in a session, read in the database.
   *
   * @param WorkshopSession $session
   * @param Booking|null    $except  a booking left out
   *
   * @return int
   */
  public function countSeats(WorkshopSession $session, ?Booking $except = null): int
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->select('SUM(root.seats)')
      ->where('root.session = :session')
      ->andWhere('root.status IN (:statuses)')
      ->setParameter('session', $session)
      ->setParameter('statuses', array_filter(BookingStatus::cases(), static fn (BookingStatus $status): bool => $status->takesSeats()));
    if (null !== $except)
    {
      $queryBuilder->andWhere('root.id != :except')->setParameter('except', $except->getId());
    }

    return (int) $queryBuilder->getQuery()->getSingleScalarResult();
  }

  /**
   * isBooked
   * The session has bookings, even cancelled. Locking read, in a transaction: it sees the last bookings saved, even when the
   * transaction has read other rows before.
   *
   * @param WorkshopSession $session
   *
   * @return bool
   */
  public function isBooked(WorkshopSession $session): bool
  {
    return [] !== $this->createQueryBuilder('root')
      ->select('root.id')
      ->where('root.session = :session')
      ->setParameter('session', $session)
      ->setMaxResults(1)
      ->getQuery()
      ->setLockMode(LockMode::PESSIMISTIC_WRITE)
      ->getScalarResult();
  }

  /**
   * selectSaved
   * The booking as it is in the database, whatever the changes of the object.
   *
   * @param Booking $booking
   *
   * @return array{session: string, seats: int, status: BookingStatus}|null null for a new booking
   */
  public function selectSaved(Booking $booking): ?array
  {
    return $this->createQueryBuilder('root')
      ->select('IDENTITY(root.session) AS session', 'root.seats', 'root.status')
      ->where('root.id = :id')
      ->setParameter('id', $booking->getId())
      ->getQuery()
      ->getOneOrNullResult();
  }
}
