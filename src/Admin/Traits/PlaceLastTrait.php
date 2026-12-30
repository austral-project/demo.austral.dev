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

namespace App\Admin\Traits;

use App\Entity\Interfaces\SortedInterface;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FormAdminEvent;

/**
 * Place Last Trait.
 *
 * For the modules sorted by hand: a new entity comes after the others.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait PlaceLastTrait
{
  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [AdminEvents::FORM_SAVE_BEFORE => 'placeLast'];
  }

  /**
   * placeLast
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  protected function placeLast(FormAdminEvent $event): void
  {
    $object = $event->getObject();
    if ($event->isCreate() && $object instanceof SortedInterface)
    {
      $object->setPosition($event->getModule()->getEntityManager()->countAll() + 1);
    }
  }
}
