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

namespace App\Website;

use App\Booking\BookingManager;
use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Chef;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\Tag;
use App\Entity\Workshop;
use App\Entity\WorkshopSession;
use App\Enum\BookingStatus;
use App\Enum\RecipeLevel;
use App\Enum\TileColor;
use App\Website\Exception\WebsiteException;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\TrashBundle\Filter\FilterScope;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Catalog Installer.
 *
 * The recipes, the workshops with their sessions and their example bookings, and the articles, from the files of content/. An
 * object that exists, even in the trash, is not changed: it belongs to the back office. The dates of the sessions are a number of
 * days from today: resetDates() moves them to the current day.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class CatalogInstaller
{
  /**
   * Seats of the example bookings, in turn.
   */
  private const array SEATS = [2, 1, 3, 2, 1, 4];

  /**
   * CatalogInstaller constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param FilterScope            $filterScope
   * @param BlockInstaller         $blockInstaller
   * @param BookingManager         $bookingManager
   * @param ContentFiles           $files
   * @param ClockInterface         $clock
   * @param list<string>           $languages      the first one is the referent of the translations
   */
  public function __construct(
    private EntityManagerInterface $entityManager,
    #[Autowire(service: FilterScope::class)] private FilterScope $filterScope,
    private BlockInstaller $blockInstaller,
    private BookingManager $bookingManager,
    private ContentFiles $files,
    private ClockInterface $clock,
    #[Autowire('%austral_admin.languages.content%')] private array $languages,
  ) {
  }

  /**
   * install
   *
   * @return array<string, int> number of objects created, by file
   */
  public function install(): array
  {
    return [
      'categories' => \count($this->create('categories', Category::class, $this->category(...))),
      'tags' => \count($this->create('tags', Tag::class, $this->tag(...))),
      'chefs' => \count($this->create('chefs', Chef::class, $this->chef(...))),
      'recipes' => \count($this->create('recipes', Recipe::class, $this->recipe(...))),
      'workshops' => \count($this->create('workshops', Workshop::class, $this->workshop(...))),
      'sessions' => $this->createSessions(),
      'articles' => $this->createArticles(),
    ];
  }

  /**
   * resetDates
   * The sessions of the files and their bookings are moved to the current day. A session deleted in the back office is not created
   * again.
   *
   * @return int number of sessions moved
   */
  public function resetDates(): int
  {
    $count = 0;
    foreach ($this->sessionRows() as $id => [, $row])
    {
      $session = $this->entityManager->find(WorkshopSession::class, $id);
      if (null !== $session)
      {
        $this->date($session, $row);
        ++$count;
      }
    }
    $this->entityManager->flush();

    return $count;
  }

  /**
   * category
   *
   * @param Category              $category
   * @param array<string, string> $values
   * @param int                   $position
   *
   * @return void
   */
  private function category(Category $category, array $values, int $position): void
  {
    $category->setPosition($position);
    $this->translate($category, $values, static fn (string $name): Category => $category->setName($name));
  }

  /**
   * tag
   *
   * @param Tag                   $tag
   * @param array<string, string> $values
   *
   * @return void
   */
  private function tag(Tag $tag, array $values): void
  {
    $tag->setColor($values['color']);
    $this->translate($tag, $values, static fn (string $name): Tag => $tag->setName($name));
  }

  /**
   * chef
   *
   * @param Chef                 $chef
   * @param array<string, mixed> $values
   * @param int                  $position
   *
   * @return void
   */
  private function chef(Chef $chef, array $values, int $position): void
  {
    $chef->setName($values['name'])
      ->setColor(TileColor::from($values['color']))
      ->setIsPublished(true)
      ->setPosition($position);
    $this->translate($chef, $values, static fn (array $texts): Chef => $chef->setShort($texts['short'])->setBiography($texts['biography']));
    $this->files->upload($chef, $values['image']);
  }

  /**
   * recipe
   *
   * @param Recipe               $recipe
   * @param array<string, mixed> $values
   * @param int                  $position
   *
   * @return void
   */
  private function recipe(Recipe $recipe, array $values, int $position): void
  {
    $recipe->setCategory($this->get(Category::class, $values['category']))
      ->setChef($this->get(Chef::class, $values['chef']))
      ->setLevel(RecipeLevel::from($values['level']))
      ->setDuration($values['duration'])
      ->setServings($values['servings'])
      ->setColor(TileColor::from($values['color']))
      ->setIsPublished($values['published'])
      ->setIsFeatured($values['featured'] ?? false)
      ->setPublishedAt($this->today()->modify("-{$position} days"))
      ->setPosition($position);
    foreach ($values['tags'] ?? [] as $tag)
    {
      $recipe->addTag($this->get(Tag::class, $tag));
    }
    $this->translate($recipe, $values, static function (array $texts) use ($recipe): void {
      $recipe->setTitle($texts['title'])->setSummary($texts['summary'])->setImageAlt($texts['alt'])->setContent($texts['content']);
      foreach ($texts['ingredients'] as [$quantity, $unit, $name])
      {
        $recipe->addIngredient(new RecipeIngredient()->setQuantity(null !== $quantity ? (string) $quantity : null)->setUnit($unit)->setName($name));
      }
    });
    $this->files->upload($recipe, $values['image']);
  }

  /**
   * workshop
   *
   * @param Workshop             $workshop
   * @param array<string, mixed> $values
   * @param int                  $position
   *
   * @return void
   */
  private function workshop(Workshop $workshop, array $values, int $position): void
  {
    $workshop->setChef($this->get(Chef::class, $values['chef']))
      ->setPrice((string) $values['price'])
      ->setColor(TileColor::from($values['color']))
      ->setIsPublished(true)
      ->setPosition($position);
    foreach ($values['recipes'] ?? [] as $recipe)
    {
      $workshop->addRecipe($this->get(Recipe::class, $recipe));
    }
    $this->translate($workshop, $values, static fn (array $texts): Workshop => $workshop->setTitle($texts['title'])->setSummary($texts['summary'])->setContent($texts['content'])->setImageAlt($texts['alt']));
    $this->files->upload($workshop, $values['image']);
  }

  /**
   * article
   *
   * @param Article              $article
   * @param array<string, mixed> $values
   *
   * @return void
   */
  private function article(Article $article, array $values): void
  {
    $article->setChef($this->get(Chef::class, $values['chef']))
      ->setColor(TileColor::from($values['color']))
      ->setIsPublished(true)
      ->setPublishedAt($this->today()->modify("-{$values['days_ago']} days"));
    $this->translate($article, $values, static fn (array $texts): Article => $article->setTitle($texts['title'])->setSummary($texts['summary'])->setImageAlt($texts['alt']));
    $this->files->upload($article, $values['image']);
  }

  /**
   * createSessions
   * With their example bookings, by BookingManager as those of the site.
   *
   * @return int number of sessions created
   */
  private function createSessions(): int
  {
    $firstnames = array_values($this->files->read('firstnames'));
    $count = 0;
    $booked = 0;
    foreach ($this->sessionRows() as $id => [$workshop, $row])
    {
      if ($this->exists(WorkshopSession::class, $id))
      {
        continue;
      }
      $session = new WorkshopSession();
      $session->setId($id);
      $session->setWorkshop($this->get(Workshop::class, $workshop))->setCapacity($row['capacity']);
      $this->date($session, $row);
      $this->entityManager->persist($session);
      $this->entityManager->flush();
      for ($left = $row['taken'] ?? 0; $left > 0; $left -= $seats)
      {
        $seats = min($left, self::SEATS[$booked % \count(self::SEATS)]);
        $booking = $this->bookingManager->book($session, $firstnames[$booked % \count($firstnames)], $seats);
        if (0 !== $booked % 3)
        {
          $this->bookingManager->changeStatus($booking, BookingStatus::Confirmed);
        }
        $session->getBookings()->add($booking);
        ++$booked;
      }
      $this->date($session, $row);
      $this->entityManager->flush();
      ++$count;
    }

    return $count;
  }

  /**
   * createArticles
   * Their blocks come after all of them: an article can have a link to another one.
   *
   * @return int number of articles created
   */
  private function createArticles(): int
  {
    $articles = $this->create('articles', Article::class, $this->article(...));
    $contents = $this->files->read('articles');
    foreach ($articles as $key => $article)
    {
      foreach ($this->languages as $language)
      {
        $translate = $article->getTranslateByLanguage($language);
        if ($translate instanceof ComponentsInterface)
        {
          $this->blockInstaller->install($translate, $contents[$key][$language]['blocks']);
        }
      }
    }

    return \count($articles);
  }

  /**
   * create
   * The objects of a file that do not exist.
   *
   * @template T of EntityInterface
   *
   * @param string                                       $name
   * @param class-string<T>                              $class
   * @param \Closure(T, array<string, mixed>, int): void $fill  gives its values to a new object, with its position in the file
   *
   * @return array<string, T> objects created, by key
   */
  private function create(string $name, string $class, \Closure $fill): array
  {
    $created = [];
    $position = 0;
    foreach ($this->files->read($name) as $key => $values)
    {
      ++$position;
      $id = $this->id($class, (string) $key);
      if ($this->exists($class, $id))
      {
        continue;
      }
      $object = new $class();
      $object->setId($id);
      $fill($object, $values, $position);
      $this->entityManager->persist($object);
      $created[(string) $key] = $object;
    }
    $this->entityManager->flush();

    return $created;
  }

  /**
   * translate
   *
   * @param TranslateMasterInterface<object> $object
   * @param array<string, mixed>             $values
   * @param \Closure(mixed): mixed           $fill   writes the texts of the current language
   *
   * @return void
   *
   * @throws WebsiteException when a language is missing
   */
  private function translate(TranslateMasterInterface $object, array $values, \Closure $fill): void
  {
    foreach ($this->languages as $language)
    {
      $texts = $values[$language] ?? throw new WebsiteException(\sprintf('The object "%s" has no text in "%s".', $object->getId(), $language));
      $object->setCurrentLanguage($language);
      $object->createNewTranslateByLanguage();
      $fill($texts);
    }
  }

  /**
   * sessionRows
   *
   * @return iterable<string, array{string, array{day: int, time: string, hours: int|float, capacity: int, taken?: int}}> key of the workshop and values of the session, by id
   */
  private function sessionRows(): iterable
  {
    foreach ($this->files->read('workshops') as $workshop => $values)
    {
      foreach ($values['sessions'] ?? [] as $index => $row)
      {
        yield $this->id(WorkshopSession::class, "{$workshop}/{$index}") => [(string) $workshop, $row];
      }
    }
  }

  /**
   * date
   * The dates of a session, and those of its bookings: one each day before today.
   *
   * @param WorkshopSession                                                             $session
   * @param array{day: int, time: string, hours: int|float, capacity: int, taken?: int} $row
   *
   * @return void
   */
  private function date(WorkshopSession $session, array $row): void
  {
    $startAt = $this->today()->modify(\sprintf('%+d days %s', $row['day'], $row['time']));
    $session->setStartAt($startAt)->setEndAt($startAt->modify(\sprintf('+%d minutes', 60 * $row['hours'])));
    $created = \DateTime::createFromImmutable($this->clock->now());
    foreach ($session->getBookings() as $booking)
    {
      $booking->setCreated(clone $created->modify('-1 day'));
    }
  }

  /**
   * get
   *
   * @template T of EntityInterface
   *
   * @param class-string<T> $class
   * @param string          $key
   *
   * @return T
   *
   * @throws WebsiteException when the object does not exist
   */
  private function get(string $class, string $key): object
  {
    return $this->entityManager->find($class, $this->id($class, $key))
      ?? throw new WebsiteException(\sprintf('The object "%s" (%s) does not exist.', $key, $class));
  }

  /**
   * exists
   *
   * @param class-string $class
   * @param string       $id
   *
   * @return bool true for an object in the trash too
   */
  private function exists(string $class, string $id): bool
  {
    return $this->filterScope->withTrash(fn (): bool => null !== $this->entityManager->find($class, $id));
  }

  /**
   * id
   *
   * @param class-string $class
   * @param string       $key
   *
   * @return string
   */
  private function id(string $class, string $key): string
  {
    return ContentId::of(substr((string) strrchr($class, '\\'), 1), $key);
  }

  /**
   * today
   *
   * @return \DateTimeImmutable at midnight
   */
  private function today(): \DateTimeImmutable
  {
    return $this->clock->now()->setTime(0, 0);
  }
}
