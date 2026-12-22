<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Page\Tests\Integration;

use Page\Model\Page as PageModel;
use Page\Model\PageQuery;
use Page\Model\PageTagCombinationQuery;
use Page\Model\PageTagQuery;
use Page\Service\PageProvider;
use PHPUnit\Framework\Attributes\Test;
use Thelia\Test\IntegrationTestCase;

final class PageTagTest extends IntegrationTestCase
{
    #[Test]
    public function savingAPageCreatesNoEmptyTag(): void
    {
        $root = PageQuery::create()->findRoot();
        if (null === $root) {
            $root = new PageModel();
            $root->safeMakeRoot('en_US')->save();
        }

        $page = new PageModel();
        $page->setLocale('en_US')->setTitle('Tagged')->setCode('tagged-page')->insertAsLastChildOf($root)->save();

        // What the edit form posts for an empty field, a blank one and a trailing comma.
        foreach ([[''], [' '], ['tag-kept', '']] as $tags) {
            (new PageProvider())->updatePage($page->getId(), 'Tagged', 'tagged-page', $tags);
        }

        self::assertSame(0, PageTagQuery::create()->filterByTag('')->count());
        self::assertSame(1, PageTagCombinationQuery::create()->filterByPageId($page->getId())->count());
    }
}
