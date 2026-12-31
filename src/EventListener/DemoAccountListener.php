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
use Austral\ActivityBundle\Entity\Interfaces\ActivityInterface;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\PageRenderEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Page\AccountPage;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateInterface;
use Austral\EmailBundle\Entity\Interfaces\EmailTemplateTranslateInterface;
use Austral\EntityBundle\Sanitizer\AustralHtmlSanitizer;
use Austral\SecurityBundle\Event\LoginLinkRequestedEvent;
use Austral\SecurityBundle\Event\PasswordResetRequestedEvent;
use Austral\SecurityBundle\Event\SecurityEvents;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Demo Account Listener.
 *
 * What the visitors cannot do with the account they share, in addition to the rights of its group: "My account" needs no right.
 * They change its names, its language and its theme. Its login, its email, its password and every other way to log in (two-factor
 * authentication, passkeys, tokens and applications of the MCP server) are not shown, and refused when the request is forged.
 * Its avatar is closed too: every visitor would see the image of another one. They do not see who else works in the back office.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DemoAccountListener
{
  /**
   * Fields of "My account" removed.
   */
  private const array FIELDS = ['username', 'email', 'plainPassword', 'currentPassword', 'forgetTrustedDevices', 'avatar', 'avatarColor'];

  /**
   * Fieldsets of the password and of the avatar, empty without their fields.
   */
  private const array FIELDSETS = ['password', 'avatar'];

  /**
   * Pages under "My account" that stay open. The ones added by a bundle are closed.
   */
  private const array ROUTES = [AdminRouteLoader::ROUTE_ACCOUNT, AdminRouteLoader::ROUTE_ACCOUNT_THEME, AdminRouteLoader::ROUTE_WORKING_LANGUAGE];

  /**
   * The MCP server and its pages in the back office, when austral/mcp-bundle is installed.
   */
  private const string MCP_ROUTES = 'austral_mcp';

  /**
   * After the listeners of the bundles.
   */
  private const int LAST = -1024;

  /**
   * Before the email is sent.
   */
  private const int FIRST = 1024;

  /**
   * DemoAccountListener constructor
   *
   * @param DemoAccount $account
   * @param string      $adminPath
   */
  public function __construct(
    private DemoAccount $account,
    #[Autowire('%austral_admin.path%')] private string $adminPath,
  ) {
  }

  /**
   * onController
   * The form of the account is the only one accepted: the two-factor authentication and the passkeys have theirs on the same URL.
   * The error page is a sub-request of the same URL.
   *
   * @param ControllerEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedHttpException when the page or the form is closed to the demo account
   */
  #[AsEventListener]
  public function onController(ControllerEvent $event): void
  {
    if (!$event->isMainRequest())
    {
      return;
    }
    $request = $event->getRequest();
    $route = (string) $request->attributes->get('_route');
    $isAccount = str_starts_with($request->getPathInfo(), rtrim($this->adminPath, '/').'/me/') && !\in_array($route, self::ROUTES, true);
    $isMcp = str_starts_with($route, self::MCP_ROUTES);
    $isOtherForm = AdminRouteLoader::ROUTE_ACCOUNT === $route && $request->isMethod('POST')
      && [] !== array_diff(array_keys($request->request->all() + $request->files->all()), [FormPage::FORM_NAME, FormPage::SAVE_PARAMETER]);
    if (($isAccount || $isMcp || $isOtherForm) && null !== $this->account->current())
    {
      throw new AccessDeniedHttpException('The way to log in of the demo account cannot be changed.');
    }
  }

  /**
   * onForm
   * The interface is in the language of the browser until a visitor chooses one: the form shows it.
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: AdminEvents::FORM_CONFIGURE, priority: self::LAST)]
  public function onForm(FormAdminEvent $event): void
  {
    $user = AccountPage::MODULE === $event->getModule()->getPath() ? $this->account->current() : null;
    if (null === $user)
    {
      return;
    }
    foreach (self::FIELDS as $field)
    {
      $event->getMapper()->remove($field);
    }
    foreach (self::FIELDSETS as $fieldset)
    {
      $event->getMapper()->addFieldset($fieldset)->setVisible(false);
    }
    if (null === $user->getLanguage())
    {
      $user->setLanguage($event->getRequest()->getLocale());
    }
  }

  /**
   * onSave
   * The formatted text of an email is saved as it is sent, and put as it is in the editor of the next visitor: it is cleaned as
   * the ones of the blocks are.
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: AdminEvents::FORM_SAVE_BEFORE)]
  public function onSave(FormAdminEvent $event): void
  {
    $template = $event->getObject();
    if (!$template instanceof EmailTemplateInterface || null === $this->account->current())
    {
      return;
    }
    $translate = $template->getTranslateCurrent();
    if ($translate instanceof EmailTemplateTranslateInterface && null !== $translate->getContentEmail())
    {
      $translate->setContentEmail(new AustralHtmlSanitizer()->getSanitizer()->sanitize($translate->getContentEmail()));
    }
  }

  /**
   * onPage
   * My account without the blocks that the bundles add after its form.
   *
   * @param PageRenderEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: AdminEvents::PAGE_RENDER, priority: self::LAST)]
  public function onPage(PageRenderEvent $event): void
  {
    if (AccountPage::MODULE === $event->getPage() && null !== $this->account->current())
    {
      $event->setTemplate(FormPage::TEMPLATE);
    }
  }

  /**
   * onQuery
   * The activity and the trash of the demo account only: the names of the other accounts are in them.
   *
   * @param QueryAdminEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: AdminEvents::QUERY)]
  public function onQuery(QueryAdminEvent $event): void
  {
    $class = (string) $event->getModule()->getEntityClass();
    $field = match (true)
    {
      is_a($class, ActivityInterface::class, true) => 'userId',
      is_a($class, TrashItemInterface::class, true) => 'deletedById',
      default => null,
    };
    $user = null !== $field ? $this->account->current() : null;
    if (null !== $user)
    {
      $event->getQueryBuilder()
        ->andWhere("{$event->getRootAlias()}.{$field} = :app_demo_user")
        ->setParameter('app_demo_user', $user->getId());
    }
  }

  /**
   * onLinkRequested
   * "Password forgotten" and the login link send nothing: the page answers as for any login.
   *
   * @param PasswordResetRequestedEvent|LoginLinkRequestedEvent $event
   *
   * @return void
   */
  #[AsEventListener(event: SecurityEvents::PASSWORD_RESET_REQUESTED, priority: self::FIRST)]
  #[AsEventListener(event: SecurityEvents::LOGIN_LINK_REQUESTED, priority: self::FIRST)]
  public function onLinkRequested(PasswordResetRequestedEvent|LoginLinkRequestedEvent $event): void
  {
    if ($this->account->is($event->getUser()))
    {
      $event->stopPropagation();
    }
  }
}
