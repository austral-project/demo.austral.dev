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

/**
 * Articles Provider.
 *
 * The articles of the magazine, the last ones first.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ArticlesProvider implements DataProviderInterface
{
  /**
   * ArticlesProvider constructor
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
    return 'articles';
  }

  /**
   * {@inheritDoc}
   */
  public function provide(Block $block, RenderContext $context): array
  {
    return ['articles' => $this->catalog->articles((string) $context->locale)];
  }
}
