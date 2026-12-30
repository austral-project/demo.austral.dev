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

namespace App\Admin;

use App\Entity\Tag;
use App\EntityManager\TagEntityManager;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\FormBundle\Field\ColorField;
use Austral\FormBundle\Field\TextField;
use Austral\ListBundle\Column\ValueColumn;
use Symfony\Component\Validator\Constraints\CssColor;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Tag Admin.
 *
 * Module cooking/tags: the tags of the recipes, by name in the language of the list.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(
  key: 'tags',
  parent: 'cooking',
  name: 'Tags',
  entityManager: TagEntityManager::class,
  entity: Tag::class,
  picto: 'austral-picto/tag',
  navigation: ['position' => 3],
)]
final class TagAdmin extends Admin
{
  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST))
    {
      $alias = $event->getRootAlias();
      $event->getQueryBuilder()
        ->leftJoin("{$alias}.translates", 'translates')->addSelect('translates')
        ->leftJoin("{$alias}.translates", 'current', 'WITH', 'current.language = :language')
        ->setParameter('language', $event->getModule()->getLanguage())
        ->orderBy('current.name', 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('name'))
      ->add(new ValueColumn('color'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', ['constraints' => [new NotBlank()]]))
      ->add(ColorField::create('color', ['constraints' => [new CssColor(CssColor::HEX_LONG)]]));
  }
}
