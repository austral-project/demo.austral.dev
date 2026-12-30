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
use Austral\NotifyBundle\Event\MercureUserEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Demo Visitor Listener.
 *
 * Every visitor shares the demo account: without this listener they would be one user, and would not see each other on the same
 * form. Each session gets a number, the same one until the visitor logs out.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsEventListener(MercureUserEvent::EVENT_MERCURE_USER)]
final readonly class DemoVisitorListener
{
  /**
   * Colors of the avatars, light: the number is written in black.
   */
  private const array COLORS = ['#99e9f2', '#b2f2bb', '#d0bfff', '#eebefa', '#fcc2d7', '#ffc9c9', '#ffd8a8', '#a5d8ff'];

  /**
   * DemoVisitorListener constructor
   *
   * @param DemoAccount         $account
   * @param TranslatorInterface $translator
   * @param string              $secret
   */
  public function __construct(
    private DemoAccount $account,
    private TranslatorInterface $translator,
    #[Autowire('%kernel.secret%')] private string $secret,
  ) {
  }

  /**
   * __invoke
   *
   * @param MercureUserEvent $event
   *
   * @return void
   */
  public function __invoke(MercureUserEvent $event): void
  {
    if (!$this->account->is($event->getUser()) || !$event->getRequest()->hasSession())
    {
      return;
    }
    // The other visitors receive this id: never the one of the session
    $id = hash_hmac('sha256', 'demo-visitor|'.$event->getRequest()->getSession()->getId(), $this->secret);
    $value = (int) hexdec(substr($id, 0, 8));
    $number = $value % 99 + 1;
    $event->setSubscriber($id, $this->translator->trans('demo.visitor', ['%number%' => $number], 'austral'), (string) $number, self::COLORS[$value % \count(self::COLORS)]);
  }
}
