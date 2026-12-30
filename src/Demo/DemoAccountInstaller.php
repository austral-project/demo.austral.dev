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

namespace App\Demo;

use App\Website\Exception\WebsiteException;
use Austral\AdminBundle\Command\AdminRolesCommand;
use Austral\SecurityBundle\Entity\Interfaces\GroupInterface;
use Austral\SecurityBundle\Entity\Interfaces\RoleInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\EntityManager\GroupEntityManager;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Austral\SecurityBundle\EntityManager\RoleEntityManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Demo Account Installer.
 *
 * The demo account and its group. Unlike the contents, they do not belong to the back office: each installation gives them back
 * their rights, their login and their password. Names, language and theme are kept, visitors change them in "My account".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DemoAccountInstaller
{
  private const string GROUP = 'demo';
  private const string GROUP_NAME = 'Démo';

  /**
   * Everything on a module, except its "delete all".
   */
  private const array ALL = ['', '_CREATE', '_EDIT', '_DUPLICATE', '_DELETE', '_CHANGE'];

  /**
   * Rights of the group: role of a module => suffixes of its actions, '' to see it. A module that is not here is closed: accounts,
   * groups and roles, domains, configuration, tokens of the API, errors, history of the emails, and the components of the blocks
   * (they choose the Twig template and the fields "code" and "embed"). The protection of the URLs by password needs its own role
   * (ROLE_SEO_PROTECTION): without it a visitor cannot lock the site.
   */
  private const array RIGHTS = [
    'ROLE_COOKING_RECIPES' => self::ALL,
    'ROLE_COOKING_CATEGORIES' => self::ALL,
    'ROLE_COOKING_TAGS' => self::ALL,
    'ROLE_COOKING_CHEFS' => self::ALL,
    'ROLE_WORKSHOPS_WORKSHOPS' => self::ALL,
    'ROLE_WORKSHOPS_SESSIONS' => self::ALL,
    'ROLE_WORKSHOPS_BOOKINGS' => ['', '_CREATE', '_EDIT', '_DELETE', '_CHANGE', '_DOWNLOAD'],
    'ROLE_MAGAZINE_ARTICLES' => self::ALL,
    'ROLE_PAGES_MANAGE' => self::ALL,
    'ROLE_NAVIGATION' => self::ALL,
    'ROLE_CONTENT_BLOCK_LIBRARY' => self::ALL,
    // Preview of a block and choice of an internal link, in the editor of the blocks
    'ROLE_CONTENT_BLOCK_PREVIEW' => [''],
    'ROLE_CONTENT_BLOCK_LINK_SELECTOR' => [''],
    'ROLE_SEO_URL' => ['', '_EDIT', '_CHANGE'],
    'ROLE_SEO_REDIRECTION' => self::ALL,
    'ROLE_SEO_JSON_LD' => self::ALL,
    // Without the sending, tests included
    'ROLE_EMAIL_TEMPLATE' => [...self::ALL, '_PREVIEW'],
    // Without the permanent deletion of an object
    'ROLE_TRASH' => ['', '_RESTORE'],
    'ROLE_LOG_ACTIVITY' => ['', '_SHOW'],
    // The published content, without the drafts (_PREVIEW)
    'ROLE_API_EXPLORER' => ['', '_CALL', '_DESCRIPTION'],
  ];

  /**
   * DemoAccountInstaller constructor
   *
   * @param DemoAccount                 $account
   * @param UserEntityManagerInterface  $users
   * @param GroupEntityManager          $groups
   * @param RoleEntityManager           $roles
   * @param AdminRolesCommand           $rolesCommand
   * @param UserPasswordHasherInterface $hasher
   */
  public function __construct(
    private DemoAccount $account,
    private UserEntityManagerInterface $users,
    private GroupEntityManager $groups,
    private RoleEntityManager $roles,
    private AdminRolesCommand $rolesCommand,
    private UserPasswordHasherInterface $hasher,
  ) {
  }

  /**
   * install
   *
   * @return int number of accounts created
   *
   * @throws WebsiteException when the login of the demo is the one of another account, or when a role does not exist
   */
  public function install(): int
  {
    $group = $this->group();
    $user = $this->users->retrieveByLogin($this->account->username);
    $isNew = null === $user;
    $user ??= $this->users->create()
      ->setUsername($this->account->username)
      ->setFirstname($this->account->firstname)
      ->setLastname($this->account->lastname);
    if (!$this->account->is($user) || $user->isSuperAdmin() || null !== $this->users->retrieveLoginConflict($this->account->email, $user->getId()))
    {
      throw new WebsiteException('The login or the email of the demo account (parameter app.demo_account) is already used by another account.');
    }
    $user->setEmail($this->account->email)
      ->setTypeUser(UserInterface::USER_TYPE_ADMIN)
      ->setIsActive(true);
    foreach ($user->getSecurityRoles()->toArray() as $role)
    {
      $user->removeSecurityRole($role);
    }
    foreach ($user->getGroups()->toArray() as $other)
    {
      if ($other !== $group)
      {
        $user->removeGroup($other);
      }
    }
    $user->addGroup($group);
    // The same hash as long as it is right: another one would log out every visitor
    if ($isNew || !$this->hasher->isPasswordValid($user, $this->account->password))
    {
      $user->setPlainPassword($this->account->password);
    }
    $this->users->updateUser($user);

    return $isNew ? 1 : 0;
  }

  /**
   * group
   * With the rights of the demo, and nothing else.
   *
   * @return GroupInterface
   */
  private function group(): GroupInterface
  {
    $roles = $this->roles();
    $group = $this->groups->retrieveByKeyname(self::GROUP) ?? $this->groups->create()->setKeyname(self::GROUP);
    $group->setName(self::GROUP_NAME)->setIsShareable(false);
    foreach ($group->getParents()->toArray() as $parent)
    {
      $group->removeParent($parent);
    }
    foreach (array_keys($group->getScopes()) as $kind)
    {
      $group->setScope($kind, []);
    }
    foreach ($group->getRoles()->toArray() as $role)
    {
      if (!\in_array($role, $roles, true))
      {
        $group->removeRole($role);
      }
    }
    foreach ($roles as $role)
    {
      $group->addRole($role);
    }
    $this->groups->update($group);

    return $group;
  }

  /**
   * roles
   * The command creates the roles of the back office that are missing: the order of the two installations does not matter.
   *
   * @return list<RoleInterface>
   *
   * @throws WebsiteException when the roles cannot be created, or when one of the group does not exist
   */
  private function roles(): array
  {
    $output = new BufferedOutput();
    if (Command::SUCCESS !== $this->rolesCommand->run(new ArrayInput([]), $output))
    {
      throw new WebsiteException($output->fetch());
    }
    $existing = $this->roles->selectRoles();
    $roles = [];
    foreach (self::RIGHTS as $module => $suffixes)
    {
      foreach ($suffixes as $suffix)
      {
        $roles[] = $existing[$module.$suffix] ?? throw new WebsiteException(\sprintf('The role "%s" of the demo account does not exist.', $module.$suffix));
      }
    }

    return $roles;
  }
}
