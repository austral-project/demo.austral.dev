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

namespace App\Repository;

use App\Entity\RecipeIngredient;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Recipe Ingredient Repository.
 *
 * @extends EntityRepository<RecipeIngredient>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RecipeIngredientRepository extends EntityRepository
{
}
