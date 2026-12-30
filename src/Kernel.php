<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
  use MicroKernelTrait;

  /**
   * The dates of the site, and the ones saved without time zone in the database, are those of APP_TIMEZONE.
   */
  public function __construct(string $environment, bool $debug)
  {
    date_default_timezone_set(($_SERVER['APP_TIMEZONE'] ?? '') ?: 'Europe/Paris');
    parent::__construct($environment, $debug);
  }
}
