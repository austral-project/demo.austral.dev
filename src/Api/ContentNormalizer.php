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

namespace App\Api;

use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Chef;
use App\Entity\Recipe;
use App\Entity\Tag;
use App\Entity\Workshop;
use App\Entity\WorkshopSession;
use Austral\ApiBundle\Bridge\EntityFile\ImageNormalizer;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Routing\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Content Normalizer.
 * The short data of a content of the site in the API: what a list shows. The resources and the blocks give the same.
 *
 * Never the bookings: the first names of the visitors are in them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ContentNormalizer
{
  /**
   * ContentNormalizer constructor
   *
   * @param ImageNormalizer             $images
   * @param UrlIndex<object>            $urlIndex
   * @param UrlGenerator<object>        $urlGenerator
   * @param UrlContextProviderInterface $urlContextProvider
   */
  public function __construct(
    private ImageNormalizer $images,
    private UrlIndex $urlIndex,
    private UrlGenerator $urlGenerator,
    private UrlContextProviderInterface $urlContextProvider,
  ) {
  }

  /**
   * normalize
   *
   * @param object $content
   *
   * @return array<string, mixed>|null null when the object is not a content of the site
   *
   * @throws \Exception when an image cannot be read
   */
  public function normalize(object $content): ?array
  {
    return match (true)
    {
      $content instanceof Recipe => [
        ...$this->page($content),
        'level' => $content->getLevel()->value,
        'duration' => $content->getDuration(),
        'servings' => $content->getServings(),
        'isFeatured' => $content->getIsFeatured(),
        'publishedAt' => $content->getPublishedAt()?->format(\DATE_ATOM),
        'category' => $this->reference($content->getCategory()),
      ],
      $content instanceof Article => [...$this->page($content), 'publishedAt' => $content->getPublishedAt()?->format(\DATE_ATOM)],
      $content instanceof Workshop => [...$this->page($content), 'price' => (float) $content->getPrice()],
      $content instanceof WorkshopSession => [
        ...$this->session($content),
        'workshop' => null !== $content->getWorkshop() ? $this->page($content->getWorkshop()) : null,
      ],
      $content instanceof Chef => [
        ...$this->reference($content),
        'short' => $content->getShort(),
        'color' => $content->getColor()->value,
        'image' => $this->images->normalize($content, 'image', $content->getName()),
      ],
      $content instanceof Category, $content instanceof Tag => $this->reference($content),
      default => null,
    };
  }

  /**
   * session
   *
   * @param WorkshopSession $session
   *
   * @return array<string, mixed>
   */
  public function session(WorkshopSession $session): array
  {
    return [
      'id' => $session->getId(),
      'startAt' => $session->getStartAt()?->format(\DATE_ATOM),
      'endAt' => $session->getEndAt()?->format(\DATE_ATOM),
      'capacity' => $session->getCapacity(),
      'seatsLeft' => $session->getSeatsLeft(),
    ];
  }

  /**
   * reference
   *
   * @param Category|Chef|Tag|null $content
   *
   * @return ($content is null ? null : array{id: string, name: string|null})
   */
  private function reference(Category|Chef|Tag|null $content): ?array
  {
    // Loaded in the language of the request, which is not the one asked for (?language=)
    $content?->setCurrentLanguage($this->urlContextProvider->getCurrentContext()->language);

    return null !== $content ? ['id' => $content->getId(), 'name' => $content->getName()] : null;
  }

  /**
   * page
   * What the contents with a page have in common.
   *
   * @param Article|Recipe|Workshop $content
   *
   * @return array<string, mixed>
   *
   * @throws \Exception when the image cannot be read
   */
  private function page(Article|Recipe|Workshop $content): array
  {
    $context = $this->urlContextProvider->getCurrentContext();
    $content->setCurrentLanguage($context->language);
    $url = $this->urlIndex->findByObject($content, $context);

    return [
      'id' => $content->getId(),
      'title' => $content->getTitle(),
      'summary' => $content->getSummary(),
      'status' => $url?->getStatus()->value,
      'path' => null !== $url ? '/'.$url->getPath() : null,
      'url' => null !== $url ? $this->urlGenerator->generate($url, [], null, UrlGeneratorInterface::ABSOLUTE_URL) : null,
      'color' => $content->getColor()->value,
      'image' => $this->images->normalize($content, 'image'),
      'chef' => $this->reference($content->getPublishedChef()),
    ];
  }
}
