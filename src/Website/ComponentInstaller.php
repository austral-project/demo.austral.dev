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

use App\Entity\Austral\ContentBlockBundle\EditorComponent;
use App\Entity\Austral\ContentBlockBundle\EditorComponentType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Component Installer.
 *
 * The components of the site, one by section, described in config/website/components.yaml: a section is a container that has its
 * own fields and accepts no block, for the entities "owners". A component that exists is never changed, but for the API: its channel is added
 * when it is missing.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ComponentInstaller
{
  /**
   * ComponentInstaller constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param string                 $directory
   * @param string                 $apiChannel    channel of the blocks in the API, in JSON: no template
   */
  public function __construct(
    private EntityManagerInterface $entityManager,
    #[Autowire('%kernel.project_dir%/config/website')] private string $directory,
    #[Autowire('%austral_api.content_block.channel%')] private string $apiChannel,
  ) {
  }

  /**
   * install
   *
   * @return list<string> keynames of the components created
   */
  public function install(): array
  {
    $created = [];
    $position = 0;
    foreach (Yaml::parseFile($this->directory.'/components.yaml') as $keyname => $definition)
    {
      ++$position;
      $existing = $this->entityManager->getRepository(EditorComponent::class)->findOneBy(['keyname' => $keyname]);
      if (null !== $existing)
      {
        // Installed before the API: without this, its blocks are not in the pages of the API
        if (!isset($existing->getTemplates()[$this->apiChannel]))
        {
          $existing->setTemplate($this->apiChannel, true);
        }
        continue;
      }
      $component = new EditorComponent();
      $component->setKeyname($keyname)
        ->setName($definition['name'])
        ->setTranslations(['en' => ['name' => $definition['en']]])
        ->setCategory('container')
        ->setIsContainer(true)
        ->setPosition($position)
        ->setTemplate('web', \sprintf('website/%s.html.twig', substr($keyname, \strlen('site-'))))
        ->setTemplate($this->apiChannel, true)
        ->setAccepts(['blocks' => false])
        ->setDataProvider($definition['provider'] ?? null)
        ->setRestrictions(array_map(static fn (string $owner): array => ['value' => "{$owner}:all", 'condition' => 'include', 'area' => 'master', 'container' => 'all'], $definition['owners']));
      $this->addFields($component, $definition['fields'], null);
      $this->entityManager->persist($component);
      $created[] = $keyname;
    }
    $this->entityManager->flush();

    return $created;
  }

  /**
   * addFields
   *
   * @param EditorComponent                                                                                                                            $component
   * @param array<string, array{type: string, name: string, en: string, options?: array<string, mixed>, fields?: array<string, array<string, mixed>>}> $fields
   * @param EditorComponentType|null                                                                                                                   $list      the list they belong to
   *
   * @return void
   */
  private function addFields(EditorComponent $component, array $fields, ?EditorComponentType $list): void
  {
    $position = 0;
    foreach ($fields as $keyname => $definition)
    {
      $field = new EditorComponentType();
      $field->setKeyname($keyname)
        ->setName($definition['name'])
        ->setTranslations(['en' => ['name' => $definition['en']]])
        ->setType($definition['type'])
        ->setOptions($definition['options'] ?? [])
        ->setPosition($position++);
      $component->addField($field);
      $list?->addChild($field);
      $this->addFields($component, $definition['fields'] ?? [], $field);
    }
  }
}
