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

namespace Page\Tests\Http;

use Page\EventListener\KernelViewListener;
use Page\Model\Page as PageModel;
use Page\Model\PageQuery;
use PHPUnit\Framework\Attributes\Test;
use Thelia\Test\WebIntegrationTestCase;
use TheliaBlocks\Model\BlockGroup;
use TheliaBlocks\Model\ItemBlockGroup;

/**
 * The page handed to the templates carries the block group linked to it, unless that group is hidden.
 */
final class HiddenBlockGroupTest extends WebIntegrationTestCase
{
    #[Test]
    public function aHiddenBlockGroupIsLeftOutOfThePage(): void
    {
        $page = $this->page();
        $group = new BlockGroup();
        $group->setVisible(1)
            ->setLocale('en_US')
            ->setTitle('Block group')
            ->setJsonContent('[{"type":{"id":"blockText"},"data":{"value":"Text of the block"}}]')
            ->save();
        (new ItemBlockGroup())->setItemType('page')->setItemId($page->getId())->setBlockGroupId($group->getId())->save();

        self::assertStringContainsString('Text of the block', $this->blockGroupContent($page));

        $group->setVisible(0)->save();

        self::assertStringNotContainsString('Text of the block', $this->blockGroupContent($page));
    }

    private function blockGroupContent(PageModel $page): string
    {
        $this->client->followRedirects();
        $this->client->request('GET', '/?view=page&page_id='.$page->getId().'&lang=en');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        return (string) KernelViewListener::$page?->getVirtualColumn('block_group_content');
    }

    private function page(): PageModel
    {
        $root = PageQuery::create()->findRoot();

        if (null === $root) {
            $root = new PageModel();
            $root->safeMakeRoot('en_US')->save();
        }

        $page = new PageModel();
        $page->setLocale('en_US')
            ->setTitle('Page')
            ->setCode('page-'.bin2hex(random_bytes(4)))
            ->setVisible(1)
            ->insertAsLastChildOf($root)
            ->save();

        return $page;
    }
}
