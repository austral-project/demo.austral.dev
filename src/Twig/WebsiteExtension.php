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

namespace App\Twig;

use App\Entity\Austral\WebsiteBundle\Page;
use App\Website\DateFormatter;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Website Extension.
 *
 * Filters and functions of the templates of the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class WebsiteExtension
{
  /**
   * WebsiteExtension constructor
   *
   * @param DateFormatter               $dateFormatter
   * @param UrlContextProviderInterface $urlContextProvider
   * @param UrlIndex<object>            $urlIndex
   * @param UrlGenerator<object>        $urlGenerator
   * @param UrlGeneratorInterface       $router
   * @param PageEntityManager           $pages
   */
  public function __construct(
    private DateFormatter $dateFormatter,
    private UrlContextProviderInterface $urlContextProvider,
    private UrlIndex $urlIndex,
    private UrlGenerator $urlGenerator,
    private UrlGeneratorInterface $router,
    private PageEntityManager $pages,
  ) {
  }

  /**
   * date
   *
   * @param \DateTimeInterface $date
   * @param string             $format        key of website.date.formats
   * @param bool               $isCapitalized for the start of a sentence
   *
   * @return string
   */
  #[AsTwigFilter('website_date')]
  public function date(\DateTimeInterface $date, string $format, bool $isCapitalized = false): string
  {
    return $this->dateFormatter->format($date, $format, $isCapitalized);
  }

  /**
   * duration
   *
   * @param int $minutes
   *
   * @return string
   */
  #[AsTwigFilter('website_duration')]
  public function duration(int $minutes): string
  {
    return $this->dateFormatter->duration($minutes);
  }

  /**
   * page
   *
   * @param string $keyname key of a page of the site
   *
   * @return string its path, the one of the homepage when it is not published
   */
  #[AsTwigFunction('website_page')]
  public function page(string $keyname): string
  {
    $page = $this->pages->getRepository()?->findOneBy(['keyname' => $keyname, 'domainId' => $this->urlContextProvider->getCurrentContext()->domainId]);

    return ($page instanceof Page && true === $page->getUrlParameter()?->isPublished() ? $this->urlGenerator->path($page) : null) ?? $this->router->generate('austral_website_homepage');
  }

  /**
   * languages
   * The page in each language of the site; the homepage in a language where the page is not published.
   *
   * @param object|null $page
   *
   * @return array<string, string> paths by language
   */
  #[AsTwigFunction('website_languages')]
  public function languages(?object $page = null): array
  {
    $paths = [];
    foreach ($this->urlContextProvider->getContexts() as $context)
    {
      $indexedUrl = null !== $page ? $this->urlIndex->findByObject($page, $context) : null;
      $paths[$context->language] ??= (true === $indexedUrl?->isPublished() ? $this->urlGenerator->path($indexedUrl, [], $context) : null)
        ?? $this->router->generate('austral_website_homepage', ['_locale' => $context->language]);
    }

    return $paths;
  }
}
