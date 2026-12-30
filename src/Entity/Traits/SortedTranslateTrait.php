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

use Doctrine\ORM\Mapping as ORM;

/**
 * Sorted Translate Trait.
 *
 * What the translated entities sorted by hand have in common: their position and their translations.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait SortedTranslateTrait
{
  use TranslateTrait;

  /**
   * @var int
   */
  #[ORM\Column(name: 'position', type: 'integer', nullable: false)]
  protected int $position = 0;

  /**
   * getPosition
   *
   * @return int
   */
  public function getPosition(): int
  {
    return $this->position;
  }

  /**
   * setPosition
   *
   * @param int $position
   *
   * @return $this
   */
  public function setPosition(int $position): static
  {
    $this->position = $position;

    return $this;
  }
}
