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

use App\Admin\Traits\ChefsTrait;
use App\Admin\Traits\ColorFieldTrait;
use App\Admin\Traits\PlaceLastTrait;
use App\Entity\Chef;
use App\Entity\Recipe;
use App\Entity\Workshop;
use App\EntityManager\WorkshopEntityManager;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\FilterBundle\Filter\BooleanFilter;
use Austral\FilterBundle\Filter\EntityFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\ToolsBundle\Enum\PriceFormat;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Workshop Admin.
 *
 * Module workshops/workshops: the workshops of the house, in the order of the site. Their dates are in the module of the sessions.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(
  key: 'workshops',
  parent: 'workshops',
  name: 'Workshops',
  entityManager: WorkshopEntityManager::class,
  entity: Workshop::class,
  picto: 'austral-picto/award',
  navigation: ['position' => 1],
  sortable: true,
)]
final class WorkshopAdmin extends Admin
{
  use ChefsTrait;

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
        ->leftJoin("{$alias}.translates", 'translates')->addSelect('translates')
        ->leftJoin("{$alias}.chef", 'chef')->addSelect('chef');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->setPerPage(0);
    $format = 'fr' === $event->getRequest()->getLocale() ? PriceFormat::SpaceComma : PriceFormat::SymbolCommaDot;
    $event->getMapper()
      ->add(new ValueColumn('title'))
      ->add(new ValueColumn('chef'))
      ->add(new ValueColumn('price', ['format' => static fn (mixed $price): string => $format->format($price, '€')]))
      ->add(new SwitchColumn('isPublished', $event->toggle('isPublished')));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['properties' => ['translates.title', 'translates.content']]))
      ->add(new EntityFilter('chef', ['class' => Chef::class, 'query_builder' => $this->chefs(...)]))
      ->add(new BooleanFilter('isPublished'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $mapper->addFieldset('publication', 'fieldset.publication', Fieldset::POSITION_RIGHT)
      ->add(EntityField::create('chef', Chef::class, ['query_builder' => $this->chefs(...)]))
      ->add(NumberField::create('price', ['min' => 0, 'max' => 99999, 'counter' => false, 'after' => '€', 'form_options' => ['input' => 'string', 'scale' => 2]]))
      ->add(SwitchField::create('isPublished'));
    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('title', ['constraints' => [new NotBlank()]]))
      ->add(TextareaField::create('summary'))
      ->add(TextareaField::create('content', TextareaField::HEIGHT_BIG))
      ->add(UploadField::create('image'))
      ->add($this->colorField());
    $mapper->addFieldset('recipes', 'fieldset.recipes')
      ->add(EntityField::create('recipes', Recipe::class, ['multiple' => true, 'allow' => ['create' => false], 'query_builder' => $this->recipes(...)]));
  }

  /**
   * recipes
   *
   * @param EntityRepository<Recipe> $repository
   *
   * @return QueryBuilder
   */
  private function recipes(EntityRepository $repository): QueryBuilder
  {
    return $repository->createQueryBuilder('recipe')
      ->leftJoin('recipe.translates', 'recipeTranslate')->addSelect('recipeTranslate')
      ->orderBy('recipe.position', 'ASC');
  }
}
