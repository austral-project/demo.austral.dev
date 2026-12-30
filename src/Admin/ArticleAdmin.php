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
use App\Entity\Article;
use App\Entity\Chef;
use App\EntityManager\ArticleEntityManager;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\FilterBundle\Filter\BooleanFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\DateField;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Article Admin.
 *
 * Module magazine/articles: the articles of the magazine, the last ones first. Their content is made of blocks.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(
  key: 'articles',
  parent: 'magazine',
  name: 'Articles',
  entityManager: ArticleEntityManager::class,
  entity: Article::class,
  picto: 'austral-picto/news',
  navigation: ['position' => 1],
)]
final class ArticleAdmin extends Admin
{
  use ChefsTrait;

  use ColorFieldTrait;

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
        ->orderBy("{$alias}.publishedAt", 'DESC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('title'))
      ->add(new DateColumn('publishedAt', ['date_format' => 'd/m/Y']))
      ->add(new SwitchColumn('isPublished', $event->toggle('isPublished')));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['properties' => ['translates.title', 'translates.summary']]))
      ->add(new BooleanFilter('isPublished'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $mapper->addFieldset('publication', 'fieldset.publication', Fieldset::POSITION_RIGHT)
      ->add(DateField::create('publishedAt', ['form_options' => ['input' => 'datetime_immutable'], 'datepicker_options' => ['language' => $event->getRequest()->getLocale()]]))
      ->add(EntityField::create('chef', Chef::class, ['query_builder' => $this->chefs(...)]))
      ->add(SwitchField::create('isPublished'));
    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('title', ['constraints' => [new NotBlank()]]))
      ->add(TextareaField::create('summary'))
      ->add(UploadField::create('image'))
      ->add($this->colorField());
    $mapper->addFieldset('content', 'fieldset.content')
      ->add(ContentBlockField::create('master'));
  }
}
