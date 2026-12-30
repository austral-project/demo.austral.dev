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

use App\Entity\Workshop;
use App\Entity\WorkshopSession;
use App\Enum\SessionStatus;
use App\EventListener\JsonLdVariablesListener;
use App\Kernel;
use App\Seo\WorkshopJsonLdProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The structured data of the page of a workshop.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(JsonLdVariablesListener::class)]
#[CoversClass(Kernel::class)]
#[CoversClass(WorkshopJsonLdProvider::class)]
final class JsonLdTest extends WebsiteTestCase
{
  use ClockSensitiveTrait;

  /**
   * testTheDatesHaveTheTimeOfParis
   *
   * @return void
   */
  public function testTheDatesHaveTheTimeOfParis(): void
  {
    self::mockTime(new \DateTimeImmutable('2027-01-01 12:00'));
    foreach (['2027-01-15 14:00' => '2027-01-15T14:00:00+01:00', '2027-07-15 14:00' => '2027-07-15T14:00:00+02:00'] as $startAt => $expected)
    {
      $this->content(WorkshopSession::class, 'test-workshop/1')->setStatus(SessionStatus::Cancelled);
      $session = $this->entityManager()->getRepository(WorkshopSession::class)->findOneBy(['status' => SessionStatus::Open], ['startAt' => 'ASC']) ?? self::fail('The session does not exist.');
      $session->setStartAt(new \DateTimeImmutable($startAt));
      $this->entityManager()->flush();
      $this->entityManager()->clear();
      self::assertSame($expected, $this->nodes()['FoodEvent']['startDate'] ?? null);
    }
  }

  /**
   * testAWorkshopWithoutSessionIsNotAnEvent
   *
   * @return void
   */
  public function testAWorkshopWithoutSessionIsNotAnEvent(): void
  {
    self::assertArrayHasKey('FoodEvent', $this->nodes());
    foreach ($this->content(Workshop::class, 'test-workshop')->getSessions() as $session)
    {
      $session->setStatus(SessionStatus::Cancelled);
    }
    $this->entityManager()->flush();
    $this->entityManager()->clear();
    self::assertSame(['BreadcrumbList'], array_keys($this->nodes()));
  }

  /**
   * nodes
   *
   * @return array<string, array<string, mixed>> structured data of the workshop, by type
   */
  private function nodes(): array
  {
    $page = $this->client->request('GET', '/fr/ateliers/atelier-test');

    return array_column(json_decode($page->filter('script[type="application/ld+json"]')->text(), true, 512, \JSON_THROW_ON_ERROR)['@graph'], null, '@type');
  }
}
