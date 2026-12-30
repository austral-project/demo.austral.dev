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

use App\Entity\Workshop;
use App\Entity\WorkshopSession;
use App\EntityManager\WorkshopSessionEntityManager;
use App\Enum\SessionStatus;
use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Attribute\AsAdminModule;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\DeleteAdminEvent;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\FilterBundle\Filter\EntityFilter;
use Austral\FilterBundle\Filter\EnumFilter;
use Austral\FilterBundle\Filter\RangeFilter;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Validator\Constraints\GreaterThan;

/**
 * Workshop Session Admin.
 *
 * Module workshops/sessions: the dates of the workshops, with their seats taken. BookingManager saves them (see
 * BookingAdminListener): their capacity stays above the seats taken.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsAdminModule(
  key: 'sessions',
  parent: 'workshops',
  name: 'Sessions',
  entityManager: WorkshopSessionEntityManager::class,
  entity: WorkshopSession::class,
  picto: 'austral-picto/calendar',
  navigation: ['position' => 2],
)]
final class WorkshopSessionAdmin extends Admin
{
  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [AdminEvents::DELETE => 'refuseBooked'];
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST))
    {
      $alias = $event->getRootAlias();
      $event->getQueryBuilder()
        ->leftJoin("{$alias}.workshop", 'workshop')->addSelect('workshop')
        ->leftJoin('workshop.translates', 'workshopTranslates')->addSelect('workshopTranslates')
        ->leftJoin("{$alias}.bookings", 'bookings')->addSelect('bookings')
        ->orderBy("{$alias}.startAt", 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('workshop'))
      ->add(new DateColumn('startAt', ['date_format' => 'd/m/Y H:i']))
      ->add(new ValueColumn('seats', ['getter' => static fn (WorkshopSession $session): string => "{$session->getSeatsTaken()} / {$session->getCapacity()}"]))
      ->add(new ChoicesColumn('status', ['choices' => [
        SessionStatus::Open->value => ['label' => SessionStatus::Open->label(), 'status' => 'success'],
        SessionStatus::Cancelled->value => ['label' => SessionStatus::Cancelled->label(), 'status' => 'error', 'confirm' => true],
      ]] + $event->toggle('status')));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new EntityFilter('workshop', ['class' => Workshop::class, 'query_builder' => $this->workshops(...)]))
      ->add(new RangeFilter('startAt'))
      ->add(new EnumFilter('status', ['enum' => SessionStatus::class, 'label_prefix' => 'choices.session_status.']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(SelectField::create('status', [], ['enum' => SessionStatus::class, 'form_options' => ['choice_label' => static fn (SessionStatus $status): string => $status->label()]]));
    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(EntityField::create('workshop', Workshop::class, ['required' => true, 'query_builder' => $this->workshops(...)]))
      ->addGroup('dates')
        ->add(SymfonyField::create('startAt', DateTimeType::class, ['form_options' => ['widget' => 'single_text', 'input' => 'datetime_immutable']]))
        ->add(SymfonyField::create('endAt', DateTimeType::class, [
          'constraints' => [new GreaterThan(propertyPath: 'parent.all[startAt].data')],
          'form_options' => ['widget' => 'single_text', 'input' => 'datetime_immutable'],
        ]))
        ->end()
      ->add(NumberField::create('capacity', ['integer' => true, 'min' => 1, 'max' => 1000]));
  }

  /**
   * refuseBooked
   * A session that has bookings, even cancelled, is not deleted: it can be cancelled.
   *
   * @param DeleteAdminEvent $event
   *
   * @return void
   */
  protected function refuseBooked(DeleteAdminEvent $event): void
  {
    $session = $event->getObject();
    if ($session instanceof WorkshopSession && !$session->getBookings()->isEmpty())
    {
      $event->refuse('sessions.refused.booked', ['%name%' => (string) $session]);
    }
  }

  /**
   * workshops
   *
   * @param EntityRepository<Workshop> $repository
   *
   * @return QueryBuilder
   */
  private function workshops(EntityRepository $repository): QueryBuilder
  {
    return $repository->createQueryBuilder('workshop')
      ->leftJoin('workshop.translates', 'workshopTranslate')->addSelect('workshopTranslate')
      ->orderBy('workshop.position', 'ASC');
  }
}
