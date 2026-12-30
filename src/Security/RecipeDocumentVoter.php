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

namespace App\Security;

use App\Entity\Recipe;
use Austral\EntityFileBundle\Security\PrivateFile;
use Austral\EntityFileBundle\Security\PrivateFileVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Recipe Document Voter.
 *
 * The PDF sheet of a recipe is a private file: everybody downloads the one of a published recipe, the others stay in the back
 * office.
 *
 * @extends Voter<string, PrivateFile<object>>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RecipeDocumentVoter extends Voter
{
  /**
   * {@inheritDoc}
   */
  protected function supports(string $attribute, mixed $subject): bool
  {
    return PrivateFileVoter::ATTRIBUTE === $attribute
      && $subject instanceof PrivateFile
      && $subject->object instanceof Recipe
      && 'document' === $subject->fieldname;
  }

  /**
   * {@inheritDoc}
   */
  protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
  {
    return $subject->object instanceof Recipe && $subject->object->getIsPublished();
  }
}
