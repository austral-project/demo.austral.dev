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

namespace App\Tests\Command;

use App\Booking\BookingManager;
use App\Command\InstallCommand;
use App\Demo\DemoAccountInstaller;
use App\Entity\Article;
use App\Entity\Austral\ContentBlockBundle\Component;
use App\Entity\Austral\ContentBlockBundle\EditorComponent;
use App\Entity\Austral\ContentBlockBundle\Navigation;
use App\Entity\Austral\DomainBundle\Domain;
use App\Entity\Austral\WebsiteBundle\Page;
use App\Entity\Booking;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\WorkshopSession;
use App\Tests\Website\WebsiteTestCase;
use App\Website\BlockInstaller;
use App\Website\CatalogInstaller;
use App\Website\ComponentInstaller;
use App\Website\ContentFiles;
use App\Website\ContentId;
use App\Website\SeoInstaller;
use App\Website\SiteInstaller;
use Austral\DomainBundle\EntityManager\DomainEntityManager;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Upload\FileUploader;
use Austral\EntityFileBundle\File\Upload\PendingFileRegistry;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\TrashBundle\Filter\FilterScope;
use Austral\TrashBundle\Trash\TrashManager;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * The site is created once, then belongs to the back office.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(BlockInstaller::class)]
#[CoversClass(CatalogInstaller::class)]
#[CoversClass(ComponentInstaller::class)]
#[CoversClass(ContentFiles::class)]
#[CoversClass(ContentId::class)]
#[CoversClass(InstallCommand::class)]
#[CoversClass(SiteInstaller::class)]
final class InstallCommandTest extends WebsiteTestCase
{
  use ClockSensitiveTrait;

  private const array ENTITIES = [Article::class, Booking::class, Component::class, Domain::class, EditorComponent::class, Navigation::class, Page::class, Recipe::class, RecipeIngredient::class, WorkshopSession::class];

  /**
   * testTheContentIsCreatedOnce
   *
   * @return void
   */
  public function testTheContentIsCreatedOnce(): void
  {
    $counts = $this->counts();
    self::assertSame(3, $counts[Recipe::class]);
    self::assertSame(2, $counts[WorkshopSession::class]);
    $this->persist($this->content(Recipe::class, 'test-tart')->setCurrentLanguage('fr')->setTitle('Changée'));

    self::assertDoesNotMatchRegularExpression('/: [1-9]\d* created/', $this->install());
    self::assertSame($counts, $this->counts());
    self::assertSame('Changée', $this->content(Recipe::class, 'test-tart')->setCurrentLanguage('fr')->getTitle());
  }

  /**
   * testARecipeInTheTrashIsNotCreatedAgain
   *
   * @return void
   */
  public function testARecipeInTheTrashIsNotCreatedAgain(): void
  {
    self::getContainer()->get(TrashManager::class)->trash($this->content(Recipe::class, 'test-stew'));
    $this->entityManager()->clear();
    self::assertStringContainsString('Recipes: 0 created.', $this->install());
    self::assertSame(2, $this->counts()[Recipe::class]);
  }

  /**
   * testAPageInTheTrashIsNotCreatedAgain
   *
   * @return void
   */
  public function testAPageInTheTrashIsNotCreatedAgain(): void
  {
    $pages = $this->entityManager()->getRepository(Page::class);
    $count = $pages->count([]);
    self::getContainer()->get(TrashManager::class)->trash($pages->findOneBy(['keyname' => 'magazine']) ?? self::fail('The page does not exist.'));
    $this->entityManager()->clear();
    self::assertStringContainsString('Pages: 0 created.', $this->install());
    self::assertSame($count - 1, $pages->count([]));
  }

  /**
   * invalidProvider
   *
   * @return iterable<string, array{string, string, string, string}> file, text replaced, new text, message
   */
  public static function invalidProvider(): iterable
  {
    yield 'an image, before anything is written' => ['articles', 'image: tile.webp', 'image: missing.webp', 'missing.webp'];
    yield 'a group of the SEO' => ['seo', 'recipes:', 'unknown:', 'The group "unknown" of the SEO is unknown.'];
    yield 'the last navigation, once the rest is written' => ['navigations', 'label: Recipes, page: recipes } } ] } } ] }', 'label: Recipes, page: missing } } ] } } ] }', 'The page "missing" does not exist.'];
    yield 'the blocks of the homepage' => ['pages', 'component: site-action', 'component: site-missing', 'site-missing'];
  }

  /**
   * testAnInstallationThatFailsCanBeRunAgain
   * Nothing is left of the first one: no row, no image. The second one creates the whole site.
   *
   * @param string $file
   * @param string $search
   * @param string $replace
   * @param string $message
   *
   * @return void
   */
  #[DataProvider('invalidProvider')]
  public function testAnInstallationThatFailsCanBeRunAgain(string $file, string $search, string $replace, string $message): void
  {
    $expected = $this->counts();
    $this->uninstall();
    $this->startClient();
    $this->createDatabase();
    $files = $this->uploads();
    $directory = sys_get_temp_dir().'/'.uniqid('demo-content');
    $filesystem = new Filesystem();
    $filesystem->mirror(\dirname(__DIR__).'/Fixtures/content', $directory);
    $content = (string) file_get_contents("{$directory}/{$file}.yaml");
    self::assertStringContainsString($search, $content);
    file_put_contents("{$directory}/{$file}.yaml", str_replace($search, $replace, $content));
    try
    {
      $tester = new CommandTester($this->command($directory));
      self::assertSame(Command::FAILURE, $tester->execute([]));
    }
    finally
    {
      $filesystem->remove($directory);
    }
    self::assertStringContainsString($message, preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
    // End of the command
    self::getContainer()->get(PendingFileRegistry::class)->reset();
    $this->startClient();
    self::assertSame([0], array_values(array_unique($this->counts())));
    self::assertSame($files, $this->uploads());

    $this->install();
    self::assertSame($expected, $this->counts());
    self::assertCount(2, $this->client->request('GET', '/fr')->filter('.hero, .recipes'));
    self::assertResponseIsSuccessful();
  }

  /**
   * testTheDayIsTheOneOfParis
   * At 23:30 in UTC, it is already the next day.
   *
   * @return void
   */
  public function testTheDayIsTheOneOfParis(): void
  {
    foreach (['2027-01-14 23:30' => '2027-01-25T14:00:00+01:00', '2027-06-14 22:30' => '2027-06-25T14:00:00+02:00', '2027-03-20 12:00' => '2027-03-30T14:00:00+02:00'] as $now => $startAt)
    {
      self::mockTime(new \DateTimeImmutable($now, new \DateTimeZone('UTC'))->setTimezone(new \DateTimeZone(date_default_timezone_get())));
      $this->install(['--reset-dates' => true]);
      self::assertSame($startAt, $this->content(WorkshopSession::class, 'test-workshop/0')->getStartAt()?->format(\DATE_ATOM));
    }
  }

  /**
   * testTheExampleBookings
   *
   * @return void
   */
  public function testTheExampleBookings(): void
  {
    $sessions = $this->entityManager()->getRepository(WorkshopSession::class)->findBy([], ['startAt' => 'ASC']);
    self::assertSame([4, 5], array_map(static fn (WorkshopSession $session): int => $session->getSeatsTaken(), $sessions));
    self::assertSame(new \DateTimeImmutable('+10 days')->format('Y-m-d 14:00'), $sessions[0]->getStartAt()?->format('Y-m-d H:i'));
    self::assertSame('21:00', $sessions[1]->getEndAt()?->format('H:i'));
  }

  /**
   * testTheDatesAreReset
   * Nothing is created: the bookings stay, with the dates of the current day.
   *
   * @return void
   */
  public function testTheDatesAreReset(): void
  {
    $counts = $this->counts();
    foreach ($this->entityManager()->getRepository(WorkshopSession::class)->findAll() as $session)
    {
      $session->setStartAt(new \DateTimeImmutable('-5 days'));
    }
    foreach ($this->entityManager()->getRepository(Booking::class)->findAll() as $booking)
    {
      $booking->setCreated(new \DateTime('-50 days'));
    }
    $this->entityManager()->flush();
    $this->entityManager()->clear();

    self::assertStringContainsString('2 sessions moved.', $this->install(['--reset-dates' => true]));
    self::assertSame($counts, $this->counts());
    $this->testTheExampleBookings();
    foreach ($this->entityManager()->getRepository(Booking::class)->findAll() as $booking)
    {
      self::assertGreaterThan(new \DateTime('-10 days'), $booking->getCreated());
    }
  }

  /**
   * testTheDatesFollowTheClock
   * A month later, the same bookings are in sessions to come. A session of the back office keeps its date, one in the trash stays there.
   *
   * @return void
   */
  public function testTheDatesFollowTheClock(): void
  {
    $own = $this->createSession();
    $startAt = $own->getStartAt()?->format('Y-m-d H:i');
    $trashed = $this->content(WorkshopSession::class, 'test-workshop/1');
    foreach ($trashed->getBookings() as $booking)
    {
      $this->entityManager()->remove($booking);
    }
    $this->entityManager()->flush();
    $this->entityManager()->clear();
    self::getContainer()->get(TrashManager::class)->trash($this->content(WorkshopSession::class, 'test-workshop/1'));
    $this->entityManager()->clear();
    $counts = $this->counts();

    $clock = self::mockTime('+30 days');
    self::assertStringContainsString('1 sessions moved.', $this->install(['--reset-dates' => true]));
    self::assertSame($counts, $this->counts());
    $session = $this->content(WorkshopSession::class, 'test-workshop/0');
    self::assertSame($clock->now()->modify('+10 days')->format('Y-m-d 14:00'), $session->getStartAt()?->format('Y-m-d H:i'));
    self::assertSame(4, $session->getSeatsTaken());
    self::assertSame($startAt, $this->reload($own)->getStartAt()?->format('Y-m-d H:i'));
  }

  /**
   * testTheHostOfTheProductionIsNotChanged
   *
   * @return void
   */
  public function testTheHostOfTheProductionIsNotChanged(): void
  {
    $this->expectException(InvalidOptionException::class);
    $this->install(['--host' => 'demo.austral.test']);
  }

  /**
   * command
   * The command with other contents.
   *
   * @param string $directory
   *
   * @return InstallCommand
   */
  private function command(string $directory): InstallCommand
  {
    $container = self::getContainer();
    $entityManager = $this->entityManager();
    $filterScope = $container->get(FilterScope::class);
    $files = new ContentFiles($container->get(Mapping::class), $container->get(FileUploader::class), $directory, \dirname(__DIR__).'/Fixtures/images');
    $blocks = new BlockInstaller($entityManager, $files);

    return new InstallCommand(
      $entityManager,
      $container->get(ComponentInstaller::class),
      new SiteInstaller($entityManager, $container->get(DomainEntityManager::class), $container->get(PageEntityManager::class), $filterScope, $blocks, $files, 'prod', ['fr', 'en']),
      new CatalogInstaller($entityManager, $filterScope, $blocks, $container->get(BookingManager::class), $files, Clock::get(), ['fr', 'en']),
      new SeoInstaller($entityManager, $filterScope, $files),
      $container->get(DemoAccountInstaller::class),
      $files,
      $container->get(UrlIndex::class),
      'prod',
    );
  }

  /**
   * uploads
   *
   * @return list<string> files of public/uploads
   */
  private function uploads(): array
  {
    $directory = \dirname(__DIR__, 2).'/public/uploads';

    return is_dir($directory) ? array_keys(iterator_to_array(new Finder()->files()->in($directory)->sortByName())) : [];
  }

  /**
   * counts
   *
   * @return array<class-string, int>
   */
  private function counts(): array
  {
    return array_combine(self::ENTITIES, array_map(fn (string $class): int => $this->entityManager()->getRepository($class)->count([]), self::ENTITIES));
  }
}
