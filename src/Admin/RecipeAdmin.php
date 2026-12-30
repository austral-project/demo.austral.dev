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
use App\Entity\Category;
use App\Entity\Chef;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\Tag;
use App\EntityManager\RecipeEntityManager;
use App\Enum\RecipeLevel;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\FilterBundle\Filter\BooleanFilter;
use Austral\FilterBundle\Filter\EntityFilter;
use Austral\FilterBundle\Filter\EnumFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\DateField;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Recipe Admin.
 *
 * Module cooking/recipes: the recipes, in the order of the site. Their level and their publication change from the list, for one or
 * several recipes.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(
  key: 'recipes',
  parent: 'cooking',
  name: 'Recipes',
  entityManager: RecipeEntityManager::class,
  entity: Recipe::class,
  picto: 'austral-picto/book-open',
  navigation: ['position' => 1],
  sortable: true,
  batchActions: true,
)]
final class RecipeAdmin extends Admin
{
  use ChefsTrait;

  use ColorFieldTrait;

  use PlaceLastTrait;

  /**
   * Last position of an ingredient.
   */
  private const int POSITION_MAX = 10000;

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
        ->leftJoin("{$alias}.category", 'category')->addSelect('category')
        ->leftJoin('category.translates', 'categoryTranslates')->addSelect('categoryTranslates');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->setPerPage(0);
    $event->getMapper()
      ->add(new ValueColumn('title'))
      ->add(new ValueColumn('category'))
      ->add(new ChoicesColumn('level', ['choices' => [
        RecipeLevel::Easy->value => ['label' => RecipeLevel::Easy->label(), 'status' => 'success'],
        RecipeLevel::Hard->value => ['label' => RecipeLevel::Hard->label(), 'status' => 'warning'],
      ]] + $event->toggle('level')))
      ->add(new SwitchColumn('isPublished', $event->toggle('isPublished')));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['properties' => ['translates.title', 'translates.content']]))
      ->add(new EntityFilter('category', ['class' => Category::class, 'query_builder' => $this->categories(...)]))
      ->add(new EnumFilter('level', ['enum' => RecipeLevel::class, 'label_prefix' => 'choices.recipe_level.']))
      ->add(new BooleanFilter('isPublished'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $recipe = $event->getObject();
    $language = $recipe instanceof Recipe ? $recipe->getLanguageCurrent() : null;
    $mapper->addFieldset('publication', 'fieldset.publication', Fieldset::POSITION_RIGHT)
      ->add(EntityField::create('category', Category::class, ['query_builder' => $this->categories(...)]))
      ->add(SwitchField::create('isPublished'));
    $mapper->addFieldset('recipe', 'fieldset.recipe')
      ->add(TextField::create('title', ['constraints' => [new NotBlank()]]))
      ->add(TextareaField::create('content', TextareaField::HEIGHT_BIG))
      ->addGroup('details')
        ->add(NumberField::create('servings', ['integer' => true, 'min' => 1, 'max' => 1000]))
        ->add(SelectField::create('level', [], ['enum' => RecipeLevel::class, 'form_options' => ['choice_label' => static fn (RecipeLevel $level): string => $level->label()]]));
    $mapper->addFieldset('ingredients', 'fieldset.ingredients')
      ->add(CollectionEmbedField::create('ingredients', [
        'button' => 'actions.add_ingredient',
        'entry' => ['mapper' => $this->ingredientMapper()],
        'sortable' => ['value' => 'position', 'editable' => true],
        'form_options' => ['by_reference' => false],
      ]));
    $mapper->addFieldset('presentation', 'fieldset.presentation')
      ->add(TextareaField::create('summary'))
      ->add(UploadField::create('image'))
      ->add($this->colorField())
      ->add(UploadField::create('document'));
    $mapper->addFieldset('more', 'fieldset.more')
      ->addGroup('organisation')
        ->add(NumberField::create('duration', ['integer' => true, 'min' => 1, 'max' => 10000, 'step' => 5, 'counter' => false]))
        ->add(DateField::create('publishedAt', ['form_options' => ['input' => 'datetime_immutable'], 'datepicker_options' => ['language' => $event->getRequest()->getLocale()]]))
        ->end()
      ->add(EntityField::create('chef', Chef::class, ['query_builder' => $this->chefs(...)]))
      ->add(EntityField::create('tags', Tag::class, ['multiple' => true, 'query_builder' => fn (EntityRepository $repository): QueryBuilder => $this->tags($repository, $language)]))
      ->add(SwitchField::create('isFeatured'));
  }

  /**
   * ingredientMapper
   * The form of an ingredient. Its position is written by the sortable list of the collection.
   *
   * @return FormMapper
   */
  private function ingredientMapper(): FormMapper
  {
    $mapper = new FormMapper('ingredient', RecipeIngredient::class);
    $mapper->addFieldset('ingredient', false)
      ->add(SymfonyField::create('position', HiddenType::class, [
        'auto_constraints' => false,
        'attr' => ['data-collection-sortabled' => ''],
        'setter' => static function (RecipeIngredient $ingredient, mixed $position): void {
          $ingredient->setPosition(is_numeric($position) ? max(0, min(self::POSITION_MAX, (int) $position)) : 0);
        },
      ]))
      ->addGroup('ingredient')
        ->add(TextField::create('name', ['size' => Group::SIZE_COL_6, 'constraints' => [new NotBlank()]]))
        ->add(NumberField::create('quantity', ['size' => Group::SIZE_COL_3, 'min' => 0, 'max' => 99999, 'counter' => false, 'form_options' => ['input' => 'string', 'scale' => 2]]))
        ->add(TextField::create('unit', ['size' => Group::SIZE_COL_3]));

    return $mapper;
  }

  /**
   * categories
   *
   * @param EntityRepository<Category> $repository
   *
   * @return QueryBuilder
   */
  private function categories(EntityRepository $repository): QueryBuilder
  {
    return $repository->createQueryBuilder('category')
      ->leftJoin('category.translates', 'categoryTranslate')->addSelect('categoryTranslate')
      ->orderBy('category.position', 'ASC');
  }

  /**
   * tags
   * By name in the language of the form.
   *
   * @param EntityRepository<Tag> $repository
   * @param string|null           $language
   *
   * @return QueryBuilder
   */
  private function tags(EntityRepository $repository, ?string $language): QueryBuilder
  {
    return $repository->createQueryBuilder('tag')
      ->leftJoin('tag.translates', 'tagTranslate')->addSelect('tagTranslate')
      ->leftJoin('tag.translates', 'tagCurrent', 'WITH', 'tagCurrent.language = :language')
      ->setParameter('language', $language)
      ->orderBy('tagCurrent.name', 'ASC');
  }
}
