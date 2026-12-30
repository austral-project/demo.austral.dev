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

use App\Entity\Chef;

/**
 * Published Chef Trait.
 *
 * The chef of an entity (property "chef") as the site shows it: a chef not published is not named.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait PublishedChefTrait
{
  /**
   * getPublishedChef
   *
   * @return Chef|null
   */
  public function getPublishedChef(): ?Chef
  {
    return true === $this->chef?->getIsPublished() ? $this->chef : null;
  }
}
