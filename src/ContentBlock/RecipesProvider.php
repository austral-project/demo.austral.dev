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

namespace App\ContentBlock;

use App\Website\Catalog;
use Austral\ContentBlockBundle\DataProvider\DataProviderInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Value\ObjectRef;

/**
 * Recipes Provider.
 *
 * The recipes chosen in the block "Recipes", or the featured ones.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RecipesProvider implements DataProviderInterface
{
  /**
   * Number of featured recipes.
   */
  private const int LIMIT = 5;

  /**
   * RecipesProvider constructor
   *
   * @param Catalog $catalog
   */
  public function __construct(private Catalog $catalog)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'recipes';
  }

  /**
   * {@inheritDoc}
   */
  public function provide(Block $block, RenderContext $context): array
  {
    $references = array_filter($block->values['recipes'] ?? [], static fn (mixed $reference): bool => $reference instanceof ObjectRef);
    $chosen = $this->catalog->chosenRecipes((string) $context->locale, array_values(array_map(static fn (ObjectRef $reference): string => $reference->id, $references)));

    return ['recipes' => [] !== $chosen ? $chosen : $this->catalog->featuredRecipes((string) $context->locale, self::LIMIT)];
  }
}
