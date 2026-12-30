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

use App\Entity\Booking;
use App\Entity\WorkshopSession;
use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use Austral\EntityBundle\EntityManager\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Booking Entity Manager.
 *
 * @extends EntityManager<Booking>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class BookingEntityManager extends EntityManager
{
  /**
   * BookingEntityManager constructor
   *
   * @param EntityManagerInterface   $doctrineEntityManager
   * @param EventDispatcherInterface $eventDispatcher
   */
  public function __construct(EntityManagerInterface $doctrineEntityManager, EventDispatcherInterface $eventDispatcher)
  {
    parent::__construct($doctrineEntityManager, $eventDispatcher, Booking::class);
  }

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
    return $this->bookingRepository()->countSeats($session, $except);
  }

  /**
   * isBooked
   * The session has bookings, even cancelled: the last ones saved, in a transaction.
   *
   * @param WorkshopSession $session
   *
   * @return bool
   */
  public function isBooked(WorkshopSession $session): bool
  {
    return $this->bookingRepository()->isBooked($session);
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
    return $this->bookingRepository()->selectSaved($booking);
  }

  /**
   * bookingRepository
   *
   * @return BookingRepository
   */
  private function bookingRepository(): BookingRepository
  {
    \assert($this->repository instanceof BookingRepository);

    return $this->repository;
  }
}
