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

use App\Entity\Article;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Article Repository.
 *
 * @extends EntityRepository<Article>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ArticleRepository extends EntityRepository
{
  /**
   * selectPublished
   * The articles published that have a translation in the language, the last ones first.
   *
   * @param string $language
   *
   * @return list<Article>
   */
  public function selectPublished(string $language): array
  {
    return $this->createQueryBuilder('root')
      ->innerJoin('root.translates', 'translate', 'WITH', 'translate.language = :language')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->leftJoin('root.chef', 'chef')->addSelect('chef')
      ->leftJoin('chef.translates', 'chefTranslates')->addSelect('chefTranslates')
      ->where('root.isPublished = true')
      ->setParameter('language', $language)
      ->orderBy('root.publishedAt', 'DESC')
      ->getQuery()
      ->getResult();
  }
}
