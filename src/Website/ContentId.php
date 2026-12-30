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

use Ramsey\Uuid\Uuid;

/**
 * Content Id.
 *
 * The id of an object of the files of content/ comes from its key: it is always the same, and app:install finds the object again.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentId
{
  /**
   * of
   *
   * @param string $class short name of the entity (Recipe)
   * @param string $key   key in its file (apple-tart)
   *
   * @return string
   */
  public static function of(string $class, string $key): string
  {
    return Uuid::uuid5(Uuid::NAMESPACE_URL, "https://demo.austral.dev/{$class}/{$key}")->toString();
  }
}
