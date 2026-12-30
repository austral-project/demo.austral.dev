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

use App\Demo\DemoCopy;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Demo Copy Listener.
 *
 * The cookie that chooses the copy of the site: given with the pages of the back office to a visitor logged in, so that he sees
 * his changes on the site, removed when he logs out. It gives no right.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DemoCopyListener
{
  /**
   * Read by the reverse proxy.
   */
  public const string COOKIE = 'austral_demo';

  /**
   * DemoCopyListener constructor
   *
   * @param DemoCopy $copy
   * @param Security $security
   * @param string   $adminPath
   */
  public function __construct(
    private DemoCopy $copy,
    private Security $security,
    #[Autowire('%austral_admin.path%')] private string $adminPath,
  ) {
  }

  /**
   * onResponse
   *
   * @param ResponseEvent $event
   *
   * @return void
   */
  #[AsEventListener]
  public function onResponse(ResponseEvent $event): void
  {
    $request = $event->getRequest();
    if (!$event->isMainRequest() || !$this->copy->isWorkshop() || $request->cookies->has(self::COOKIE)
      || !str_starts_with($request->getPathInfo(), rtrim($this->adminPath, '/').'/') || null === $this->security->getUser())
    {
      return;
    }
    $event->getResponse()->headers->setCookie(Cookie::create(self::COOKIE, '1', secure: $request->isSecure()));
  }

  /**
   * onLogout
   *
   * @param LogoutEvent $event
   *
   * @return void
   */
  #[AsEventListener]
  public function onLogout(LogoutEvent $event): void
  {
    if ($this->copy->isWorkshop())
    {
      $event->getResponse()?->headers->clearCookie(self::COOKIE, secure: $event->getRequest()->isSecure());
    }
  }
}
