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

use Austral\Contracts\Translate\TranslateMasterInterface;

/**
 * Published Interface.
 *
 * An entity with its page on the site: its field isPublished gives the status of its URLs (App\EventListener\PublicationListener).
 *
 * @extends TranslateMasterInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface PublishedInterface extends TranslateMasterInterface
{
  /**
   * getIsPublished
   *
   * @return bool
   */
  public function getIsPublished(): bool;

  /**
   * setIsPublished
   *
   * @param bool $isPublished
   *
   * @return $this
   */
  public function setIsPublished(bool $isPublished): static;
}
