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

use App\Website\Catalog;
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Resource\ApiResourceInterface;

/**
 * Categories Resource.
 * The categories with published recipes, for the filter "category" of the recipes. No element: the list has everything.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class CategoriesResource implements ApiResourceInterface
{
  /**
   * CategoriesResource constructor
   *
   * @param Catalog           $catalog
   * @param ContentNormalizer $contents
   */
  public function __construct(private Catalog $catalog, private ContentNormalizer $contents)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'categories';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The categories of the recipes.';
  }

  /**
   * {@inheritDoc}
   */
  public function getItemSchema(): ?array
  {
    return null;
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionSchema(): array
  {
    return ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string'], 'name' => ['type' => ['string', 'null']]]]];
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
    return array_map($this->contents->normalize(...), $this->catalog->categories());
  }

  /**
   * {@inheritDoc}
   */
  public function item(ApiContext $context, string $id): mixed
  {
    return null;
  }
}
