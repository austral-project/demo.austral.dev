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

use Austral\SeoBundle\Entity\Traits\TreePageParentTrait;
use Austral\SeoBundle\Entity\Traits\UrlParameterTrait;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;

/**
 * Website Page Trait.
 *
 * An entity with its page on the site, under the page of the back office that lists its class (field "entityExtends").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait WebsitePageTrait
{
  /** @use TreePageParentTrait<object> */
  use TreePageParentTrait;

  use UrlParameterTrait;

  /**
   * checkTreePageParent
   *
   * @param PageInterface $page
   *
   * @return bool
   */
  public function checkTreePageParent(PageInterface $page): bool
  {
    return true;
  }
}
