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

namespace App\Handler;

use App\Booking\BookingManager;
use App\Booking\BookingRequest;
use App\Demo\DemoCopy;
use App\Entity\Booking;
use App\Entity\Interfaces\PublishedInterface;
use App\Entity\Recipe;
use App\Entity\Workshop;
use App\EntityManager\BookingEntityManager;
use App\Exception\BookingRefusedException;
use App\Form\BookingRequestType;
use App\Website\Catalog;
use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\SeoBundle\Seo\SeoMetadata;
use Austral\ToolsBundle\Services\Debug;
use Austral\WebsiteBundle\Config\ConfigVariable;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\Handler\WebsiteHandler as BaseWebsiteHandler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Website Handler of the application.
 *
 * Set in austral_website.handler. For a page: pageBefore(), initPageEntity<short class name of the object>() when it
 * exists (initPageEntityPage() for a Page), init(), then pageAfter(). The dependencies come by the constructor, after
 * the arguments of the parent; a state of the request is forgotten in reset() (call parent::reset()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WebsiteHandler extends BaseWebsiteHandler
{
  /**
   * Width of the image given to the social networks.
   */
  private const int SOCIAL_IMAGE_WIDTH = 1200;

  /**
   * @var int status code of the page
   */
  private int $statusCode = Response::HTTP_OK;

  /**
   * @var Booking|null booking shown by the page
   */
  private ?Booking $booking = null;

  /**
   * WebsiteHandler constructor
   *
   * @param EventDispatcherInterface           $dispatcher
   * @param TranslatorInterface                $translator
   * @param RouterInterface                    $router
   * @param RequestStack                       $requestStack
   * @param string                             $environment          kernel.environment
   * @param Debug|null                         $debug
   * @param AuthorizationCheckerInterface|null $authorizationChecker
   * @param WebsiteConfiguration               $websiteConfiguration
   * @param ConfigVariable                     $configVariable
   * @param SeoMetadata<object>                $seoMetadata
   * @param Generator                          $fileGenerator
   * @param Catalog                            $catalog
   * @param FormFactoryInterface               $formFactory
   * @param BookingManager                     $bookingManager
   * @param BookingEntityManager               $bookings
   * @param RateLimiterFactoryInterface        $bookingLimiter
   * @param DemoCopy                           $demoCopy
   */
  public function __construct(
    EventDispatcherInterface $dispatcher,
    TranslatorInterface $translator,
    RouterInterface $router,
    RequestStack $requestStack,
    string $environment,
    ?Debug $debug,
    ?AuthorizationCheckerInterface $authorizationChecker,
    WebsiteConfiguration $websiteConfiguration,
    ConfigVariable $configVariable,
    private readonly SeoMetadata $seoMetadata,
    private readonly Generator $fileGenerator,
    private readonly Catalog $catalog,
    private readonly FormFactoryInterface $formFactory,
    private readonly BookingManager $bookingManager,
    private readonly BookingEntityManager $bookings,
    private readonly RateLimiterFactoryInterface $bookingLimiter,
    private readonly DemoCopy $demoCopy,
  ) {
    parent::__construct($dispatcher, $translator, $router, $requestStack, $environment, $debug, $authorizationChecker, $websiteConfiguration, $configVariable);
  }

  /**
   * {@inheritDoc}
   */
  public function executeResponse(Response $response): void
  {
    if (Response::HTTP_OK !== $this->statusCode && $response->isSuccessful())
    {
      $response->setStatusCode($this->statusCode);
    }
    if (null !== $this->booking)
    {
      $response->headers->set('Cache-Control', 'no-store, private');
      $response->headers->set('X-Robots-Tag', 'noindex');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    parent::reset();
    $this->statusCode = Response::HTTP_OK;
    $this->booking = null;
  }

  /**
   * initPageEntityRecipe
   * Step of the page of a recipe: the next session of a workshop that makes it.
   *
   * @return void
   */
  protected function initPageEntityRecipe(): void
  {
    if ($this->page instanceof Recipe)
    {
      $this->catalog->loadRecipe($this->page);
      $this->templateParameters?->addParameters('session', $this->catalog->sessions((string) $this->getRequest()?->getLocale(), $this->page)[0] ?? null);
    }
  }

  /**
   * initPageEntityWorkshop
   * Step of the page of a workshop: its booking form, none without session to come, even for a form sent since. A booking goes to its
   * own page.
   *
   * @return void
   */
  protected function initPageEntityWorkshop(): void
  {
    $request = $this->getRequest();
    if (null === $request || !$this->page instanceof Workshop)
    {
      return;
    }
    $this->catalog->loadWorkshop($this->page);
    $sessions = $this->page->getUpcomingSessions();
    if ([] === $sessions)
    {
      if ($request->isMethod(Request::METHOD_POST))
      {
        $this->statusCode = Response::HTTP_UNPROCESSABLE_ENTITY;
        $this->templateParameters?->addParameters('isClosed', true);
      }

      return;
    }
    if ($this->demoCopy->isShowcase())
    {
      // Nothing changes in the showcase: the visitor books in the copy where he sees his booking in the back office
      $this->templateParameters?->addParameters('isShowcase', true);

      return;
    }
    $form = $this->formFactory->createNamed('booking', BookingRequestType::class, new BookingRequest($sessions), ['sessions' => $sessions]);
    $form->handleRequest($request);
    if ($form->isSubmitted())
    {
      $booking = $this->book($form, $request);
      if (null !== $booking)
      {
        $this->setRedirectUrl($this->generateUrl('app_booking', ['slug' => $this->urlParameter?->getPath(), 'reference' => $booking->getReference()]))
          ->setRedirectStatus(Response::HTTP_SEE_OTHER);

        return;
      }
    }
    $this->templateParameters?->addParameters('sessions', $sessions)
      ->addParameters('form', $form->createView());
  }

  /**
   * init
   * Step of every page, after initPageEntity<class>(): without values in its URL, the description of a page is its summary, and its
   * image for the social networks is its own.
   *
   * @return void
   */
  protected function init(): void
  {
    if (!$this->page instanceof PageInterface && !$this->page instanceof PublishedInterface)
    {
      return;
    }
    $summary = trim((string) $this->page->getSummary());
    if ('' !== $summary && null === $this->seoMetadata->getDescription())
    {
      $this->seoMetadata->setDescription($summary);
    }
    if ($this->page instanceof FileInterface && null === $this->seoMetadata->getImage())
    {
      $this->seoMetadata->setImage($this->fileGenerator->image($this->page, 'image', 'original', 'resize', self::SOCIAL_IMAGE_WIDTH, null, ['urlType' => UrlGeneratorInterface::ABSOLUTE_URL]));
    }
  }

  /**
   * booked
   * Method of the route app_booking: the page of a workshop with a booking just made, known by its reference.
   *
   * @return void
   *
   * @throws NotFoundHttpException when the workshop has no booking with this reference
   */
  protected function booked(): void
  {
    $booking = $this->bookings->retrieveByKey('reference', (string) $this->getRequest()?->attributes->getString('reference'));
    if (!$booking instanceof Booking || !$this->page instanceof Workshop || $this->page !== $booking->getSession()?->getWorkshop())
    {
      throw new NotFoundHttpException('The workshop has no booking with this reference.');
    }
    $this->booking = $booking;
    $this->init();
    $this->templateParameters?->addParameters('booking', $booking);
  }

  /**
   * book
   * Without booking, the errors are in the form and the page has the status code of the refusal.
   *
   * @param FormInterface<BookingRequest> $form
   * @param Request                       $request
   *
   * @return Booking|null
   */
  private function book(FormInterface $form, Request $request): ?Booking
  {
    $this->statusCode = Response::HTTP_UNPROCESSABLE_ENTITY;
    if (!$this->bookingLimiter->create($request->getClientIp())->consume()->isAccepted())
    {
      $this->statusCode = Response::HTTP_TOO_MANY_REQUESTS;
      $form->addError(new FormError($this->translator->trans('website.booking.errors.limit', [], 'austral')));

      return null;
    }
    $data = $form->getData();
    if (!$form->isValid() || null === $data->session)
    {
      return null;
    }
    try
    {
      return $this->bookingManager->book($data->session, (string) $data->firstname, (int) $data->seats);
    }
    catch (BookingRefusedException $exception)
    {
      $form->addError(new FormError($this->translator->trans($exception->getReason(), $exception->getParameters(), 'austral')));

      return null;
    }
  }
}
