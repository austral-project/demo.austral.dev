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

use App\Website\Exception\WebsiteException;
use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\EntityFileBundle\File\Upload\FileUploader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Content Files.
 *
 * The files of the contents of the site: content/<name>.yaml and the images of assets/content.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ContentFiles
{
  /**
   * Every file of content/.
   */
  private const array NAMES = ['pages', 'categories', 'tags', 'chefs', 'recipes', 'workshops', 'firstnames', 'articles', 'navigations', 'seo'];

  /**
   * ContentFiles constructor
   *
   * @param Mapping      $mapping
   * @param FileUploader $fileUploader
   * @param string       $contentDirectory
   * @param string       $imageDirectory
   */
  public function __construct(
    private Mapping $mapping,
    private FileUploader $fileUploader,
    #[Autowire('%app.content_directory%')] private string $contentDirectory,
    #[Autowire('%app.image_directory%')] private string $imageDirectory,
  ) {
  }

  /**
   * check
   * Every content can be read, and every image exists.
   *
   * @return void
   *
   * @throws WebsiteException when a file is missing or is not valid
   */
  public function check(): void
  {
    foreach (self::NAMES as $name)
    {
      $contents = $this->read($name);
      // "image" of an object, "file" of the image of a block
      array_walk_recursive($contents, function (mixed $value, int|string $key): void {
        if (\in_array($key, ['image', 'file'], true))
        {
          $this->imagePath((string) $value);
        }
      });
    }
  }

  /**
   * read
   *
   * @param string $name
   *
   * @return array<int|string, mixed>
   *
   * @throws WebsiteException when the file does not exist or is not valid
   */
  public function read(string $name): array
  {
    $path = "{$this->contentDirectory}/{$name}.yaml";
    if (!is_file($path))
    {
      throw new WebsiteException(\sprintf('The content "%s" does not exist.', $path));
    }

    try
    {
      return (array) Yaml::parseFile($path);
    }
    catch (ParseException $exception)
    {
      throw new WebsiteException($exception->getMessage(), previous: $exception);
    }
  }

  /**
   * upload
   * Gives an image to a field of an object.
   *
   * @param FileInterface<object> $object
   * @param string                $file   from assets/content
   * @param string                $field
   *
   * @return void
   *
   * @throws WebsiteException when the image does not exist
   */
  public function upload(FileInterface $object, string $file, string $field = 'image'): void
  {
    $path = $this->imagePath($file);
    // The upload moves the file: the one of the project is kept
    $copy = (string) tempnam(sys_get_temp_dir(), 'demo-content');
    copy($path, $copy);
    $mapping = $this->mapping->getFieldsMappingByFieldname($object->getClassnameForMapping(), FieldFileMapping::class, $field);
    $this->fileUploader->uploadFile($mapping, $object, new UploadedFile($copy, basename($file), test: true));
  }

  /**
   * imagePath
   *
   * @param string $file from assets/content
   *
   * @return string
   *
   * @throws WebsiteException when the image does not exist
   */
  private function imagePath(string $file): string
  {
    $path = "{$this->imageDirectory}/{$file}";
    if (!is_file($path))
    {
      throw new WebsiteException(\sprintf('The image "%s" does not exist.', $path));
    }

    return $path;
  }
}
