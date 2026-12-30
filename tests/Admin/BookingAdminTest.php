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

namespace App\Tests\Admin;

use App\Admin\BookingAdmin;
use App\Admin\WorkshopSessionAdmin;
use App\Entity\Booking;
use App\Entity\WorkshopSession;
use App\Enum\BookingStatus;
use App\Enum\SessionStatus;
use App\EventListener\BookingAdminListener;
use App\Validator\BookingRulesValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The rules of the bookings in the administration: a refused change is explained and not saved, never an error 500.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(BookingAdmin::class)]
#[CoversClass(BookingAdminListener::class)]
#[CoversClass(BookingRulesValidator::class)]
#[CoversClass(WorkshopSessionAdmin::class)]
final class BookingAdminTest extends AdminTestCase
{
  private const string BOOKINGS = '/austral-admin/workshops/bookings';
  private const string SESSIONS = '/austral-admin/workshops/sessions';

  /**
   * testABookingIsCreated
   *
   * @return void
   */
  public function testABookingIsCreated(): void
  {
    $this->login();
    $session = $this->createSession(3);
    $this->submitBooking($session, 3);
    self::assertResponseRedirects();

    $booking = $this->entityManager()->getRepository(Booking::class)->findOneBy([]) ?? self::fail('The booking is not saved.');
    self::assertSame(3, $booking->getSeats());
    self::assertSame(BookingStatus::Pending, $booking->getStatus());
    self::assertNotEmpty($booking->getReference());
  }

  /**
   * refusedProvider
   *
   * @return iterable<string, array{string, int, string, SessionStatus, string}> language, seats, start, status, message
   */
  public static function refusedProvider(): iterable
  {
    yield 'full fr' => ['fr', 3, '+10 days', SessionStatus::Open, 'Il reste 2 places dans cette session.'];
    yield 'full en' => ['en', 3, '+10 days', SessionStatus::Open, '2 seats are left in this session.'];
    yield 'past' => ['fr', 1, '-1 day', SessionStatus::Open, 'Cette session a déjà commencé.'];
    yield 'cancelled' => ['fr', 1, '+10 days', SessionStatus::Cancelled, 'Cette session est annulée.'];
    yield 'no seat' => ['fr', 0, '+10 days', SessionStatus::Open, 'Une réservation compte au moins une place.'];
  }

  /**
   * testARefusedBookingShowsTheReason
   *
   * @param string        $language
   * @param int           $seats
   * @param string        $startAt
   * @param SessionStatus $status
   * @param string        $message
   *
   * @return void
   */
  #[DataProvider('refusedProvider')]
  public function testARefusedBookingShowsTheReason(string $language, int $seats, string $startAt, SessionStatus $status, string $message): void
  {
    $this->login($language);
    $this->submitBooking($this->persist($this->createSession(2, $startAt)->setStatus($status)), $seats);

    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString($message, $this->client->getCrawler()->filter('form[name="form"]')->text());
    self::assertSame(0, $this->entityManager()->getRepository(Booking::class)->count([]));
  }

  /**
   * testASessionIsRequired
   *
   * @return void
   */
  public function testASessionIsRequired(): void
  {
    $this->login();
    $this->submitBooking(null, 1);

    self::assertResponseStatusCodeSame(422);
  }

  /**
   * testARefusedChangeOfABookingIsNotSaved
   *
   * @return void
   */
  public function testARefusedChangeOfABookingIsNotSaved(): void
  {
    $this->login();
    $booking = $this->createBooking($this->createSession(3), 2);
    $form = $this->client->request('GET', self::BOOKINGS."/{$booking->getId()}/edit")->filter('form[name="form"]')->form();
    $this->client->submit($form, ['form[seats]' => '4']);
    self::assertResponseStatusCodeSame(422);
    self::assertSame(2, $this->reload($booking)->getSeats());

    $this->client->submit($form, ['form[seats]' => '3', 'form[status]' => BookingStatus::Confirmed->value]);
    self::assertResponseRedirects();
    self::assertSame(3, $this->reload($booking)->getSeats());
    self::assertSame(BookingStatus::Confirmed, $this->reload($booking)->getStatus());
  }

  /**
   * testTheListChangesAStatus
   *
   * @return void
   */
  public function testTheListChangesAStatus(): void
  {
    $this->login();
    $session = $this->createSession(2);
    $cancelled = $this->createBooking($session, 2, BookingStatus::Cancelled);
    $other = $this->createBooking($session);

    $data = $this->post(self::BOOKINGS, self::BOOKINGS."/{$cancelled->getId()}/toggle/status?value=confirmed");
    self::assertResponseStatusCodeSame(409);
    self::assertSame('Il reste 1 place dans cette session.', $data['message'] ?? null);
    self::assertSame(BookingStatus::Cancelled, $this->reload($cancelled)->getStatus());

    $this->post(self::BOOKINGS, self::BOOKINGS."/{$other->getId()}/toggle/status?value=confirmed");
    self::assertResponseIsSuccessful();
    self::assertSame(BookingStatus::Confirmed, $this->reload($other)->getStatus());
  }

  /**
   * testABatchLeavesOutTheRefusedBookings
   *
   * @return void
   */
  public function testABatchLeavesOutTheRefusedBookings(): void
  {
    $this->login();
    $full = $this->createSession(1);
    $this->createBooking($full);
    $refused = $this->createBooking($full, 1, BookingStatus::Cancelled);
    $accepted = $this->createBooking($this->createSession(2), 2);

    $data = $this->post(self::BOOKINGS, self::BOOKINGS.'/batch', ['action' => 'status', 'value' => BookingStatus::Confirmed->value, 'ids' => [$refused->getId(), $accepted->getId()]]);
    self::assertResponseIsSuccessful();
    self::assertSame([1, 1, ['Cette session est complète.']], [$data['count'], $data['skipped'], $data['reasons'] ?? null]);
    self::assertSame(BookingStatus::Cancelled, $this->reload($refused)->getStatus());
    self::assertSame(BookingStatus::Confirmed, $this->reload($accepted)->getStatus());
  }

  /**
   * testTheBatchWithoutTheRulesDoesNotExist
   * The action of the list itself is replaced by the one of the rules.
   *
   * @return void
   */
  public function testTheBatchWithoutTheRulesDoesNotExist(): void
  {
    $this->login();
    $booking = $this->createBooking($this->createSession(), 1, BookingStatus::Cancelled);
    $token = $this->client->request('GET', self::BOOKINGS)->filter('meta[name="austral-admin-csrf-token"]')->attr('content');
    $this->client->request('POST', self::BOOKINGS.'/batch', ['_token' => $token, 'action' => 'change.status', 'value' => 'confirmed', 'ids' => [$booking->getId()]]);

    self::assertResponseStatusCodeSame(400);
    self::assertSame(BookingStatus::Cancelled, $this->reload($booking)->getStatus());
  }

  /**
   * testTheBookingsAreExported
   *
   * @return void
   */
  public function testTheBookingsAreExported(): void
  {
    $this->login();
    $booking = $this->createBooking($this->createSession(), 2);
    foreach (['csv', 'json', 'xlsx'] as $format)
    {
      $this->client->request('GET', self::BOOKINGS."/export.{$format}");
      self::assertResponseIsSuccessful($format);
      $content = (string) $this->client->getInternalResponse()->getContent();
      self::assertNotSame('', $content);
      if ('xlsx' !== $format)
      {
        self::assertStringContainsString((string) $booking->getReference(), $content);
      }
    }
  }

  /**
   * testTheCapacityOfASessionIsNotUnderItsSeatsTaken
   *
   * @return void
   */
  public function testTheCapacityOfASessionIsNotUnderItsSeatsTaken(): void
  {
    $this->login();
    $session = $this->createSession(5);
    $this->createBooking($session, 3);
    $form = $this->client->request('GET', self::SESSIONS."/{$session->getId()}/edit")->filter('form[name="form"]')->form();
    $this->client->submit($form, ['form[capacity]' => '2']);
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('3 places sont déjà prises dans cette session.', $this->client->getCrawler()->filter('form[name="form"]')->text());
    self::assertSame(5, $this->reload($session)->getCapacity());

    $this->client->submit($form, ['form[capacity]' => '3']);
    self::assertResponseRedirects();
    self::assertSame(3, $this->reload($session)->getCapacity());
  }

  /**
   * testTheSessionsShowTheirSeats
   *
   * @return void
   */
  public function testTheSessionsShowTheirSeats(): void
  {
    $this->login();
    $session = $this->createSession(5);
    $this->createBooking($session, 3);
    $this->createBooking($session, 2, BookingStatus::Cancelled);
    // The page reads the bookings in the database, not in the objects above
    $this->entityManager()->clear();

    self::assertStringContainsString('3 / 5', $this->client->request('GET', self::SESSIONS)->filter('body')->text());
  }

  /**
   * testABookedSessionIsNotDeleted
   *
   * @return void
   */
  public function testABookedSessionIsNotDeleted(): void
  {
    $this->login();
    $booked = $this->createSession();
    $this->createBooking($booked, 1, BookingStatus::Cancelled);
    $data = $this->post(self::SESSIONS, self::SESSIONS."/{$booked->getId()}/delete");
    self::assertResponseStatusCodeSame(409);
    self::assertSame('refused', $data['status']);
    self::assertStringContainsString('a des réservations : annulez la session au lieu de la supprimer.', $data['message']);
    self::assertCount(1, $this->reload($booked)->getBookings());

    $free = $this->createSession();
    $this->post(self::SESSIONS, self::SESSIONS."/{$free->getId()}/delete");
    self::assertResponseIsSuccessful();
    $this->entityManager()->clear();
    self::assertNull($this->entityManager()->getRepository(WorkshopSession::class)->findOneBy(['id' => $free->getId()]));
  }

  /**
   * testAWorkshopWithABookedSessionIsNotDeleted
   * Its sessions go with it: their bookings must not be lost.
   *
   * @return void
   */
  public function testAWorkshopWithABookedSessionIsNotDeleted(): void
  {
    $this->login();
    $session = $this->createSession();
    $booking = $this->createBooking($session);
    $workshops = '/austral-admin/workshops/workshops';
    $this->post($workshops, "{$workshops}/{$session->getWorkshop()?->getId()}/delete");

    self::assertResponseStatusCodeSame(409);
    self::assertSame($session->getId(), $this->reload($booking)->getSession()?->getId());
    // The lists are still shown
    foreach ([self::BOOKINGS, self::SESSIONS] as $list)
    {
      $this->client->request('GET', $list);
      self::assertResponseIsSuccessful($list);
    }
  }

  /**
   * testThePriceFollowsTheLanguage
   *
   * @return void
   */
  public function testThePriceFollowsTheLanguage(): void
  {
    $this->login();
    $this->persist($this->createSession()->getWorkshop()?->setPrice('45.00') ?? self::fail());

    self::assertStringContainsString("45,00\u{a0}€", $this->client->request('GET', '/austral-admin/workshops/workshops')->filter('tbody')->text(null, false));
  }

  /**
   * submitBooking
   *
   * @param WorkshopSession|null $session
   * @param int                  $seats
   *
   * @return void
   */
  private function submitBooking(?WorkshopSession $session, int $seats): void
  {
    $form = $this->client->request('GET', self::BOOKINGS.'/new')->filter('form[name="form"]')->form();
    $values = $form->getPhpValues();
    $values['form'] = array_replace($values['form'], ['session' => $session?->getId() ?? '', 'firstname' => 'Camille', 'seats' => (string) $seats]);
    $this->client->request('POST', $form->getUri(), $values);
  }
}
