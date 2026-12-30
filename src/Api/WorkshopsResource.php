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

use App\Entity\Recipe;
use App\Entity\Workshop;
use Austral\ApiBundle\Context\ApiContext;
use Doctrine\ORM\QueryBuilder;

/**
 * Workshops Resource.
 * The workshops, their recipes and their sessions to come. The bookings are never given.
 *
 * @extends AbstractContentResource<Workshop>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class WorkshopsResource extends AbstractContentResource
{
  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'workshops';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The workshops, their recipes and their sessions to come.';
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      'price' => ['type' => 'number', 'description' => 'Euros, by seat.'],
      'content' => ['type' => ['string', 'null'], 'description' => 'Not in the list.'],
      'recipes' => ['type' => 'array', 'description' => 'As in the list of the recipes. Not in the list.', 'items' => ['type' => 'object']],
      'sessions' => ['type' => 'array', 'description' => 'The sessions to come. Not in the list.', 'items' => ['type' => 'object', 'properties' => [
        'id' => ['type' => 'string'],
        'startAt' => ['type' => 'string', 'format' => 'date-time'],
        'endAt' => ['type' => 'string', 'format' => 'date-time'],
        'capacity' => ['type' => 'integer'],
        'seatsLeft' => ['type' => 'integer'],
      ]]],
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function order(QueryBuilder $queryBuilder, ApiContext $context): QueryBuilder
  {
    return $queryBuilder->orderBy('root.position', 'ASC');
  }

  /**
   * {@inheritDoc}
   */
  protected function details(object $content, ApiContext $context): array
  {
    return [
      'content' => $content->getContent(),
      'recipes' => array_values(array_map($this->contents->normalize(...), $content->getRecipes()->filter(fn (Recipe $recipe): bool => $this->isVisible($recipe, $context))->toArray())),
      'sessions' => array_map($this->contents->session(...), $content->getUpcomingSessions()),
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function getEntityClass(): string
  {
    return Workshop::class;
  }
}
