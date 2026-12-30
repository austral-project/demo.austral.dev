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

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;

/**
 * Translate Trait.
 *
 * What the translated entities have in common: their dates and their translations.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait TranslateTrait
{
  /** @use EntityTranslateMasterTrait<object> */
  use EntityTranslateMasterTrait;

  use EntityTimestampableTrait;

  /**
   * createNewTranslateByLanguage
   * A new translation in the current language, the referent when it is the first one.
   *
   * @return TranslateChildInterface<object>
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $class = $this->getTranslateClassname();
    $translate = new $class();
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }
}
