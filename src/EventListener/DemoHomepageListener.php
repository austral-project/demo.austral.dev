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

use App\Demo\DemoAccount;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Demo Homepage Listener.
 *
 * The homepage stays published when a visitor of the demo changes its status: without it, the site answers 404 to everyone until
 * the next reset. Done when the URLs are saved, so for every page of the back office that changes a status (form of the page, form
 * and list of the URLs). The rest of the form is saved, and a message says why the status is back.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 1024)]
final readonly class DemoHomepageListener
{
  /**
   * Path of the URL of a homepage.
   */
  private const string HOMEPAGE = '';

  /**
   * DemoHomepageListener constructor
   *
   * @param DemoAccount  $account
   * @param RequestStack $requestStack
   */
  public function __construct(
    private DemoAccount $account,
    private RequestStack $requestStack,
  ) {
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
    $manager = $args->getObjectManager();
    $unitOfWork = $manager->getUnitOfWork();
    $isRestored = false;
    foreach ($unitOfWork->getScheduledEntityUpdates() as $entity)
    {
      if (!$entity instanceof UrlParameterInterface || self::HOMEPAGE !== $entity->getPath() || $entity->isPublished()
        || !isset($unitOfWork->getEntityChangeSet($entity)['status']) || null === $this->account->current())
      {
        continue;
      }
      $entity->setStatus(PublicationStatus::Published);
      $unitOfWork->recomputeSingleEntityChangeSet($manager->getClassMetadata($entity::class), $entity);
      $isRestored = true;
    }
    if ($isRestored)
    {
      $this->warn();
    }
  }

  /**
   * warn
   * The message is translated by the layout of the back office.
   *
   * @return void
   */
  private function warn(): void
  {
    $request = $this->requestStack->getCurrentRequest();
    $session = null !== $request && $request->hasSession() ? $request->getSession() : null;
    if ($session instanceof FlashBagAwareSessionInterface)
    {
      $session->getFlashBag()->add('warning', 'demo.homepage');
    }
  }
}
