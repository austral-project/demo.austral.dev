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
 * Sessions Provider.
 *
 * The next sessions of the workshops, the full ones too: all of them, or the number of the block.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class SessionsProvider implements DataProviderInterface
{
  /**
   * SessionsProvider constructor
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
    return 'sessions';
  }

  /**
   * {@inheritDoc}
   */
  public function provide(Block $block, RenderContext $context): array
  {
    $number = $block->values['number'] ?? null;

    return ['sessions' => \array_slice($this->catalog->sessions((string) $context->locale), 0, null !== $number ? (int) $number : null)];
  }
}
