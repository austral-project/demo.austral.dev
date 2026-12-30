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

use App\Entity\Chef;
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Chefs Resource.
 * The chefs have no page: published, or all of them in preview.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ChefsResource implements ApiResourceInterface
{
  /**
   * ChefsResource constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param ContentNormalizer      $contents
   */
  public function __construct(private EntityManagerInterface $entityManager, private ContentNormalizer $contents)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'chefs';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The chefs.';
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
        'name' => ['type' => ['string', 'null']],
        'short' => ['type' => ['string', 'null']],
        'biography' => ['type' => ['string', 'null'], 'description' => 'Not in the list.'],
        'color' => ['type' => 'string'],
        'image' => ['type' => ['object', 'null']],
      ],
      'required' => ['id'],
    ];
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
  public function getCollectionParameters(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function collection(ApiContext $context): array
  {
    return array_map($this->contents->normalize(...), $this->entityManager->getRepository(Chef::class)->findBy($context->isPreview() ? [] : ['isPublished' => true], ['position' => 'ASC']));
  }

  /**
   * {@inheritDoc}
   *
   * @throws \Exception when the image cannot be read
   */
  public function item(ApiContext $context, string $id): ?array
  {
    $chef = $this->entityManager->getRepository(Chef::class)->findOneBy(['id' => $id] + ($context->isPreview() ? [] : ['isPublished' => true]));

    return null !== $chef ? [...$this->contents->normalize($chef) ?? [], 'biography' => $chef->getBiography()] : null;
  }
}
