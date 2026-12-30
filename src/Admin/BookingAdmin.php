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

use App\Booking\BookingManager;
use App\Entity\Booking;
use App\Entity\WorkshopSession;
use App\EntityManager\BookingEntityManager;
use App\Enum\BookingStatus;
use App\Exception\BookingRefusedException;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\BatchAction;
use Austral\FilterBundle\Filter\EntityFilter;
use Austral\FilterBundle\Filter\EnumFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\ValueColumn;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Booking Admin.
 *
 * Module workshops/bookings: the bookings of the sessions, the last ones first. BookingManager saves them, with its rules: the
 * form and the status of the list by BookingAdminListener, the status of several bookings here, where each one can be refused.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(
  key: 'bookings',
  parent: 'workshops',
  name: 'Bookings',
  entityManager: BookingEntityManager::class,
  entity: Booking::class,
  picto: 'austral-picto/ticket',
  navigation: ['position' => 3],
  downloadFormats: ['csv', 'json', 'xlsx'],
  batchActions: true,
  disabledActions: ['duplicate'],
)]
final class BookingAdmin extends Admin
{
  /**
   * BookingAdmin constructor
   *
   * @param BookingManager $manager
   */
  public function __construct(private readonly BookingManager $manager)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    $alias = $event->getRootAlias();
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $event->getQueryBuilder()
        ->leftJoin("{$alias}.session", 'session')->addSelect('session')
        ->leftJoin('session.workshop', 'workshop')->addSelect('workshop')
        ->orderBy("{$alias}.created", 'DESC');
    }
    // The export reads the bookings one by one: Doctrine refuses a collection in its query
    if ($event->is(QueryAdminEvent::CONTEXT_LIST))
    {
      $event->getQueryBuilder()->leftJoin('workshop.translates', 'workshopTranslates')->addSelect('workshopTranslates');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $module = $event->getModule();
    $event->getMapper()
      ->add(new ValueColumn('reference'))
      ->add(new ValueColumn('firstname'))
      ->add(new ValueColumn('session'))
      ->add(new ValueColumn('seats'))
      ->add(new ChoicesColumn('status', ['choices' => [
        BookingStatus::Pending->value => ['label' => BookingStatus::Pending->label(), 'status' => 'warning'],
        BookingStatus::Confirmed->value => ['label' => BookingStatus::Confirmed->label(), 'status' => 'success'],
        BookingStatus::Cancelled->value => ['label' => BookingStatus::Cancelled->label(), 'status' => 'neutral'],
      ]] + $event->toggle('status')));
    $event->removeBatchAction('change.status')->addBatchAction(new BatchAction('status', [
      'label' => 'actions.status',
      'picto' => 'austral-picto/edit',
      'confirm' => 'confirm.batch_change',
      'choices' => array_map(static fn (BookingStatus $status): string => $status->label(), array_column(BookingStatus::cases(), null, 'value')),
      'granted' => static fn (?object $item = null): bool => $module->isGranted(ModuleAction::TOGGLE, $item),
      'handler' => $this->changeStatus(...),
    ]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['properties' => ['reference', 'firstname']]))
      ->add(new EntityFilter('session', ['class' => WorkshopSession::class, 'query_builder' => $this->sessions(...)]))
      ->add(new EnumFilter('status', ['enum' => BookingStatus::class, 'label_prefix' => 'choices.booking_status.']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(SelectField::create('status', [], ['enum' => BookingStatus::class, 'form_options' => ['choice_label' => static fn (BookingStatus $status): string => $status->label()]]));
    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(EntityField::create('session', WorkshopSession::class, ['required' => true, 'allow' => ['create' => false, 'edit' => false], 'query_builder' => $this->sessions(...)]))
      ->add(TextField::create('firstname', ['constraints' => [new NotBlank()]]))
      ->add(NumberField::create('seats', ['integer' => true, 'min' => 1, 'max' => 1000]));
  }

  /**
   * changeStatus
   * The status of the bookings selected: those refused by the rules are left out, with the reason.
   *
   * @param BatchAdminEvent $event
   *
   * @return void
   */
  private function changeStatus(BatchAdminEvent $event): void
  {
    $status = BookingStatus::from((string) $event->getValue());
    foreach ($event->getObjects() as $booking)
    {
      \assert($booking instanceof Booking);
      try
      {
        $this->manager->changeStatus($booking, $status);
      }
      catch (BookingRefusedException $exception)
      {
        $event->refuse($booking, $exception->getReason(), $exception->getParameters());
      }
    }
  }

  /**
   * sessions
   *
   * @param EntityRepository<WorkshopSession> $repository
   *
   * @return QueryBuilder
   */
  private function sessions(EntityRepository $repository): QueryBuilder
  {
    return $repository->createQueryBuilder('session')
      ->leftJoin('session.workshop', 'workshop')->addSelect('workshop')
      ->leftJoin('workshop.translates', 'workshopTranslate')->addSelect('workshopTranslate')
      ->orderBy('session.startAt', 'DESC');
  }
}
