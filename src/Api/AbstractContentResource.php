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

use Austral\ApiBundle\Bridge\Website\PageVisibility;
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizer;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\Contracts\Entity\EntityInterface;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Abstract Content Resource.
 * A content with its own page (recipe, article, workshop) in the API: GET <path>/v1/<name>, its list, and
 * GET <path>/v1/<name>/{id}, everything its page shows, with its images, its blocks and its SEO.
 *
 * A content is given when its URL is: published, and the drafts and the protected ones in preview only (PageVisibility).
 *
 * @template T of EntityInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract readonly class AbstractContentResource implements ApiResourceInterface
{
  /**
   * AbstractContentResource constructor
   *
   * @param EntityManagerInterface      $entityManager
   * @param ContentNormalizer           $contents
   * @param ApiNormalizer               $normalizer
   * @param PageVisibility              $visibility
   * @param UrlIndex<object>            $urlIndex
   * @param UrlContextProviderInterface $urlContextProvider
   */
  public function __construct(
    private EntityManagerInterface $entityManager,
    protected ContentNormalizer $contents,
    private ApiNormalizer $normalizer,
    private PageVisibility $visibility,
    private UrlIndex $urlIndex,
    private UrlContextProviderInterface $urlContextProvider,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionSchema(): array
  {
    return ['type' => 'array', 'items' => OpenApiBuilder::itemReference($this->getName())];
  }

  /**
   * {@inheritDoc}
   */
  public function getItemSchema(): array
  {
    return [
      'type' => 'object',
      'properties' => [
        'id' => ['type' => 'string'],
        'title' => ['type' => ['string', 'null']],
        'summary' => ['type' => ['string', 'null']],
        'language' => ['type' => 'string', 'description' => 'Not in the list.'],
        'status' => ['type' => 'string', 'enum' => ['published', 'draft']],
        'path' => ['type' => 'string'],
        'url' => ['type' => ['string', 'null'], 'format' => 'uri'],
        'color' => ['type' => 'string'],
        'image' => ['type' => ['object', 'null']],
        'chef' => self::referenceSchema(),
        ...$this->properties(),
        'seo' => ['type' => 'object', 'description' => 'The SEO of the page (seo-bundle). Not in the list.'],
      ],
      'required' => ['id', 'status', 'path'],
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionParameters(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   *
   * @throws \Exception when an image cannot be read
   */
  public function collection(ApiContext $context): array
  {
    $list = [];
    foreach ($this->order($this->queryBuilder(), $context)->getQuery()->getResult() as $content)
    {
      if ($this->isVisible($content, $context))
      {
        $list[] = $this->contents->normalize($content) ?? [];
      }
    }

    return $list;
  }

  /**
   * {@inheritDoc}
   *
   * @throws \Exception when an image cannot be read
   */
  public function item(ApiContext $context, string $id): ?array
  {
    $content = $this->queryBuilder()->andWhere('root.id = :id')->setParameter('id', $id)->getQuery()->getOneOrNullResult();
    if (null === $content || !$this->isVisible($content, $context))
    {
      return null;
    }

    return $this->normalizer->normalize($content, [
      ...$this->contents->normalize($content) ?? [],
      'language' => (string) $this->urlContextProvider->getCurrentContext()->language,
      ...$this->details($content, $context),
    ], $context);
  }

  /**
   * getEntityClass
   *
   * @return class-string<T>
   */
  abstract protected function getEntityClass(): string;

  /**
   * properties
   *
   * @return array<string, array<string, mixed>> OpenAPI schemas of the data of this content only
   */
  abstract protected function properties(): array;

  /**
   * order
   * The order of the list, and its filters.
   *
   * @param QueryBuilder $queryBuilder aliases: root, translate (its texts in the language), chef
   * @param ApiContext   $context
   *
   * @return QueryBuilder
   */
  abstract protected function order(QueryBuilder $queryBuilder, ApiContext $context): QueryBuilder;

  /**
   * details
   * What the list does not have.
   *
   * @param T          $content
   * @param ApiContext $context
   *
   * @return array<string, mixed>
   */
  abstract protected function details(object $content, ApiContext $context): array;

  /**
   * referenceSchema
   *
   * @return array<string, mixed>
   */
  protected static function referenceSchema(): array
  {
    return ['type' => ['object', 'null'], 'properties' => ['id' => ['type' => 'string'], 'name' => ['type' => ['string', 'null']]]];
  }

  /**
   * isVisible
   *
   * @param object     $content
   * @param ApiContext $context
   *
   * @return bool
   */
  protected function isVisible(object $content, ApiContext $context): bool
  {
    $url = $this->urlIndex->findByObject($content, $this->urlContextProvider->getCurrentContext());

    return null !== $url && $this->visibility->isIndexedUrlVisible($url, $context);
  }

  /**
   * queryBuilder
   *
   * @return QueryBuilder
   */
  private function queryBuilder(): QueryBuilder
  {
    return $this->entityManager->getRepository($this->getEntityClass())->createQueryBuilder('root')
      ->innerJoin('root.translates', 'translate', 'WITH', 'translate.language = :language')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->leftJoin('root.chef', 'chef')->addSelect('chef')
      ->leftJoin('chef.translates', 'chefTranslates')->addSelect('chefTranslates')
      ->setParameter('language', $this->urlContextProvider->getCurrentContext()->language);
  }
}
