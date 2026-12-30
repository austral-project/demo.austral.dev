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

namespace App\EventListener;

use App\Entity\RecipeTranslate;
use Austral\EntityBundle\Event\EntityManagerEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Recipe Duplicate Listener.
 *
 * The copy of a translation of a recipe has its own ingredients: when a recipe is duplicated, and when a translation is created
 * from the referent one. Not in RecipeTranslate::__clone(): the referent translation is also cloned to show a recipe in a
 * language that it does not have, and each recipe of a list would load its ingredients.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsEventListener(event: EntityManagerEvent::EVENT_DUPLICATE)]
final class RecipeDuplicateListener
{
  /**
   * __invoke
   *
   * @param EntityManagerEvent<object> $event
   *
   * @return void
   */
  public function __invoke(EntityManagerEvent $event): void
  {
    $translate = $event->getObject();
    $source = $event->getSourceObject();
    if ($translate instanceof RecipeTranslate && $source instanceof RecipeTranslate)
    {
      $translate->copyIngredients($source);
    }
  }
}
