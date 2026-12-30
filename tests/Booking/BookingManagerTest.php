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

namespace App\Tests\Booking;

use App\Booking\BookingManager;
use App\Entity\Booking;
use App\Enum\BookingStatus;
use App\Enum\SessionStatus;
use App\EventListener\SessionTrashListener;
use App\Exception\BookingRefusedException;
use App\Tests\Support\DatabaseTrait;
use Austral\TrashBundle\Event\TrashEvents;
use Austral\TrashBundle\Exception\TrashRefusedException;
use Austral\TrashBundle\Trash\TrashManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The rules of the bookings: the capacity is never exceeded, a refused change is not saved.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(BookingManager::class)]
#[CoversClass(SessionTrashListener::class)]
final class BookingManagerTest extends KernelTestCase
{
  use ClockSensitiveTrait;
  use DatabaseTrait;

  /**
   * @var BookingManager
   */
  private BookingManager $manager;

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void
  {
    self::bootKernel();
    $this->createDatabase();
    $this->manager = self::getContainer()->get(BookingManager::class);
  }

  /**
   * testABookingTakesItsSeats
   *
   * @return void
   */
  public function testABookingTakesItsSeats(): void
  {
    $session = $this->createSession(5);
    $booking = $this->reload($this->manager->book($session, 'Camille', 3));

    self::assertSame(BookingStatus::Pending, $booking->getStatus());
    self::assertSame(3, $booking->getSeats());
    self::assertSame('Camille', $booking->getFirstname());
    self::assertSame(3, $booking->getSession()?->getSeatsTaken());
    self::assertFalse($booking->getSession()->isFull());
  }

  /**
   * testTheCapacityIsNeverExceeded
   *
   * @return void
   */
  public function testTheCapacityIsNeverExceeded(): void
  {
    $session = $this->createSession(5);
    $this->manager->book($session, 'Camille', 3);

    $exception = $this->assertRefused(BookingRefusedException::REASON_FULL, fn () => $this->manager->book($session, 'Alix', 3));
    self::assertSame(['%count%' => 2], $exception->getParameters());

    // The last seats, then nothing more
    $this->manager->book($session, 'Alix', 2);
    self::assertTrue($this->reload($session)->isFull());
    $exception = $this->assertRefused(BookingRefusedException::REASON_FULL, fn () => $this->manager->book($this->reload($session), 'Sacha'));
    self::assertSame(['%count%' => 0], $exception->getParameters());
    self::assertSame(2, $this->countBookings());
  }

  /**
   * testTheSessionIsReadAgainBeforeTheBooking
   * Another request can have changed it since it was read. SQLite has no lock by row: only the new reading is tested.
   *
   * @return void
   */
  public function testTheSessionIsReadAgainBeforeTheBooking(): void
  {
    $session = $this->createSession(5);
    $this->entityManager()->getConnection()->update('app_workshop_session', ['capacity' => 1], ['id' => $session->getId()]);

    $this->assertRefused(BookingRefusedException::REASON_FULL, fn () => $this->manager->book($session, 'Camille', 2));
  }

  /**
   * testACancelledSessionIsRefused
   *
   * @return void
   */
  public function testACancelledSessionIsRefused(): void
  {
    $session = $this->persist($this->createSession()->setStatus(SessionStatus::Cancelled));

    $this->assertRefused(BookingRefusedException::REASON_CANCELLED, fn () => $this->manager->book($session, 'Camille'));
    self::assertSame(0, $this->countBookings());
  }

  /**
   * testASessionIsPastAsSoonAsItStarts
   *
   * @return void
   */
  public function testASessionIsPastAsSoonAsItStarts(): void
  {
    self::mockTime(new \DateTimeImmutable('today 12:00'));
    $session = $this->createSession(startAt: 'today 14:00');
    self::mockTime(new \DateTimeImmutable('today 13:59:59'));
    $booking = $this->manager->book($session, 'Camille', 2);

    self::mockTime(new \DateTimeImmutable('today 14:00'));
    $this->assertRefused(BookingRefusedException::REASON_PAST, fn () => $this->manager->book($session, 'Alix'));
    $this->assertRefused(BookingRefusedException::REASON_PAST, fn () => $this->manager->save($booking->setSeats(3)));

    // Without more seats, a booking can still be changed
    $this->manager->save($booking->setSeats(1)->setStatus(BookingStatus::Confirmed));
    self::assertSame(1, $this->reload($booking)->getSeats());
  }

  /**
   * seatsProvider
   *
   * @return iterable<string, array{int}>
   */
  public static function seatsProvider(): iterable
  {
    yield 'zero' => [0];
    yield 'negative' => [-2];
  }

  /**
   * testABookingHasOneSeatAtLeast
   *
   * @param int $seats
   *
   * @return void
   */
  #[DataProvider('seatsProvider')]
  public function testABookingHasOneSeatAtLeast(int $seats): void
  {
    $session = $this->createSession();

    $this->assertRefused(BookingRefusedException::REASON_SEATS, fn () => $this->manager->book($session, 'Camille', $seats));
    self::assertSame(0, $this->countBookings());
  }

  /**
   * testACancelledBookingGivesItsSeatsBack
   *
   * @return void
   */
  public function testACancelledBookingGivesItsSeatsBack(): void
  {
    $session = $this->createSession(2);
    $booking = $this->manager->book($session, 'Camille', 2);
    $this->manager->changeStatus($booking, BookingStatus::Cancelled);
    $this->manager->book($session, 'Alix', 2);

    self::assertSame(2, $this->reload($session)->getSeatsTaken());
  }

  /**
   * statusProvider
   *
   * @return iterable<string, array{BookingStatus}>
   */
  public static function statusProvider(): iterable
  {
    yield 'pending' => [BookingStatus::Pending];
    yield 'confirmed' => [BookingStatus::Confirmed];
  }

  /**
   * testACancelledBookingComesBackOnlyIfThereIsRoom
   *
   * @param BookingStatus $status
   *
   * @return void
   */
  #[DataProvider('statusProvider')]
  public function testACancelledBookingComesBackOnlyIfThereIsRoom(BookingStatus $status): void
  {
    $session = $this->createSession(2);
    $cancelled = $this->createBooking($session, 2, BookingStatus::Cancelled);
    $other = $this->manager->book($session, 'Alix');

    $this->assertRefused(BookingRefusedException::REASON_FULL, fn () => $this->manager->changeStatus($cancelled, $status));
    self::assertSame(BookingStatus::Cancelled, $cancelled->getStatus(), 'The refused status is not left in the object.');
    $this->entityManager()->flush();
    self::assertSame(BookingStatus::Cancelled, $this->reload($cancelled)->getStatus());

    $this->manager->changeStatus($this->reload($other), BookingStatus::Cancelled);
    $this->manager->changeStatus($this->reload($cancelled), $status);
    self::assertSame($status, $this->reload($cancelled)->getStatus());
  }

  /**
   * testAConfirmedBookingKeepsItsSeatsInAFullSession
   *
   * @return void
   */
  public function testAConfirmedBookingKeepsItsSeatsInAFullSession(): void
  {
    $booking = $this->manager->book($this->createSession(2), 'Camille', 2);
    $this->manager->changeStatus($booking, BookingStatus::Confirmed);

    self::assertSame(BookingStatus::Confirmed, $this->reload($booking)->getStatus());
  }

  /**
   * testAMovedBookingFollowsTheRulesOfItsNewSession
   *
   * @return void
   */
  public function testAMovedBookingFollowsTheRulesOfItsNewSession(): void
  {
    $session = $this->createSession();
    $booking = $this->manager->book($session, 'Camille', 3);
    $refused = [
      BookingRefusedException::REASON_FULL => $this->createSession(2),
      BookingRefusedException::REASON_PAST => $this->createSession(startAt: '-1 day'),
      BookingRefusedException::REASON_CANCELLED => $this->persist($this->createSession()->setStatus(SessionStatus::Cancelled)),
    ];
    foreach ($refused as $reason => $other)
    {
      $this->assertRefused($reason, fn () => $this->manager->save($booking->setSession($other)));
      self::assertSame($session, $booking->getSession());
    }

    $other = $this->createSession(3);
    $this->manager->save($booking->setSession($other));
    self::assertSame(3, $this->reload($other)->getSeatsTaken());
    self::assertSame(0, $this->reload($session)->getSeatsTaken());
  }

  /**
   * changedProvider
   *
   * @return iterable<string, array{array<string, int|string>}> values written by another request
   */
  public static function changedProvider(): iterable
  {
    yield 'seats' => [['seats' => 5]];
    yield 'status' => [['status' => 'confirmed']];
    yield 'session' => [['session_id' => '']];
  }

  /**
   * testABookingChangedByAnotherRequestIsRefused
   * The other change is kept, and nothing is written over it.
   *
   * @param array<string, int|string> $changed
   *
   * @return void
   */
  #[DataProvider('changedProvider')]
  public function testABookingChangedByAnotherRequestIsRefused(array $changed): void
  {
    $booking = $this->createBooking($this->createSession(5), 2, BookingStatus::Cancelled);
    $other = $this->createSession(1);
    if (isset($changed['session_id']))
    {
      $changed['session_id'] = $other->getId();
    }
    $this->entityManager()->getConnection()->update('app_booking', $changed, ['id' => $booking->getId()]);

    $this->assertRefused(BookingRefusedException::REASON_CHANGED, fn () => $this->manager->changeStatus($booking, BookingStatus::Pending));
    $this->entityManager()->flush();
    $row = $this->entityManager()->getConnection()->fetchAssociative('SELECT * FROM app_booking WHERE id = ?', [$booking->getId()]) ?: self::fail();
    self::assertEquals($changed, array_intersect_key($row, $changed));
    self::assertNotSame('pending', $row['status']);
  }

  /**
   * testASessionInTheTrashIsRefused
   *
   * @return void
   */
  public function testASessionInTheTrashIsRefused(): void
  {
    $session = $this->createSession();
    self::getContainer()->get(TrashManager::class)->trash($session, 'workshops/sessions');

    $this->assertRefused(BookingRefusedException::REASON_DELETED, fn () => $this->manager->book($session, 'Camille'));
    self::assertSame(0, $this->countBookings());
  }

  /**
   * testASessionBookedMeanwhileDoesNotGoToTheTrash
   * The booking is saved after the first check of the trash.
   *
   * @return void
   */
  public function testASessionBookedMeanwhileDoesNotGoToTheTrash(): void
  {
    $session = $this->createSession();
    $connection = $this->entityManager()->getConnection();
    self::getContainer()->get('event_dispatcher')->addListener(TrashEvents::TRASHING, static function () use ($connection, $session): void {
      $connection->insert('app_booking', ['id' => 'other', 'session_id' => $session->getId(), 'reference' => 'OTHER', 'firstname' => 'Alix', 'seats' => 1, 'status' => 'pending']);
    }, 10);

    try
    {
      self::getContainer()->get(TrashManager::class)->trash($session, 'workshops/sessions');
      self::fail('The session is in the trash.');
    }
    catch (TrashRefusedException $exception)
    {
      self::assertSame('sessions.refused.booked', $exception->getReason());
    }
  }

  /**
   * testTheCapacityIsNotUnderTheSeatsTaken
   *
   * @return void
   */
  public function testTheCapacityIsNotUnderTheSeatsTaken(): void
  {
    $session = $this->createSession(5);
    $this->createBooking($session, 3, BookingStatus::Confirmed);
    $this->createBooking($session, 2, BookingStatus::Cancelled);

    $exception = $this->assertRefused(BookingRefusedException::REASON_CAPACITY, fn () => $this->manager->saveSession($session->setCapacity(2)));
    self::assertSame(['%count%' => 3], $exception->getParameters());
    self::assertSame(5, $this->reload($session)->getCapacity());

    $this->manager->saveSession($this->reload($session)->setCapacity(3));
    self::assertSame(3, $this->reload($session)->getCapacity());
  }

  /**
   * testTheReferenceIsShortAndUnique
   *
   * @return void
   */
  public function testTheReferenceIsShortAndUnique(): void
  {
    $session = $this->createSession(20);
    $references = [];
    for ($index = 0; $index < 20; ++$index)
    {
      $references[] = (string) $this->manager->book($session, 'Camille')->getReference();
    }
    self::assertCount(20, array_unique($references));
    foreach ($references as $reference)
    {
      self::assertMatchesRegularExpression('/^[2-9A-HJ-NP-Z]{8}$/', $reference);
    }

    // The database refuses a reference used twice, and a saved booking keeps its own
    $booking = $this->entityManager()->getRepository(Booking::class)->findOneBy(['reference' => $references[0]]) ?? self::fail();
    $this->manager->changeStatus($booking, BookingStatus::Confirmed);
    self::assertSame($references[0], $booking->getReference());
    $this->expectException(UniqueConstraintViolationException::class);
    $this->persist(new Booking()->setSession($session)->setFirstname('Alix')->setReference($references[0]));
  }

  /**
   * assertRefused
   *
   * @param string            $reason
   * @param \Closure(): mixed $change
   *
   * @return BookingRefusedException
   */
  private function assertRefused(string $reason, \Closure $change): BookingRefusedException
  {
    try
    {
      $change();
    }
    catch (BookingRefusedException $exception)
    {
      self::assertSame($reason, $exception->getReason());

      return $exception;
    }
    self::fail(\sprintf('The change is not refused, "%s" expected.', $reason));
  }

  /**
   * countBookings
   *
   * @return int
   */
  private function countBookings(): int
  {
    return $this->entityManager()->getRepository(Booking::class)->count([]);
  }
}
