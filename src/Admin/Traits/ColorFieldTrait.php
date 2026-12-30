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

namespace App\Admin\Traits;

use App\Enum\TileColor;
use Austral\FormBundle\Field\SelectField;

/**
 * Color Field Trait.
 *
 * The field of the color of a tile on the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait ColorFieldTrait
{
  /**
   * colorField
   *
   * @return SelectField
   */
  private function colorField(): SelectField
  {
    return SelectField::create('color', [], ['enum' => TileColor::class, 'form_options' => ['choice_label' => static fn (TileColor $color): string => $color->label()]]);
  }
}
