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

namespace App\Enum;

/**
 * Recipe Level.
 *
 * The level of a recipe.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum RecipeLevel: string
{
  case Easy = 'easy';
  case Hard = 'hard';

  /**
   * label
   *
   * @return string translation key, domain austral
   */
  public function label(): string
  {
    return "choices.recipe_level.{$this->value}";
  }
}
