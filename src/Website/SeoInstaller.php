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

namespace App\Website;

use App\Entity\Article;
use App\Entity\Austral\WebsiteBundle\Page;
use App\Entity\Recipe;
use App\Entity\Workshop;
use App\Website\Exception\WebsiteException;
use Austral\Contracts\File\FileInterface;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\TrashBundle\Filter\FilterScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Seo Installer.
 *
 * The title and the description of each URL, and what the social networks show (content/seo.yaml), in every language. Only the
 * empty fields are written, those of a site already installed too: the others belong to the back office.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class SeoInstaller
{
  /**
   * Classes of the objects, by group of content/seo.yaml.
   */
  private const array CLASSES = ['pages' => Page::class, 'recipes' => Recipe::class, 'workshops' => Workshop::class, 'articles' => Article::class];

  /**
   * SeoInstaller constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param FilterScope            $filterScope
   * @param ContentFiles           $files
   */
  public function __construct(
    private EntityManagerInterface $entityManager,
    #[Autowire(service: FilterScope::class)] private FilterScope $filterScope,
    private ContentFiles $files,
  ) {
  }

  /**
   * install
   * After the objects: their URLs are generated when they are saved.
   *
   * @param DomainInterface<object> $site
   *
   * @return int number of URLs completed
   *
   * @throws WebsiteException when a group of the file is unknown
   */
  public function install(DomainInterface $site): int
  {
    $count = 0;
    foreach ($this->files->read('seo') as $group => $objects)
    {
      $class = self::CLASSES[$group] ?? throw new WebsiteException(\sprintf('The group "%s" of the SEO is unknown.', $group));
      foreach ($objects as $key => $values)
      {
        foreach ($this->urls($class, (string) $key, $site) as $url)
        {
          $count += (int) $this->complete($url, $values[$url->getLanguage()] ?? [], $values['image']);
        }
      }
    }
    $this->entityManager->flush();

    return $count;
  }

  /**
   * urls
   *
   * @param class-string            $class
   * @param string                  $key
   * @param DomainInterface<object> $site
   *
   * @return list<UrlParameterInterface<object>> none when the object does not exist any more
   */
  private function urls(string $class, string $key, DomainInterface $site): array
  {
    $id = Page::class === $class
      ? $this->filterScope->withTrash(fn (): ?string => $this->entityManager->getRepository(Page::class)->findOneBy(['keyname' => $key, 'domainId' => $site->getId()])?->getId())
      : ContentId::of(substr((string) strrchr($class, '\\'), 1), $key);

    return null !== $id ? $this->entityManager->getRepository(UrlParameterInterface::class)->findBy(['objectClass' => $class, 'objectId' => $id]) : [];
  }

  /**
   * complete
   *
   * @param UrlParameterInterface<object> $url
   * @param array<string, string>         $texts
   * @param string                        $image from assets/content
   *
   * @return bool true when a field was empty
   */
  private function complete(UrlParameterInterface $url, array $texts, string $image): bool
  {
    $empty = array_filter([
      'title' => $url->getSeoTitle(),
      'description' => $url->getSeoDescription(),
      'social_title' => $url->getSocialTitle(),
      'social_description' => $url->getSocialDescription(),
    ], static fn (?string $value): bool => '' === trim((string) $value));
    $texts = array_intersect_key($texts, $empty);
    foreach ($texts as $field => $text)
    {
      match ($field)
      {
        'title' => $url->setSeoTitle($text),
        'description' => $url->setSeoDescription($text),
        'social_title' => $url->setSocialTitle($text),
        'social_description' => $url->setSocialDescription($text),
      };
    }
    $withoutImage = $url instanceof FileInterface && '' === trim((string) $url->getSocialImage());
    if ($withoutImage)
    {
      $this->files->upload($url, $image, 'socialImage');
    }

    return [] !== $texts || $withoutImage;
  }
}
