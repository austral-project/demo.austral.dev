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

namespace App\Website\Exception;

/**
 * Website Exception.
 *
 * The content of the site cannot be installed: a component, an object or a file is missing.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebsiteException extends \RuntimeException
{
}
