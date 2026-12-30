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

namespace App\Booking;

use App\Entity\Booking;
use App\Entity\WorkshopSession;
use App\EntityManager\BookingEntityManager;
use App\EntityManager\WorkshopSessionEntityManager;
use App\Enum\BookingStatus;
use App\Enum\SessionStatus;
use App\Exception\BookingRefusedException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\LockMode;
use Psr\Clock\ClockInterface;

/**
 * Booking Manager.
 *
 * The rules of the bookings, for the site and for the back office: never more seats than the capacity of the session, and no
 * seat in a session cancelled or started. The pending and the confirmed bookings take seats, the cancelled ones give them back.
 *
 * A booking and the capacity of a session are saved in a transaction that locks the session: two requests for its last seats
 * wait for each other. The sessions are always locked before their bookings.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BookingManager
{
  /**
   * Characters of a reference, without those that look alike (0 and O, 1 and I).
   */
  private const string REFERENCE_CHARACTERS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
  private const int REFERENCE_LENGTH = 8;

  /**
   * BookingManager constructor
   *
   * @param BookingEntityManager         $bookings
   * @param WorkshopSessionEntityManager $sessions
   * @param ClockInterface               $clock
   */
  public function __construct(
    private readonly BookingEntityManager $bookings,
    private readonly WorkshopSessionEntityManager $sessions,
    private readonly ClockInterface $clock,
  ) {
  }

  /**
   * book
   *
   * @param WorkshopSession $session
   * @param string          $firstname
   * @param int             $seats
   *
   * @return Booking saved, pending
   *
   * @throws BookingRefusedException
   */
  public function book(WorkshopSession $session, string $firstname, int $seats = 1): Booking
  {
    $booking = $this->bookings->create();
    \assert($booking instanceof Booking);
    $booking->setSession($session)->setFirstname($firstname)->setSeats($seats);
    $this->save($booking);

    return $booking;
  }

  /**
   * changeStatus
   *
   * @param Booking       $booking
   * @param BookingStatus $status
   *
   * @return void
   *
   * @throws BookingRefusedException when the session has no more place for a cancelled booking
   */
  public function changeStatus(Booking $booking, BookingStatus $status): void
  {
    $booking->setStatus($status);
    $this->save($booking);
  }

  /**
   * save
   * Saves a booking, new or changed. A refused booking gets back the values of the database.
   *
   * @param Booking $booking
   *
   * @return void
   *
   * @throws BookingRefusedException
   */
  public function save(Booking $booking): void
  {
    $entityManager = $this->bookings->getDoctrineEntityManager();
    try
    {
      $entityManager->getConnection()->transactional(function () use ($booking): void {
        $this->lock($booking);
        $this->check($booking);
        if (null === $booking->getReference())
        {
          $booking->setReference($this->newReference());
        }
        $this->bookings->update($booking);
      });
    }
    catch (RetryableException $exception)
    {
      $this->restore($booking);

      throw new BookingRefusedException('The database gave the lock to another request.', BookingRefusedException::REASON_CHANGED, previous: $exception);
    }
    catch (BookingRefusedException $exception)
    {
      $this->restore($booking);

      throw $exception;
    }
  }

  /**
   * saveSession
   * Saves a session, new or changed. A refused session gets back the values of the database.
   *
   * @param WorkshopSession $session
   *
   * @return void
   *
   * @throws BookingRefusedException when its capacity is under the seats taken
   */
  public function saveSession(WorkshopSession $session): void
  {
    $entityManager = $this->sessions->getDoctrineEntityManager();
    try
    {
      $entityManager->getConnection()->transactional(function () use ($session, $entityManager): void {
        if ($entityManager->contains($session))
        {
          $entityManager->lock($session, LockMode::PESSIMISTIC_WRITE);
        }
        $this->checkSession($session);
        $this->sessions->update($session);
      });
    }
    catch (RetryableException $exception)
    {
      $this->restore($session);

      throw new BookingRefusedException('The database gave the lock to another request.', BookingRefusedException::REASON_CHANGED, previous: $exception);
    }
    catch (BookingRefusedException $exception)
    {
      $this->restore($session);

      throw $exception;
    }
  }

  /**
   * check
   * The rules of a booking, without lock: save() checks them again.
   *
   * @param Booking $booking
   *
   * @return void
   *
   * @throws BookingRefusedException
   */
  public function check(Booking $booking): void
  {
    if ($booking->getSeats() < 1)
    {
      throw new BookingRefusedException('A booking has one seat at least.', BookingRefusedException::REASON_SEATS);
    }
    $session = $booking->getSession();
    if (null === $session || !$booking->getStatus()->takesSeats())
    {
      return;
    }
    if ($this->takesMoreSeats($booking, $session))
    {
      if (SessionStatus::Cancelled === $session->getStatus())
      {
        throw new BookingRefusedException('The session is cancelled.', BookingRefusedException::REASON_CANCELLED);
      }
      if ($session->isPast($this->clock->now()))
      {
        throw new BookingRefusedException('The session has started.', BookingRefusedException::REASON_PAST);
      }
    }
    if ($this->bookings->countSeats($session, $booking) + $booking->getSeats() > $session->getCapacity())
    {
      throw $this->full($session, $booking);
    }
  }

  /**
   * checkSession
   * The rules of a session, without lock: saveSession() checks them again.
   *
   * @param WorkshopSession $session
   *
   * @return void
   *
   * @throws BookingRefusedException
   */
  public function checkSession(WorkshopSession $session): void
  {
    $taken = $this->bookings->countSeats($session);
    if ($session->getCapacity() < $taken)
    {
      throw new BookingRefusedException(\sprintf('The capacity of the session is under its %d seats taken.', $taken), BookingRefusedException::REASON_CAPACITY, ['%count%' => $taken]);
    }
  }

  /**
   * lock
   * Locks the sessions of the booking, the one it leaves too, always in the same order, then the booking. Every read comes after
   * the locks: with REPEATABLE READ (MariaDB), the first one fixes what the transaction sees until its end.
   *
   * @param Booking $booking
   *
   * @return void
   *
   * @throws BookingRefusedException when the session or the booking was deleted, or the booking changed, by another request
   */
  private function lock(Booking $booking): void
  {
    $entityManager = $this->bookings->getDoctrineEntityManager();
    $unitOfWork = $entityManager->getUnitOfWork();
    $isSaved = $entityManager->contains($booking) && !$unitOfWork->isScheduledForInsert($booking);
    $loaded = $isSaved ? $unitOfWork->getOriginalEntityData($booking) : [];
    $sessions = [];
    foreach ([$loaded['session'] ?? null, $booking->getSession()] as $session)
    {
      if ($session instanceof WorkshopSession && $entityManager->contains($session))
      {
        $sessions[$session->getId()] = $session;
      }
    }
    ksort($sessions);
    foreach ($sessions as $session)
    {
      $entityManager->lock($session, LockMode::PESSIMISTIC_WRITE);
    }
    if ($isSaved)
    {
      $entityManager->lock($booking, LockMode::PESSIMISTIC_WRITE);
      $saved = $this->bookings->selectSaved($booking);
      // Doctrine keeps the case of the enumeration, or its value
      $status = $loaded['status'] instanceof BookingStatus ? $loaded['status'] : BookingStatus::from($loaded['status']);
      // Only the fields changed here are written: with those of another request, they would not be the ones checked
      if (null === $saved
        || $saved['session'] !== $loaded['session']?->getId()
        || $saved['seats'] !== $loaded['seats']
        || $saved['status'] !== $status)
      {
        throw new BookingRefusedException('Another request has changed the booking.', BookingRefusedException::REASON_CHANGED);
      }
    }
    // Its capacity and its status can have changed before the lock; a session in the trash is not found
    if (null !== $booking->getSession() && null === $this->sessions->retrieveFresh($booking->getSession()))
    {
      throw new BookingRefusedException('The session is deleted.', BookingRefusedException::REASON_DELETED);
    }
  }

  /**
   * takesMoreSeats
   * The booking takes seats that it does not have yet in the session: new, moved, bigger, or cancelled before. The others can
   * still be changed once the session is over.
   *
   * @param Booking         $booking
   * @param WorkshopSession $session
   *
   * @return bool
   */
  private function takesMoreSeats(Booking $booking, WorkshopSession $session): bool
  {
    $saved = $this->bookings->selectSaved($booking);

    return null === $saved
      || !$saved['status']->takesSeats()
      || $saved['session'] !== $session->getId()
      || $saved['seats'] < $booking->getSeats();
  }

  /**
   * full
   *
   * @param WorkshopSession $session
   * @param Booking         $booking
   *
   * @return BookingRefusedException
   */
  private function full(WorkshopSession $session, Booking $booking): BookingRefusedException
  {
    $left = max(0, $session->getCapacity() - $this->bookings->countSeats($session, $booking));

    return new BookingRefusedException(\sprintf('The session has %d seats left for this booking.', $left), BookingRefusedException::REASON_FULL, ['%count%' => $left]);
  }

  /**
   * restore
   * The refused changes are not left in the object: another flush of the request would save them.
   *
   * @param Booking|WorkshopSession $object
   *
   * @return void
   */
  private function restore(Booking|WorkshopSession $object): void
  {
    $entityManager = $this->bookings->getDoctrineEntityManager();
    // Closed by an error of the database: it saves nothing more
    if ($entityManager->isOpen() && $entityManager->contains($object))
    {
      $entityManager->refresh($object);
    }
  }

  /**
   * newReference
   *
   * @return string random, not used by another booking
   */
  private function newReference(): string
  {
    do
    {
      $reference = '';
      for ($index = 0; $index < self::REFERENCE_LENGTH; ++$index)
      {
        $reference .= self::REFERENCE_CHARACTERS[random_int(0, \strlen(self::REFERENCE_CHARACTERS) - 1)];
      }
    }
    while (null !== $this->bookings->retrieveByKey('reference', $reference));

    return $reference;
  }
}
