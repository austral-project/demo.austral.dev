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

namespace App\EventListener;

use App\Entity\Interfaces\PublishedInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Publication Listener.
 *
 * The URLs of a recipe, a workshop or an article follow its field isPublished, in every language and whatever saves it: a form, the
 * list, a batch action, the installation, or the module of the URLs. Not published, its URLs are drafts: the visitor gets a 404,
 * a person connected to the back office sees the page.
 *
 * onFlush comes after the listener of seo-bundle (priority 0), which creates the URLs in the same flush.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsDoctrineListener(event: Events::onFlush, priority: -5)]
#[AsDoctrineListener(event: Events::postFlush, priority: -5)]
final class PublicationListener implements ResetInterface
{
  /**
   * @var bool the status of a URL changed in the flush
   */
  private bool $isChanged = false;

  /**
   * PublicationListener constructor
   *
   * @param UrlIndex<object> $urlIndex
   */
  public function __construct(private readonly UrlIndex $urlIndex)
  {
  }

  /**
   * onFlush
   *
   * @param OnFlushEventArgs $args
   *
   * @return void
   */
  public function onFlush(OnFlushEventArgs $args): void
  {
    $entityManager = $args->getObjectManager();
    $unitOfWork = $entityManager->getUnitOfWork();
    $scheduled = [...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates()];
    $urlParameters = [];
    foreach ($scheduled as $entity)
    {
      if ($entity instanceof UrlParameterInterface)
      {
        $urlParameters[$entity->getId()] = $entity;
      }
    }
    foreach ($scheduled as $entity)
    {
      $object = $entity instanceof TranslateChildInterface ? $entity->getMaster() : $entity;
      if ($object instanceof PublishedInterface)
      {
        foreach ($this->findUrlParameters($entityManager, $object) as $urlParameter)
        {
          $urlParameters[$urlParameter->getId()] = $urlParameter;
        }
      }
    }
    foreach ($urlParameters as $urlParameter)
    {
      $this->apply($entityManager, $urlParameter);
    }
    if ($this->isChanged)
    {
      $this->urlIndex->invalidate();
    }
  }

  /**
   * postFlush
   *
   * @return void
   */
  public function postFlush(): void
  {
    if ($this->isChanged)
    {
      $this->urlIndex->invalidate();
    }
    $this->isChanged = false;
  }

  /**
   * onDuplicate
   * A copy is not published before it is changed.
   *
   * @param EntityManagerEvent<object> $event
   *
   * @return void
   */
  #[AsEventListener(event: EntityManagerEvent::EVENT_DUPLICATE)]
  public function onDuplicate(EntityManagerEvent $event): void
  {
    $copy = $event->getObject();
    if ($copy instanceof PublishedInterface)
    {
      $copy->setIsPublished(false);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->isChanged = false;
  }

  /**
   * apply
   *
   * @param EntityManagerInterface        $entityManager
   * @param UrlParameterInterface<object> $urlParameter
   *
   * @return void
   */
  private function apply(EntityManagerInterface $entityManager, UrlParameterInterface $urlParameter): void
  {
    $class = $urlParameter->getObjectClass();
    $object = null !== $class && is_a($class, PublishedInterface::class, true) ? $this->findObject($entityManager, $class, (string) $urlParameter->getObjectId()) : null;
    if (null === $object)
    {
      return;
    }
    $status = $object->getIsPublished() ? PublicationStatus::Published : PublicationStatus::Draft;
    if ($status !== $urlParameter->getStatus())
    {
      $urlParameter->setStatus($status);
      $entityManager->getUnitOfWork()->recomputeSingleEntityChangeSet($entityManager->getClassMetadata($urlParameter::class), $urlParameter);
      $this->isChanged = true;
    }
  }

  /**
   * findObject
   * A new object is not in the database yet.
   *
   * @param EntityManagerInterface           $entityManager
   * @param class-string<PublishedInterface> $class
   * @param string                           $id
   *
   * @return PublishedInterface|null
   */
  private function findObject(EntityManagerInterface $entityManager, string $class, string $id): ?PublishedInterface
  {
    return array_find(
      $entityManager->getUnitOfWork()->getScheduledEntityInsertions(),
      static fn (object $entity): bool => $entity instanceof $class && $id === $entity->getId(),
    ) ?? $entityManager->find($class, $id);
  }

  /**
   * findUrlParameters
   * The URLs saved of an object.
   *
   * @param EntityManagerInterface $entityManager
   * @param PublishedInterface     $object
   *
   * @return list<UrlParameterInterface<object>>
   */
  private function findUrlParameters(EntityManagerInterface $entityManager, PublishedInterface $object): array
  {
    return $entityManager->getRepository(UrlParameterInterface::class)->findBy(['objectClass' => $entityManager->getClassMetadata($object::class)->getName(), 'objectId' => $object->getId()]);
  }
}
