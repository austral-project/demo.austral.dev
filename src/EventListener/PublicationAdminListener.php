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
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\ListBundle\Column\ChoicesColumn;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Publication Admin Listener.
 *
 * The status that seo-bundle adds to the forms and to the lists is removed from the modules whose entity has its own field isPublished:
 * the URLs follow it (App\EventListener\PublicationListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PublicationAdminListener
{
  /**
   * After the listeners of seo-bundle.
   */
  private const int PRIORITY = -10;

  /**
   * onForm
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: AdminEvents::FORM_CONFIGURE, priority: self::PRIORITY)]
  public function onForm(FormAdminEvent $event): void
  {
    if ($event->getObject() instanceof PublishedInterface)
    {
      $event->getMapper()->remove('urlParameterStatus');
    }
  }

  /**
   * onQuickForm
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: AdminEvents::FORM_QUICK_CONFIGURE, priority: self::PRIORITY)]
  public function onQuickForm(FormAdminEvent $event): void
  {
    if ($event->getObject() instanceof PublishedInterface)
    {
      foreach ($event->getMapper()->getSubMappers() as $mapper)
      {
        $mapper->remove('status');
      }
    }
  }

  /**
   * onList
   *
   * @param ListAdminEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: AdminEvents::LIST_CONFIGURE, priority: self::PRIORITY)]
  public function onList(ListAdminEvent $event): void
  {
    $column = $event->getLanguagesColumn();
    if (null === $column || !is_a((string) $event->getModule()->getEntityClass(), PublishedInterface::class, true))
    {
      return;
    }
    foreach ($column->getLanguages() as $language)
    {
      $status = $column->getStatus($language);
      if (null !== $status)
      {
        // Read only
        $column->setStatus($language, new ChoicesColumn($status->getName(), ['url' => null, 'granted' => false] + $status->getOptions()));
      }
    }
  }

  /**
   * onFilter
   *
   * @param FilterAdminEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: AdminEvents::FILTER_CONFIGURE, priority: self::PRIORITY)]
  public function onFilter(FilterAdminEvent $event): void
  {
    if (is_a((string) $event->getModule()->getEntityClass(), PublishedInterface::class, true))
    {
      $event->getMapper()->filter()->remove('urlStatus');
    }
  }
}
