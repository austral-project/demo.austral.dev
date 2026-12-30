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

namespace App\Tests\Website;

use App\Booking\BookingRequest;
use App\Entity\Booking;
use App\Entity\Workshop;
use App\Entity\WorkshopSession;
use App\Enum\SessionStatus;
use App\Form\BookingRequestType;
use App\Handler\WebsiteHandler;
use App\Website\Catalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Form;

/**
 * The booking form of a workshop, without script: 2 seats are left in its first session, the second one is full.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(BookingRequest::class)]
#[CoversClass(BookingRequestType::class)]
#[CoversClass(WebsiteHandler::class)]
final class BookingPageTest extends WebsiteTestCase
{
  use ClockSensitiveTrait;

  private const string URL = '/fr/ateliers/atelier-test';

  /**
   * testABooking
   *
   * @return void
   */
  public function testABooking(): void
  {
    $count = $this->countBookings();
    $this->client->submit($this->form(), ['booking[firstname]' => 'Zoé <b>', 'booking[seats]' => '2']);
    self::assertResponseStatusCodeSame(303);
    $booking = $this->entityManager()->getRepository(Booking::class)->findOneBy(['firstname' => 'Zoé <b>']) ?? self::fail('The booking is not saved.');
    self::assertSame($count + 1, $this->countBookings());
    self::assertResponseRedirects(self::URL."/reservation/{$booking->getReference()}");

    $page = $this->client->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
    self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    self::assertStringContainsString((string) $booking->getReference(), $page->filter('#booking')->text());
    self::assertStringContainsString('Zoé <b>', $page->filter('#booking')->text());
    self::assertCount(0, $page->filter('#booking form'));
    self::assertNoRawTranslation($page);

    // The session is now full
    self::assertCount(2, $this->client->request('GET', self::URL)->filter('input[type="radio"][disabled]'));
    $this->assertStatus(200, "/en/workshops/test-workshop/booking/{$booking->getReference()}");
  }

  /**
   * testAnUnknownReference
   *
   * @return void
   */
  public function testAnUnknownReference(): void
  {
    $this->assertStatus(404, self::URL.'/reservation/ABCDEFGH');
    $booking = $this->createBooking($this->createSession());
    $this->entityManager()->persist($booking->setReference('ABCDEFGH'));
    $this->entityManager()->flush();
    $this->assertStatus(404, self::URL.'/reservation/ABCDEFGH');
  }

  /**
   * refusedProvider
   *
   * @return iterable<string, array{array<string, string>, string}> values, message
   */
  public static function refusedProvider(): iterable
  {
    yield 'without first name' => [['firstname' => ' '], 'Écrivez un prénom, vrai ou inventé.'];
    yield 'a long first name' => [['firstname' => str_repeat('a', 41)], 'Ce prénom est trop long.'];
    yield 'too many seats' => [['seats' => '3'], 'Il reste 2 places dans cette session.'];
    yield 'no seat' => [['seats' => '0'], 'Une réservation compte au moins une place.'];
    yield 'not a number' => [['seats' => 'x'], 'Écrivez le nombre de places en chiffres, sans décimale.'];
    yield 'an unknown session' => [['session' => 'x'], 'Choisissez une date.'];
    yield 'without token' => [['_token' => ''], 'Le jeton CSRF est invalide.'];
  }

  /**
   * testARefusedBooking
   * The form comes back with its values and a message, nothing is saved.
   *
   * @param array<string, string> $values
   * @param string                $message
   *
   * @return void
   */
  #[DataProvider('refusedProvider')]
  public function testARefusedBooking(array $values, string $message): void
  {
    $count = $this->countBookings();
    $form = $this->form();
    $this->client->request('POST', self::URL, ['booking' => $values + ['firstname' => 'Zoé'] + $form->getPhpValues()['booking']], [], ['HTTP_ORIGIN' => 'http://demo.austral.dev']);
    self::assertResponseStatusCodeSame(422);
    self::assertSelectorTextContains('#booking [role="alert"]', $message);
    self::assertSame($count, $this->countBookings());
  }

  /**
   * testAFullSessionIsRefused
   *
   * @return void
   */
  public function testAFullSessionIsRefused(): void
  {
    $id = $this->client->request('GET', self::URL)->filter('input[type="radio"][disabled]')->attr('value');
    $this->client->request('POST', self::URL, ['booking' => ['session' => $id, 'seats' => '1', 'firstname' => 'Zoé', '_token' => 'csrf-token']], [], ['HTTP_ORIGIN' => 'http://demo.austral.dev']);
    self::assertResponseStatusCodeSame(422);
    self::assertSelectorTextContains('#booking [role="alert"]', 'Cette session est complète.');
  }

  /**
   * closedProvider
   *
   * @return iterable<string, array{\Closure(WorkshopSession): mixed}> what happens to the session once the form is shown
   */
  public static function closedProvider(): iterable
  {
    yield 'cancelled' => [static fn (WorkshopSession $session): WorkshopSession => $session->setStatus(SessionStatus::Cancelled)];
    yield 'started' => [static fn (WorkshopSession $session): WorkshopSession => $session->setStartAt(new \DateTimeImmutable('-1 minute'))];
  }

  /**
   * testASessionClosedMeanwhileIsRefused
   *
   * @param \Closure(WorkshopSession): mixed $close
   *
   * @return void
   */
  #[DataProvider('closedProvider')]
  public function testASessionClosedMeanwhileIsRefused(\Closure $close): void
  {
    $count = $this->countBookings();
    $form = $this->form();
    $id = $form->getPhpValues()['booking']['session'];
    $this->entityManager()->clear();
    $close($this->entityManager()->find(WorkshopSession::class, $id) ?? self::fail('The session does not exist.'));
    $this->entityManager()->flush();
    $this->entityManager()->clear();

    $this->client->submit($form, ['booking[firstname]' => 'Zoé', 'booking[seats]' => '1']);
    self::assertResponseStatusCodeSame(422);
    self::assertSelectorTextContains('#booking [role="alert"]', 'Choisissez une date.');
    self::assertSelectorNotExists("#booking input[value=\"{$id}\"]");
    self::assertSame($count, $this->countBookings());
  }

  /**
   * testTheLastSessionClosedMeanwhile
   *
   * @return void
   */
  public function testTheLastSessionClosedMeanwhile(): void
  {
    $form = $this->form();
    $count = $this->countBookings();
    foreach ($this->content(Workshop::class, 'test-workshop')->getSessions() as $session)
    {
      $session->setStatus(SessionStatus::Cancelled);
    }
    $this->entityManager()->flush();
    $this->entityManager()->clear();
    $this->client->submit($form, ['booking[firstname]' => 'Zoé', 'booking[seats]' => '1']);
    self::assertResponseStatusCodeSame(422);
    self::assertSelectorTextContains('#booking [role="alert"]', "Votre réservation n'est pas enregistrée.");
    self::assertSame($count, $this->countBookings());
  }

  /**
   * startProvider
   *
   * @return iterable<string, array{string, string}> start of the session in Paris, the same moment in UTC
   */
  public static function startProvider(): iterable
  {
    yield 'winter' => ['2027-01-15 14:00:00', '2027-01-15 13:00:00'];
    yield 'summer' => ['2027-07-15 14:00:00', '2027-07-15 12:00:00'];
  }

  /**
   * testASessionClosesWhenItStartsInParis
   *
   * @param string $startAt
   * @param string $utc
   *
   * @return void
   */
  #[DataProvider('startProvider')]
  public function testASessionClosesWhenItStartsInParis(string $startAt, string $utc): void
  {
    $session = $this->content(WorkshopSession::class, 'test-workshop/0');
    $id = $session->getId();
    $session->setStartAt(new \DateTimeImmutable($startAt));
    $this->entityManager()->flush();
    $moment = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    foreach (['-1 second' => 1, '+0 second' => 0, '+1 second' => 0] as $change => $count)
    {
      self::mockTime($moment->modify($change));
      $this->entityManager()->clear();
      self::assertCount($count, $this->client->request('GET', self::URL)->filter("input[value=\"{$id}\"]"), $change);
      $this->entityManager()->clear();
      self::assertCount($count, array_filter(self::getContainer()->get(Catalog::class)->sessions('fr'), static fn (WorkshopSession $other): bool => $id === $other->getId()), $change);
    }
  }

  /**
   * testTheErrorDescribesItsField
   *
   * @return void
   */
  public function testTheErrorDescribesItsField(): void
  {
    foreach (['firstname' => '', 'seats' => '0'] as $name => $value)
    {
      $page = $this->client->submit($this->form(), ['booking[firstname]' => 'Zoé', "booking[{$name}]" => $value]);
      $field = $page->filter("#booking [name=\"booking[{$name}]\"]");
      self::assertSame('true', $field->attr('aria-invalid'));
      self::assertCount(1, $page->filter("#booking [role=\"alert\"] #{$field->attr('aria-describedby')}"));
    }
  }

  /**
   * testTheSeatsTakenMeanwhileAreRefused
   * The seats left are read again when the form is sent.
   *
   * @return void
   */
  public function testTheSeatsTakenMeanwhileAreRefused(): void
  {
    $form = $this->form();
    $this->entityManager()->clear();
    $this->createBooking($this->entityManager()->find(WorkshopSession::class, $form->getPhpValues()['booking']['session']) ?? self::fail('The session does not exist.'));
    $this->entityManager()->clear();
    $count = $this->countBookings();

    $this->client->submit($form, ['booking[firstname]' => 'Zoé', 'booking[seats]' => '2']);
    self::assertResponseStatusCodeSame(422);
    self::assertSelectorTextContains('#booking [role="alert"]', 'Il reste 1 place dans cette session.');
    self::assertSame($count, $this->countBookings());
  }

  /**
   * testTheLongestFirstName
   *
   * @return void
   */
  public function testTheLongestFirstName(): void
  {
    $firstname = str_repeat('é', BookingRequest::FIRSTNAME_MAX_LENGTH);
    $this->client->submit($this->form(), ['booking[firstname]' => " {$firstname} ", 'booking[seats]' => '1']);
    self::assertResponseStatusCodeSame(303);
    self::assertSame(1, $this->entityManager()->getRepository(Booking::class)->count(['firstname' => $firstname]));
  }

  /**
   * testAWorkshopNotPublishedCannotBeBooked
   *
   * @return void
   */
  public function testAWorkshopNotPublishedCannotBeBooked(): void
  {
    $form = $this->form();
    $count = $this->countBookings();
    $this->content(Workshop::class, 'test-workshop')->setIsPublished(false);
    $this->entityManager()->flush();
    $this->entityManager()->clear();
    $this->client->submit($form, ['booking[firstname]' => 'Zoé', 'booking[seats]' => '1']);
    self::assertResponseStatusCodeSame(404);
    self::assertSame($count, $this->countBookings());
  }

  /**
   * testAnotherSiteCannotBook
   *
   * @return void
   */
  public function testAnotherSiteCannotBook(): void
  {
    $count = $this->countBookings();
    $this->client->request('POST', self::URL, ['booking' => ['firstname' => 'Zoé'] + $this->form()->getPhpValues()['booking']], [], ['HTTP_ORIGIN' => 'https://example.test', 'HTTP_REFERER' => 'https://example.test/']);
    self::assertResponseStatusCodeSame(422);
    self::assertSame($count, $this->countBookings());
  }

  /**
   * testTheNumberOfRequestsIsLimited
   *
   * @return void
   */
  public function testTheNumberOfRequestsIsLimited(): void
  {
    for ($index = 0; $index < 10; ++$index)
    {
      $this->client->submit($this->form(), ['booking[firstname]' => '']);
      self::assertResponseStatusCodeSame(422);
    }
    $this->client->submit($this->form(), ['booking[firstname]' => 'Zoé', 'booking[seats]' => '1']);
    self::assertResponseStatusCodeSame(429);
    self::assertSelectorTextContains('#booking [role="alert"]', 'Trop de demandes');
  }

  /**
   * testAWorkshopWithoutSession
   *
   * @return void
   */
  public function testAWorkshopWithoutSession(): void
  {
    foreach ($this->content(Workshop::class, 'test-workshop')->getSessions() as $session)
    {
      $session->setStatus(SessionStatus::Cancelled);
    }
    $this->entityManager()->flush();
    $this->assertStatus(200, self::URL);
    self::assertSelectorNotExists('#booking form');
    self::assertSelectorTextContains('#booking', "Aucune date n'est prévue");
  }

  /**
   * form
   *
   * @return Form
   */
  private function form(): Form
  {
    return $this->client->request('GET', self::URL)->filter('#booking form')->form();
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
