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

use App\Entity\Recipe;
use App\Entity\WorkshopSession;
use App\Website\Catalog;
use Austral\ContentBlockBundle\DataProvider\DataProviderInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Value\Choice;

/**
 * Chefs Provider.
 *
 * The chefs; in detail (field "view"), with their recipes and their next session.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ChefsProvider implements DataProviderInterface
{
  /**
   * ChefsProvider constructor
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
    return 'chefs';
  }

  /**
   * {@inheritDoc}
   */
  public function provide(Block $block, RenderContext $context): array
  {
    $view = $block->values['view'] ?? null;
    $isFull = $view instanceof Choice && 'full' === $view->getValue();
    $recipes = $isFull ? $this->catalog->recipes((string) $context->locale) : [];
    $sessions = $isFull ? $this->catalog->sessions((string) $context->locale) : [];
    $chefs = [];
    foreach ($this->catalog->chefs() as $chef)
    {
      $chefs[] = [
        'chef' => $chef,
        'recipes' => array_values(array_filter($recipes, static fn (Recipe $recipe): bool => $chef === $recipe->getChef())),
        'session' => array_find($sessions, static fn (WorkshopSession $session): bool => $chef === $session->getWorkshop()?->getChef()),
      ];
    }

    return ['chefs' => $chefs];
  }
}
