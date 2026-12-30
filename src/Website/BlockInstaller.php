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

namespace App\Website;

use App\Entity\Austral\ContentBlockBundle\Component;
use App\Entity\Austral\ContentBlockBundle\ComponentValue;
use App\Entity\Austral\ContentBlockBundle\EditorComponent;
use App\Entity\Austral\ContentBlockBundle\EditorComponentType;
use App\Entity\Austral\WebsiteBundle\Page;
use App\Website\Exception\WebsiteException;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Block Installer.
 *
 * The first blocks of a page, of an article or of a navigation, from the files of content/. They are then changed in the back
 * office.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class BlockInstaller
{
  /**
   * Objects that a link can open, by their name in the files.
   */
  private const array LINKS = ['recipe' => 'Recipe', 'workshop' => 'Workshop', 'article' => 'Article'];

  /**
   * BlockInstaller constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param ContentFiles           $files
   */
  public function __construct(
    private EntityManagerInterface $entityManager,
    private ContentFiles $files,
  ) {
  }

  /**
   * install
   *
   * @param ComponentsInterface                                                            $owner
   * @param list<array{component: string, anchor?: string, values?: array<string, mixed>}> $blocks
   *
   * @return void
   *
   * @throws WebsiteException when a component, one of its fields, an object or an image is missing
   */
  public function install(ComponentsInterface $owner, array $blocks): void
  {
    foreach ($blocks as $position => $block)
    {
      $editorComponent = $this->entityManager->getRepository(EditorComponent::class)->findOneBy(['keyname' => $block['component']])
        ?? throw new WebsiteException(\sprintf('The component "%s" does not exist.', $block['component']));
      $component = new Component();
      $component->setEditorComponent($editorComponent)->setAnchor($block['anchor'] ?? null)->setPosition($position);
      $owner->addComponent(ComponentsInterface::DEFAULT_AREA, $component);
      $fields = $this->byKeyname($editorComponent->getRootFields());
      $this->check($block['values'] ?? [], $fields, $block['component']);
      foreach ($fields as $keyname => $field)
      {
        if (isset($block['values'][$keyname]))
        {
          $component->addComponentValue($this->value($component, $field, $block['values'][$keyname]));
        }
      }
      $this->entityManager->persist($component);
    }
    $this->entityManager->flush();
  }

  /**
   * value
   *
   * @param Component           $component
   * @param EditorComponentType $field
   * @param mixed               $content
   *
   * @return ComponentValue
   */
  private function value(Component $component, EditorComponentType $field, mixed $content): ComponentValue
  {
    $value = new ComponentValue();
    $value->setEditorComponentType($field);
    $class = (string) $field->getOption('entityClass');
    match ($field->getType())
    {
      'title' => $value->setContent($content)->setDataValue('tag', $field->getOption('tags')[0]),
      'choice' => $value->setDataValue('choice', [$content]),
      'object' => $value->setDataValue('objectId', $this->object($class, $content)),
      'objects' => $value->setDataValue('objectIds', array_map(fn (string $key): string => $this->object($class, $key), $content)),
      'button' => $this->link($value, $content),
      'image' => $this->image($value, $content),
      'list' => $this->rows($component, $value, $field, $content),
      default => $value->setContent(trim((string) $content)),
    };

    return $value;
  }

  /**
   * link
   *
   * @param ComponentValue                                                                                          $value
   * @param array{label: string, page?: string, recipe?: string, workshop?: string, article?: string, url?: string} $link  the key of a page or of an object, or an address
   *
   * @return void
   *
   * @throws WebsiteException when it has no destination
   */
  private function link(ComponentValue $value, array $link): void
  {
    $value->setContent($link['label']);
    $target = array_find_key(self::LINKS, static fn (string $class, string $name): bool => isset($link[$name]));
    match (true)
    {
      isset($link['page']) => $value->setLinkType('internal')->setLinkEntityKey('Page:'.$this->page($link['page'])->getId()),
      null !== $target => $value->setLinkType('internal')->setLinkEntityKey(self::LINKS[$target].':'.$this->object(self::LINKS[$target], $link[$target])),
      isset($link['url']) => $value->setLinkType('external')->setLinkUrl($link['url']),
      default => throw new WebsiteException(\sprintf('The link "%s" has no destination.', $link['label'])),
    };
  }

  /**
   * page
   *
   * @param string $keyname
   *
   * @return Page
   *
   * @throws WebsiteException when it does not exist
   */
  private function page(string $keyname): Page
  {
    return $this->entityManager->getRepository(Page::class)->findOneBy(['keyname' => $keyname])
      ?? throw new WebsiteException(\sprintf('The page "%s" does not exist.', $keyname));
  }

  /**
   * object
   * Only the id, as the lists of the back office have it when the field has its class: they do not find "Recipe:<id>", and the next
   * save of the page would remove it.
   *
   * @param string $class short name of the entity
   * @param string $key
   *
   * @return string
   *
   * @throws WebsiteException when the object does not exist
   */
  private function object(string $class, string $key): string
  {
    $id = ContentId::of($class, $key);
    /** @var class-string $entity */
    $entity = "App\\Entity\\{$class}";
    if (null === $this->entityManager->find($entity, $id))
    {
      throw new WebsiteException(\sprintf('The object "%s" (%s) does not exist.', $key, $class));
    }

    return $id;
  }

  /**
   * image
   *
   * @param ComponentValue                    $value
   * @param array{file: string, alt?: string} $image
   *
   * @return void
   */
  private function image(ComponentValue $value, array $image): void
  {
    $this->files->upload($value, $image['file']);
    $value->setImageAlt($image['alt'] ?? null);
  }

  /**
   * rows
   *
   * @param Component                  $component
   * @param ComponentValue             $value
   * @param EditorComponentType        $field
   * @param list<array<string, mixed>> $rows
   *
   * @return void
   */
  private function rows(Component $component, ComponentValue $value, EditorComponentType $field, array $rows): void
  {
    $children = $this->byKeyname($field->getChildren()->toArray());
    foreach ($rows as $row => $contents)
    {
      $this->check($contents, $children, (string) $field->getKeyname());
      foreach ($children as $keyname => $child)
      {
        if (isset($contents[$keyname]))
        {
          $childValue = $this->value($component, $child, $contents[$keyname]);
          $component->addComponentValue($childValue);
          $value->addChild($childValue, $row);
        }
      }
    }
  }

  /**
   * check
   * A text of the files is never lost.
   *
   * @param array<string, mixed>               $values
   * @param array<string, EditorComponentType> $fields
   * @param string                             $name
   *
   * @return void
   *
   * @throws WebsiteException when a value has no field
   */
  private function check(array $values, array $fields, string $name): void
  {
    $unknown = array_keys(array_diff_key($values, $fields));
    if ([] !== $unknown)
    {
      throw new WebsiteException(\sprintf('"%s" has no field "%s".', $name, implode('", "', $unknown)));
    }
  }

  /**
   * byKeyname
   *
   * @param array<EditorComponentTypeInterface> $fields
   *
   * @return array<string, EditorComponentType>
   */
  private function byKeyname(array $fields): array
  {
    $byKeyname = [];
    foreach ($fields as $field)
    {
      \assert($field instanceof EditorComponentType);
      $byKeyname[(string) $field->getKeyname()] = $field;
    }

    return $byKeyname;
  }
}
