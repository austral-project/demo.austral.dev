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

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Root Controller.
 *
 * The address without language of the site: the homepage in the language that the browser prefers among those of the site,
 * in the first one (English) for the others and for the robots.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RootController extends AbstractController
{
  /**
   * RootController constructor
   *
   * @param list<string> $languages languages of the site, the default one first
   */
  public function __construct(
    #[Autowire('%app.site.languages%')]
    private readonly array $languages,
  ) {
  }

  /**
   * __invoke
   * The parameters are kept: they give the source of the visit (utm_source).
   *
   * @param Request $request
   *
   * @return Response
   */
  #[Route('/', name: 'app_root', methods: ['GET'])]
  public function __invoke(Request $request): Response
  {
    $url = $this->generateUrl('austral_website_homepage', ['_locale' => $request->getPreferredLanguage($this->languages)]);
    $query = $request->getQueryString();
    $response = new RedirectResponse(null !== $query ? "{$url}?{$query}" : $url);
    $response->setPrivate();
    $response->setVary('Accept-Language');

    return $response;
  }
}
