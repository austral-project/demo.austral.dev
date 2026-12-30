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

namespace App\Tests\Support;

use App\Entity\Booking;
use App\Entity\Category;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\Workshop;
use App\Entity\WorkshopSession;
use App\Enum\BookingStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * The database of a test, empty, and the objects put in it without the rules of the application.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait DatabaseTrait
{
  /**
   * createDatabase
   * The schema comes from the entities: no migration is needed.
   *
   * @return void
   */
  protected function createDatabase(): void
  {
    $entityManager = $this->entityManager();
    $path = $entityManager->getConnection()->getParams()['path'] ?? self::fail('The tests need the SQLite file of .env.test.');
    if (is_file($path))
    {
      unlink($path);
    }
    $entityManager->getConfiguration()->setUseSchemaEditorApi(true);
    new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
  }

  /**
   * entityManager
   *
   * @return EntityManagerInterface
   */
  protected function entityManager(): EntityManagerInterface
  {
    return self::getContainer()->get(EntityManagerInterface::class);
  }

  /**
   * persist
   *
   * @template T of object
   *
   * @param T $object
   *
   * @return T
   */
  protected function persist(object $object): object
  {
    $this->entityManager()->persist($object);
    $this->entityManager()->flush();

    return $object;
  }

  /**
   * reload
   * The object as it is in the database.
   *
   * @template T of object
   *
   * @param T $object
   *
   * @return T
   */
  protected function reload(object $object): object
  {
    $this->entityManager()->clear();

    return $this->entityManager()->find($object::class, $object->getId()) ?? self::fail('The object is not in the database.');
  }

  /**
   * createSession
   *
   * @param int    $capacity
   * @param string $startAt  relative to the current time of the clock of PHP
   *
   * @return WorkshopSession
   */
  protected function createSession(int $capacity = 10, string $startAt = '+10 days'): WorkshopSession
  {
    $workshop = new Workshop()->setCurrentLanguage('fr')->setTitle('Atelier pain');
    $this->persist($workshop);
    $start = new \DateTimeImmutable($startAt);

    return $this->persist(new WorkshopSession()->setWorkshop($workshop)->setCapacity($capacity)->setStartAt($start)->setEndAt($start->modify('+2 hours')));
  }

  /**
   * createBooking
   *
   * @param WorkshopSession $session
   * @param int             $seats
   * @param BookingStatus   $status
   *
   * @return Booking
   */
  protected function createBooking(WorkshopSession $session, int $seats = 1, BookingStatus $status = BookingStatus::Pending): Booking
  {
    return $this->persist(new Booking()->setSession($session)->setFirstname('Camille')->setSeats($seats)->setStatus($status)->setReference(strtoupper(bin2hex(random_bytes(4)))));
  }

  /**
   * createRecipe
   * In French and in English, with its ingredients in each language.
   *
   * @return Recipe
   */
  protected function createRecipe(): Recipe
  {
    $category = $this->persist(new Category()->setCurrentLanguage('fr')->setName('Desserts'));
    $recipe = new Recipe()->setCurrentLanguage('fr')->setTitle('Tarte aux pommes')->setCategory($category)->setPosition(1);
    $recipe->addIngredient(new RecipeIngredient()->setName('Pommes')->setPosition(1)->setQuantity('4.00'));
    $recipe->addIngredient(new RecipeIngredient()->setName('Farine')->setPosition(2)->setQuantity('250.00')->setUnit('g'));
    $recipe->setCurrentLanguage('en')->createNewTranslateByLanguage();
    $recipe->setTitle('Apple pie');
    $recipe->addIngredient(new RecipeIngredient()->setName('Apples')->setPosition(1)->setQuantity('4.00'));

    return $this->persist($recipe);
  }
}
