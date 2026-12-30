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

use App\Admin\Traits\ColorFieldTrait;
use App\Admin\Traits\PlaceLastTrait;
use App\Entity\Chef;
use App\EntityManager\ChefEntityManager;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Chef Admin.
 *
 * Module cooking/chefs: the chefs of the house, in the order of the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(
  key: 'chefs',
  parent: 'cooking',
  name: 'Chefs',
  entityManager: ChefEntityManager::class,
  entity: Chef::class,
  picto: 'austral-picto/users',
  navigation: ['position' => 4],
  sortable: true,
)]
final class ChefAdmin extends Admin
{
  use ColorFieldTrait;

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
    $event->getMapper()
      ->add(new ValueColumn('name'))
      ->add(new SwitchColumn('isPublished', $event->toggle('isPublished')));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $mapper->addFieldset('publication', 'fieldset.publication', Fieldset::POSITION_RIGHT)
      ->add(SwitchField::create('isPublished'));
    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', ['constraints' => [new NotBlank()]]))
      ->add(TextField::create('short'))
      ->add(TextareaField::create('biography'))
      ->add(UploadField::create('image'))
      ->add($this->colorField());
  }
}
