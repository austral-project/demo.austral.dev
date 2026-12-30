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

namespace App\Entity\Traits;

use App\Enum\TileColor;
use Doctrine\ORM\Mapping as ORM;

/**
 * Color Trait.
 *
 * The color of the tile of an entity on the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait ColorTrait
{
  /**
   * @var TileColor
   */
  #[ORM\Column(name: 'color', type: 'string', length: 16, enumType: TileColor::class, nullable: false)]
  protected TileColor $color = TileColor::None;

  /**
   * getColor
   *
   * @return TileColor
   */
  public function getColor(): TileColor
  {
    return $this->color;
  }

  /**
   * setColor
   *
   * @param TileColor $color
   *
   * @return $this
   */
  public function setColor(TileColor $color): static
  {
    $this->color = $color;

    return $this;
  }
}
