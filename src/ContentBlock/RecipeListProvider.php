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
use App\Website\RecipeCriteria;
use Austral\ContentBlockBundle\DataProvider\DataProviderInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;

/**
 * Recipe List Provider.
 *
 * The recipes, with the filters and the page of the address.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RecipeListProvider implements DataProviderInterface
{
  /**
   * RecipeListProvider constructor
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
    return 'recipe-list';
  }

  /**
   * {@inheritDoc}
   */
  public function provide(Block $block, RenderContext $context): array
  {
    $categories = $this->catalog->categories();
    $criteria = RecipeCriteria::fromRequest($context->request, $categories);
    $recipes = $this->catalog->recipes((string) $context->locale, $criteria);

    return [
      'categories' => $categories,
      'criteria' => $criteria,
      'recipes' => \array_slice($recipes, 0, $criteria->getLimit()),
      'total' => \count($recipes),
    ];
  }
}
