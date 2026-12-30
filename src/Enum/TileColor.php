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
 * Tile Color.
 *
 * The background of a tile of the site: a light tone of the design system (class "color-<value>").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum TileColor: string
{
  case None = 'none';
  case Blue = 'blue';
  case Green = 'green';
  case Yellow = 'yellow';
  case Pink = 'pink';
  case Purple = 'purple';

  /**
   * label
   *
   * @return string translation key, domain austral
   */
  public function label(): string
  {
    return "choices.tile_color.{$this->value}";
  }
}
