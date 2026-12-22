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

use Page\Model\Map\PageTagCombinationTableMap;
use Page\Model\Map\PageTagTableMap;
use Page\Model\Page as PageModel;
use Page\Model\PageQuery;
use Page\Model\PageTagCombinationQuery;
use Page\Model\PageTagQuery;
use Page\Page;
use Page\Service\PageProvider;
use PHPUnit\Framework\Attributes\Test;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;

final class PageTagTest extends IntegrationTestCase
{
    #[Test]
    public function savingAPageCreatesNoEmptyTag(): void
    {
        $page = $this->page();

        // What the edit form posts for an empty field, a blank one and a trailing comma.
        foreach ([[''], [' '], ['tag-kept', '']] as $tags) {
            (new PageProvider())->updatePage($page->getId(), 'Tagged', 'tagged-page', $tags);
        }

        self::assertSame(0, PageTagQuery::create()->filterByTag('')->count());
        self::assertSame(1, PageTagCombinationQuery::create()->filterByPageId($page->getId())->count());
    }

    #[Test]
    public function aTagRemovedFromTheFieldLeavesThePage(): void
    {
        $page = $this->page();
        $provider = new PageProvider();

        $provider->updatePage($page->getId(), 'Tagged', 'tagged-page', ['news', ' sale']);
        $provider->updatePage($page->getId(), 'Tagged', 'tagged-page', ['news']);

        self::assertSame(['news'], $this->tagsOf($page));

        // An emptied field posts one empty entry.
        $provider->updatePage($page->getId(), 'Tagged', 'tagged-page', ['']);

        self::assertSame([], $this->tagsOf($page));
        self::assertNotNull(PageTagQuery::create()->findOneByTag('sale'), 'The tag itself stays.');
    }

    #[Test]
    public function aTagRenamedWithASpaceStaysOnThePage(): void
    {
        $page = $this->page();
        $provider = new PageProvider();
        $provider->updatePage($page->getId(), 'Tagged', 'tagged-page', ['sale']);
        PageTagQuery::create()->findOneByTag('sale')->setTag('summer sale')->save();

        // The field shows the tag as renamed, and posts it back.
        $provider->updatePage($page->getId(), 'Tagged', 'tagged-page', ['summer sale']);

        self::assertSame(['summer sale'], $this->tagsOf($page));
    }

    #[Test]
    public function updatingTheModuleDeletesTheEmptyTags(): void
    {
        $page = $this->page();
        (new PageProvider())->createOrUpdatePageTagCombinaison($page->getId(), '');
        (new PageProvider())->createOrUpdatePageTagCombinaison($page->getId(), 'news');

        (new Page())->update('2.2.4', '2.2.5', Propel::getWriteConnection('TheliaMain'));
        PageTagCombinationTableMap::clearInstancePool();
        PageTagTableMap::clearInstancePool();

        self::assertSame(0, PageTagQuery::create()->filterByTag('')->count());
        self::assertSame(1, PageTagCombinationQuery::create()->filterByPageId($page->getId())->count());
    }

    private function page(): PageModel
    {
        $root = PageQuery::create()->findRoot();
        if (null === $root) {
            $root = new PageModel();
            $root->safeMakeRoot('en_US')->save();
        }

        $page = new PageModel();
        $page->setLocale('en_US')->setTitle('Tagged')->setCode('tagged-page')->insertAsLastChildOf($root)->save();

        return $page;
    }

    /**
     * @return list<string>
     */
    private function tagsOf(PageModel $page): array
    {
        $tags = [];
        foreach (PageTagCombinationQuery::create()->filterByPageId($page->getId())->find() as $combination) {
            $tags[] = $combination->getPageTag()->getTag();
        }

        return $tags;
    }
}
