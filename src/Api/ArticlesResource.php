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
use Austral\ApiBundle\Context\ApiContext;
use Doctrine\ORM\QueryBuilder;

/**
 * Articles Resource.
 * The articles of the magazine, the last one first. Their text is in their blocks.
 *
 * @extends AbstractContentResource<Article>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ArticlesResource extends AbstractContentResource
{
  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'articles';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The articles of the magazine, the last one first.';
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      'publishedAt' => ['type' => ['string', 'null'], 'format' => 'date-time'],
      'blocks' => ['type' => 'object', 'description' => 'The blocks by area (content-block-bundle). Not in the list.', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'object']]],
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function order(QueryBuilder $queryBuilder, ApiContext $context): QueryBuilder
  {
    return $queryBuilder->orderBy('root.publishedAt', 'DESC');
  }

  /**
   * {@inheritDoc}
   */
  protected function details(object $content, ApiContext $context): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  protected function getEntityClass(): string
  {
    return Article::class;
  }
}
