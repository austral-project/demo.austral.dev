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

use App\Entity\Article;
use App\Entity\Recipe;
use App\Entity\Workshop;
use Austral\SeoBundle\Event\JsonLdVariablesEvent;
use Austral\SeoBundle\JsonLd\Variable\Variable;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Austral\SeoBundle\JsonLd\Variable\VariableType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Json Ld Variables Listener.
 *
 * The computed values of the structured data: the chef when he is published, the duration and the ingredients of a recipe, the next session of a workshop.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsEventListener(event: JsonLdVariablesEvent::NAME)]
final class JsonLdVariablesListener
{
  /**
   * __invoke
   *
   * @param JsonLdVariablesEvent $event
   *
   * @return void
   */
  public function __invoke(JsonLdVariablesEvent $event): void
  {
    if (VariableGroup::Object !== $event->getGroup())
    {
      return;
    }
    if (\in_array($event->getClass(), [Article::class, Recipe::class, Workshop::class], true))
    {
      $event->add(new Variable('object.publishedChef.name', VariableType::Text, VariableGroup::Object, 'fields.name.entitled', 'fields.chef.entitled', 'publishedChef.name'));
    }
    if (Recipe::class === $event->getClass())
    {
      $event->add(new Variable('object.isoDuration', VariableType::Text, VariableGroup::Object, 'fields.duration.entitled', path: 'isoDuration'))
        ->add(new Variable('object.ingredientLines', VariableType::Text, VariableGroup::Object, 'fieldset.ingredients', path: 'ingredientLines'));
    }
    if (Workshop::class === $event->getClass())
    {
      $event->add(new Variable('object.nextSession.startAt', VariableType::Date, VariableGroup::Object, 'fields.startAt.entitled', 'fields.session.entitled', 'nextSession.startAt'))
        ->add(new Variable('object.nextSession.endAt', VariableType::Date, VariableGroup::Object, 'fields.endAt.entitled', 'fields.session.entitled', 'nextSession.endAt'));
    }
  }
}
