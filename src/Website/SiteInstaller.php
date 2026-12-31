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

use App\Entity\Austral\ContentBlockBundle\Navigation;
use App\Entity\Austral\ContentBlockBundle\NavigationTranslate;
use App\Entity\Austral\WebsiteBundle\Page;
use App\Website\Exception\WebsiteException;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\DomainBundle\Bridge\Seo\DomainUrlContextProvider;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\DomainBundle\EntityManager\DomainEntityManager;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\TrashBundle\Filter\FilterScope;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Site Installer.
 *
 * The domain, the pages (content/pages.yaml) and the navigations (content/navigations.yaml) of the site, in every language. What
 * exists, even in the trash, is not changed: it belongs to the back office.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class SiteInstaller
{
  private const string KEYNAME = 'demo';
  private const string HOST = 'demo.austral.dev';
  private const string NAME = "La Table d'Austral";

  /**
   * Template of the navigations: their links only, in the header or in the footer.
   */
  private const string NAVIGATION_TEMPLATE = 'website/navigation.html.twig';

  /**
   * SiteInstaller constructor
   *
   * @param EntityManagerInterface      $entityManager
   * @param DomainEntityManager<object> $domains
   * @param PageEntityManager           $pages
   * @param FilterScope                 $filterScope
   * @param BlockInstaller              $blockInstaller
   * @param ContentFiles                $files
   * @param string                      $environment    environment of the site (AUSTRAL_HTTP_ENV)
   * @param list<string>                $languages      the first one is the referent of the translations
   */
  public function __construct(
    private EntityManagerInterface $entityManager,
    private DomainEntityManager $domains,
    private PageEntityManager $pages,
    #[Autowire(service: FilterScope::class)] private FilterScope $filterScope,
    private BlockInstaller $blockInstaller,
    private ContentFiles $files,
    #[Autowire('%env(AUSTRAL_HTTP_ENV)%')] private string $environment,
    #[Autowire('%austral_admin.languages.content%')] private array $languages,
  ) {
  }

  /**
   * installDomain
   * The demonstration is out of the search engines, by the meta robots of its pages: robots.txt stays open, the social networks read
   * the pages to show them. A site already installed gets this setting when it has none.
   *
   * @param string|null $host host of the site on this environment, out of the production
   *
   * @return DomainInterface<object>
   */
  public function installDomain(?string $host = null): DomainInterface
  {
    $site = $this->domain(self::KEYNAME);
    if (null === $site)
    {
      $site = $this->domains->create();
      $site->setKeyname(self::KEYNAME)
        ->setName(self::NAME)
        ->setDomain(self::HOST)
        ->setIsMaster(true)
        ->setIsEnabled(true)
        ->setConfigKey(DomainUrlContextProvider::CONFIG_KEY_TITLE_SUFFIX, '- '.self::NAME)
        ->setConfigKey(DomainUrlContextProvider::CONFIG_KEY_TITLE_SUFFIX_HOMEPAGE, '- '.self::NAME);
      $this->domains->update($site);
    }
    foreach ([DomainUrlContextProvider::CONFIG_KEY_IS_INDEX, DomainUrlContextProvider::CONFIG_KEY_IS_FOLLOW] as $key)
    {
      if (null === $site->getConfigKey($key))
      {
        $this->domains->update($site->setConfigKey($key, false));
      }
    }
    if (null !== $host)
    {
      $keyname = self::KEYNAME.'-'.$this->environment;
      $virtual = $this->domain($keyname) ?? $this->domains->create()
        ->setKeyname($keyname)
        ->setName(\sprintf('%s (%s)', self::NAME, $this->environment));
      $virtual->setDomain($host)
        ->setDomainEnv($this->environment)
        ->setIsVirtual(true)
        ->setMaster($site)
        ->setIsEnabled(true);
      $this->domains->update($virtual);
    }

    return $site;
  }

  /**
   * installPages
   * Before the recipes, the workshops and the articles: their URLs are under the page that lists them.
   *
   * @param DomainInterface<object> $site
   *
   * @return list<string> keynames of the pages created, without their blocks
   */
  public function installPages(DomainInterface $site): array
  {
    $created = [];
    $homepage = null;
    foreach ($this->files->read('pages') as $keyname => $values)
    {
      $page = $this->page((string) $keyname, $site);
      if (null === $page)
      {
        $page = $this->createPage((string) $keyname, $site, $homepage, $values);
        $created[] = (string) $keyname;
      }
      $homepage ??= $page;
    }

    return $created;
  }

  /**
   * installPageBlocks
   * After the objects that the blocks show.
   *
   * @param DomainInterface<object> $site
   * @param list<string>            $keynames pages just created
   *
   * @return void
   */
  public function installPageBlocks(DomainInterface $site, array $keynames): void
  {
    foreach (array_intersect_key($this->files->read('pages'), array_flip($keynames)) as $keyname => $values)
    {
      $page = $this->page((string) $keyname, $site);
      foreach ($this->languages as $language)
      {
        $translate = $page?->getTranslateByLanguage($language);
        if ($translate instanceof ComponentsInterface)
        {
          $this->blockInstaller->install($translate, $values[$language]['blocks'] ?? []);
        }
      }
    }
  }

  /**
   * installNavigations
   *
   * @param DomainInterface<object> $site
   *
   * @return int number of navigations created
   */
  public function installNavigations(DomainInterface $site): int
  {
    $count = 0;
    foreach ($this->files->read('navigations') as $keyname => $values)
    {
      if (null !== $this->entityManager->getRepository(Navigation::class)->findOneBy(['keyname' => $keyname, 'domainId' => $site->getId()]))
      {
        continue;
      }
      $navigation = new Navigation();
      $navigation->setKeyname($keyname)->setTemplatePath(self::NAVIGATION_TEMPLATE)->setDomainId($site->getId());
      $translates = [];
      foreach ($this->languages as $language)
      {
        $navigation->setCurrentLanguage($language);
        $translate = $navigation->createNewTranslateByLanguage();
        \assert($translate instanceof NavigationTranslate);
        $translates[$language] = $translate->setName($values[$language]['name'])->setIsEnabled(true);
      }
      $this->entityManager->persist($navigation);
      $this->entityManager->flush();
      foreach ($translates as $language => $translate)
      {
        $this->blockInstaller->install($translate, $values[$language]['blocks']);
      }
      ++$count;
    }

    return $count;
  }

  /**
   * domain
   *
   * @param string $keyname
   *
   * @return DomainInterface<object>|null
   */
  private function domain(string $keyname): ?DomainInterface
  {
    /** @var DomainInterface<object>|null $domain */
    $domain = $this->domains->getRepository()?->findOneBy(['keyname' => $keyname]);

    return $domain;
  }

  /**
   * page
   *
   * @param string                  $keyname
   * @param DomainInterface<object> $site
   *
   * @return Page|null a page in the trash too
   */
  private function page(string $keyname, DomainInterface $site): ?Page
  {
    return $this->filterScope->withTrash(fn (): ?Page => $this->entityManager->getRepository(Page::class)->findOneBy(['keyname' => $keyname, 'domainId' => $site->getId()]));
  }

  /**
   * createPage
   * The first page of the file is the homepage, the others are under it. An error page is out of the search engines and of the
   * sitemap.
   *
   * @param string                  $keyname
   * @param DomainInterface<object> $site
   * @param Page|null               $homepage
   * @param array<string, mixed>    $values
   *
   * @return Page
   *
   * @throws WebsiteException when a language is missing
   */
  private function createPage(string $keyname, DomainInterface $site, ?Page $homepage, array $values): Page
  {
    $page = $this->pages->create();
    \assert($page instanceof Page);
    $page->setDomainId($site->getId());
    $page->setKeyname($keyname)
      ->setIsHomepage(null === $homepage)
      ->setParent($homepage)
      ->setTemplate('default')
      ->setEntityExtends($values['entity'] ?? null);
    foreach ($this->languages as $language)
    {
      $texts = $values[$language] ?? throw new WebsiteException(\sprintf('The page "%s" has no text in "%s".', $keyname, $language));
      $page->setCurrentLanguage($language);
      if (null === $page->getTranslateByLanguage($language))
      {
        $page->createNewTranslateByLanguage();
      }
      $page->setName($texts['name'])->setRefH1($texts['h1'] ?? null)->setSummary($texts['summary'] ?? null);
    }
    $this->pages->update($page);
    if (str_starts_with($keyname, 'error'))
    {
      foreach ($this->entityManager->getRepository(UrlParameterInterface::class)->findBy(['objectClass' => Page::class, 'objectId' => $page->getId()]) as $url)
      {
        $url->setIsIndex(false)->setInSitemap(false);
      }
      $this->entityManager->flush();
    }

    return $page;
  }
}
