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

namespace App\Entity\Interfaces;

/**
 * Sorted Interface.
 *
 * An entity sorted by hand in the back office (SortedTranslateTrait).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface SortedInterface
{
  /**
   * getPosition
   *
   * @return int
   */
  public function getPosition(): int;

  /**
   * setPosition
   *
   * @param int $position
   *
   * @return $this
   */
  public function setPosition(int $position): static;
}
