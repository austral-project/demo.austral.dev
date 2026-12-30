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

use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Demo Account.
 *
 * The account that every visitor of the back office shares: its login and its password are public (parameter app.demo_account). The
 * other accounts, root included, are never concerned by its limits.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DemoAccount
{
  /**
   * Login, never changed by the visitors: it is what makes this account the demo one
   *
   * @var string
   */
  public string $username;

  /**
   * @var string
   */
  public string $email;

  /**
   * Public
   *
   * @var string
   */
  public string $password;

  /**
   * @var string
   */
  public string $firstname;

  /**
   * @var string
   */
  public string $lastname;

  /**
   * DemoAccount constructor
   *
   * @param array{username: string, email: string, password: string, firstname: string, lastname: string} $account
   * @param Security                                                                                      $security
   */
  public function __construct(#[Autowire('%app.demo_account%')] array $account, private Security $security)
  {
    $this->username = $account['username'];
    $this->email = $account['email'];
    $this->password = $account['password'];
    $this->firstname = $account['firstname'];
    $this->lastname = $account['lastname'];
  }

  /**
   * is
   *
   * @param object|null $user
   *
   * @return bool
   */
  public function is(?object $user): bool
  {
    return $user instanceof UserInterface && $user->getUsername() === $this->username;
  }

  /**
   * current
   *
   * @return UserInterface|null the user connected, when he uses the demo account
   */
  public function current(): ?UserInterface
  {
    $user = $this->security->getUser();

    return $user instanceof UserInterface && $this->is($user) ? $user : null;
  }
}
