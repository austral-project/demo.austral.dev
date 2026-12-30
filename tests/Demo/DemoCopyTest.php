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

namespace App\Tests\Demo;

use App\Command\DemoResetCommand;
use App\Demo\DemoCopy;
use App\Demo\DemoReset;
use App\Demo\ShowcaseMiddleware;
use App\Entity\Booking;
use App\EventListener\DemoCopyListener;
use App\Tests\Website\WebsiteTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The two copies of the site: the showcase only shows, the cookie leads to the other one. The copy of the tables needs MariaDB:
 * only its guards are tested here.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(DemoCopy::class)]
#[CoversClass(DemoCopyListener::class)]
#[CoversClass(DemoReset::class)]
#[CoversClass(DemoResetCommand::class)]
#[CoversClass(ShowcaseMiddleware::class)]
final class DemoCopyTest extends WebsiteTestCase
{
  /**
   * {@inheritDoc}
   */
  protected function tearDown(): void
  {
    foreach (['APP_DEMO_COPY', 'APP_DEMO_REFERENCE_DATABASE', 'APP_DEMO_REFERENCE_DIR'] as $name)
    {
      unset($_SERVER[$name], $_ENV[$name]);
    }
    parent::tearDown();
  }

  /**
   * testNothingIsBookedInTheShowcase
   *
   * @return void
   */
  public function testNothingIsBookedInTheShowcase(): void
  {
    $_SERVER['APP_DEMO_COPY'] = DemoCopy::SHOWCASE;
    $this->startClient();
    $path = $this->workshopPath();
    $page = $this->client->request('GET', $path);
    self::assertResponseIsSuccessful();
    self::assertCount(0, $page->filter('[data-booking]'));
    self::assertCount(1, $page->filter('#booking a[href="/austral-admin/"]'));

    $count = $this->entityManager()->getRepository(Booking::class)->count([]);
    $this->client->request('POST', $path, ['booking' => ['firstname' => 'Alex', 'seats' => 1]]);
    self::assertResponseIsSuccessful();
    self::assertSame($count, $this->entityManager()->getRepository(Booking::class)->count([]));
  }

  /**
   * testTheCookieFollowsTheLogin
   *
   * @return void
   */
  public function testTheCookieFollowsTheLogin(): void
  {
    $_SERVER['APP_DEMO_COPY'] = DemoCopy::WORKSHOP;
    $this->startClient();
    $this->client->request('GET', '/austral-admin/login');
    $this->client->request('GET', '/fr');
    self::assertNull($this->client->getCookieJar()->get(DemoCopyListener::COOKIE), 'Not logged in.');

    $this->login();
    $this->client->request('GET', '/austral-admin/');
    $cookie = $this->client->getCookieJar()->get(DemoCopyListener::COOKIE);
    self::assertSame('1', $cookie?->getValue());
    self::assertTrue($cookie->isHttpOnly());
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseNotHasCookie(DemoCopyListener::COOKIE);

    $this->client->request('GET', '/austral-admin/logout');
    self::assertNull($this->client->getCookieJar()->get(DemoCopyListener::COOKIE));
  }

  /**
   * testASingleCopyHasNoCookie
   *
   * @return void
   */
  public function testASingleCopyHasNoCookie(): void
  {
    $this->login();
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseIsSuccessful();
    self::assertNull($this->client->getCookieJar()->get(DemoCopyListener::COOKIE));
  }

  /**
   * testEachCopyHasItsSession
   * With the same cookie, the showcase would remove the session of the workshop.
   *
   * @return void
   */
  public function testEachCopyHasItsSession(): void
  {
    $names = [];
    foreach ([DemoCopy::SHOWCASE, DemoCopy::WORKSHOP] as $copy)
    {
      $_SERVER['APP_DEMO_COPY'] = $copy;
      $this->startClient();
      $names[] = $this->sessionName();
    }
    self::assertSame(['austral_demo_session_showcase', 'austral_demo_session_workshop'], $names);

    unset($_SERVER['APP_DEMO_COPY']);
    $this->startClient();
    self::assertSame('austral_demo_session_', $this->sessionName());
  }

  /**
   * refusedProvider
   *
   * @return iterable<string, array{string, string, string}> copy, database, message
   */
  public static function refusedProvider(): iterable
  {
    yield 'one copy' => ['', 'reference', 'APP_DEMO_COPY'];
    yield 'showcase' => [DemoCopy::SHOWCASE, 'reference', 'APP_DEMO_COPY'];
    yield 'no database' => [DemoCopy::WORKSHOP, '', 'APP_DEMO_REFERENCE_DATABASE'];
    yield 'not a name' => [DemoCopy::WORKSHOP, 'a`; DROP', 'APP_DEMO_REFERENCE_DATABASE'];
    yield 'no folder' => [DemoCopy::WORKSHOP, 'reference', 'APP_DEMO_REFERENCE_DIR'];
  }

  /**
   * sessionName
   *
   * @return string
   */
  private function sessionName(): string
  {
    $options = self::getContainer()->getParameter('session.storage.options');
    self::assertIsArray($options);

    return (string) $options['name'];
  }

  /**
   * testTheResetIsRefused
   * Before the site is closed: nothing changes.
   *
   * @param string $copy
   * @param string $database
   * @param string $message
   *
   * @return void
   */
  #[DataProvider('refusedProvider')]
  public function testTheResetIsRefused(string $copy, string $database, string $message): void
  {
    $_SERVER['APP_DEMO_COPY'] = $copy;
    $_SERVER['APP_DEMO_REFERENCE_DATABASE'] = $database;
    $this->startClient();
    $tester = new CommandTester(self::getContainer()->get(DemoResetCommand::class));
    self::assertSame(Command::FAILURE, $tester->execute([]));
    self::assertStringContainsString($message, $tester->getDisplay());
    self::assertFalse(self::getContainer()->get('austral.http.site_closure')->isClosed());
  }

  /**
   * workshopPath
   *
   * @return string
   */
  private function workshopPath(): string
  {
    $link = $this->client->request('GET', '/fr/ateliers')->filter('main a[href^="/fr/ateliers/"]');
    self::assertGreaterThan(0, $link->count());

    return (string) $link->first()->attr('href');
  }
}
