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

namespace App\Entity\Traits;

use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileCropperTrait;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Doctrine\ORM\Mapping as ORM;

/**
 * Image Trait.
 *
 * The public image of an entity, cropped for the desktop and the mobile. Its alternative text (imageAlt) is in the translations
 * of the entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait ImageTrait
{
  /** @use EntityFileTrait<object> */
  use EntityFileTrait;

  /** @use EntityFileCropperTrait<object> */
  use EntityFileCropperTrait;

  /**
   * @var string|null
   */
  #[AustralFile\UploadParameters(configName: 'default_image', sizeMax: '2M', altField: 'imageAlt')]
  #[AustralFile\Croppers(['desktop', 'mobile'])]
  #[ORM\Column(name: 'image', type: 'string', length: 255, nullable: true)]
  protected ?string $image = null;

  /**
   * getImage
   *
   * @return string|null
   */
  public function getImage(): ?string
  {
    return $this->image;
  }

  /**
   * setImage
   *
   * @param string|null $image
   *
   * @return $this
   */
  public function setImage(?string $image): static
  {
    $this->image = $image;

    return $this;
  }
}
