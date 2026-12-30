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

use App\Entity\WorkshopSession;
use App\EntityManager\BookingEntityManager;
use Austral\TrashBundle\Event\TrashEvent;
use Austral\TrashBundle\Event\TrashEvents;
use Austral\TrashBundle\Exception\TrashRefusedException;
use Doctrine\DBAL\LockMode;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Session Trash Listener.
 *
 * A session booked while it goes to the trash, alone or with its workshop, stays: the trash looks for the bookings before its
 * transaction, this listener looks for them again once the session is locked, as BookingManager locks it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsEventListener(event: TrashEvents::TRASHING)]
final class SessionTrashListener
{
  /**
   * SessionTrashListener constructor
   *
   * @param BookingEntityManager $bookings
   */
  public function __construct(private readonly BookingEntityManager $bookings)
  {
  }

  /**
   * __invoke
   *
   * @param TrashEvent $event
   *
   * @return void
   *
   * @throws TrashRefusedException when the session has bookings
   */
  public function __invoke(TrashEvent $event): void
  {
    $session = $event->object;
    if (!$session instanceof WorkshopSession)
    {
      return;
    }
    $this->bookings->getDoctrineEntityManager()->lock($session, LockMode::PESSIMISTIC_WRITE);
    if ($this->bookings->isBooked($session))
    {
      throw new TrashRefusedException('The session has bookings.', 'sessions.refused.booked', ['%name%' => (string) $session]);
    }
  }
}
