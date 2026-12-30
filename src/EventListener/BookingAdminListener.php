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

use App\Booking\BookingManager;
use App\Entity\Booking;
use App\Entity\WorkshopSession;
use App\Exception\BookingRefusedException;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Handler\AdminHandler;
use Austral\AdminBundle\Page\ActionResponder;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Booking Admin Listener.
 *
 * The bookings and the sessions changed in the back office are saved by BookingManager, with its lock: the admin has then nothing
 * more to save. The listeners come after the one of the activity log, which must know the object before it is saved.
 *
 * A refusal (a status changed from the list, or the last seats taken between the validation of a form and its save) is
 * answered as the admin answers a refused deletion: a message on the list, HTTP 409 in JSON.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BookingAdminListener
{
  /**
   * BookingAdminListener constructor
   *
   * @param BookingManager  $manager
   * @param AdminHandler    $handler
   * @param ActionResponder $responder
   */
  public function __construct(
    private readonly BookingManager $manager,
    private readonly AdminHandler $handler,
    private readonly ActionResponder $responder,
  ) {
  }

  /**
   * onFormSave
   *
   * @param FormAdminEvent $event
   *
   * @return void
   *
   * @throws BookingRefusedException
   */
  #[AsEventListener(event: AdminEvents::FORM_SAVE_BEFORE)]
  public function onFormSave(FormAdminEvent $event): void
  {
    $object = $event->getObject();
    if ($object instanceof Booking)
    {
      $this->manager->save($object);
    }
    elseif ($object instanceof WorkshopSession)
    {
      $this->manager->saveSession($object);
    }
  }

  /**
   * onToggle
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   *
   * @throws BookingRefusedException
   */
  #[AsEventListener(event: AdminEvents::TOGGLE)]
  public function onToggle(ObjectAdminEvent $event): void
  {
    $object = $event->getObject();
    if ($object instanceof Booking)
    {
      $this->manager->save($object);
    }
  }

  /**
   * onException
   *
   * @param ExceptionEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 512)]
  public function onException(ExceptionEvent $event): void
  {
    $exception = $event->getThrowable();
    if (!$exception instanceof BookingRefusedException || !$this->handler->hasModule())
    {
      return;
    }
    $request = $event->getRequest();
    $this->responder->flash($request, 'error', $exception->getReason(), $exception->getParameters());
    $event->setResponse($this->responder->respond($this->handler->getModule(), $request, [
      'status' => 'refused',
      'message' => $this->responder->message($exception->getReason(), $exception->getParameters()),
    ], Response::HTTP_CONFLICT));
  }
}
