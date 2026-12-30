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

use App\Admin\Traits\PlaceLastTrait;
use App\Entity\Category;
use App\EntityManager\CategoryEntityManager;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\FormBundle\Field\TextField;
use Austral\ListBundle\Column\ValueColumn;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Category Admin.
 *
 * Module cooking/categories: the categories of the recipes, in the order of the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(
  key: 'categories',
  parent: 'cooking',
  name: 'Categories',
  entityManager: CategoryEntityManager::class,
  entity: Category::class,
  picto: 'austral-picto/folder',
  navigation: ['position' => 2],
  sortable: true,
)]
final class CategoryAdmin extends Admin
{
  use PlaceLastTrait;

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST))
    {
      $alias = $event->getRootAlias();
      $event->getQueryBuilder()
        ->leftJoin("{$alias}.translates", 'translates')->addSelect('translates');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->setPerPage(0);
    $event->getMapper()->add(new ValueColumn('name'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', ['constraints' => [new NotBlank()]]));
  }
}
