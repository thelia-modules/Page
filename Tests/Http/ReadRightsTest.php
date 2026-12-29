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

use Page\Model\Page as PageModel;
use Page\Model\PageQuery;
use Page\Model\PageTag;
use Page\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Propel\Runtime\Propel;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Core\Template\Parser\ParserResolver;
use Thelia\Model\Admin;
use Thelia\Model\ProfileModule;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The screens of the module, which show hidden pages too, open only for an
 * administrator holding the view access on it.
 */
final class ReadRightsTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $fixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->injector = new AdminSessionInjector();
        $this->getContainer()->get(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $this->fixtures = new FixtureFactory(Propel::getConnection('TheliaMain'));

        (new \ReflectionProperty(ParserResolver::class, 'currentParser'))->setValue(null, null);
        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();
        $this->injector->clear();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function screenProvider(): iterable
    {
        yield 'page list' => ['GET', '/admin/page'];
        yield 'page creation' => ['GET', '/admin/page/new'];
        yield 'page edition' => ['GET', '/admin/page/edit/{page}'];
        yield 'documents of a page' => ['POST', '/admin/page/document/list/{page}'];
        yield 'images of a page' => ['POST', '/admin/page/image/list/{page}'];
        yield 'tag list' => ['GET', '/admin/page-tag'];
        yield 'tag creation' => ['GET', '/admin/page-tag/new'];
        yield 'tag edition' => ['GET', '/admin/page-tag/edit/{tag}'];
        yield 'type list' => ['GET', '/admin/page-type'];
    }

    #[Test]
    #[DataProvider('screenProvider')]
    public function aScreenNeedsTheViewAccess(string $method, string $uri): void
    {
        $uri = strtr($uri, ['{page}' => $this->hiddenPage()->getId(), '{tag}' => $this->tag()->getId()]);

        $this->logIn($this->administratorWithModuleAccesses([]));
        $this->client->request($method, $uri);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertStringNotContainsString('Hidden page', (string) $this->client->getResponse()->getContent());

        $this->logIn($this->administratorWithModuleAccesses([AccessManager::VIEW]));
        $this->client->request($method, $uri);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    #[Test]
    public function theMenuEntryNeedsTheViewAccess(): void
    {
        foreach ([[[], 0], [[AccessManager::VIEW], 1]] as [$accesses, $entries]) {
            $this->logIn($this->administratorWithModuleAccesses($accesses));
            $screen = $this->client->request('GET', '/admin/folders');

            self::assertSame(200, $this->client->getResponse()->getStatusCode());
            self::assertCount($entries, $screen->filter('nav a[href$="/admin/page"]'));
        }
    }

    private function hiddenPage(): PageModel
    {
        $root = PageQuery::create()->findRoot();

        if (null === $root) {
            $root = new PageModel();
            $root->safeMakeRoot('en_US')->save();
        }

        $page = new PageModel();
        $page->setLocale('en_US')
            ->setTitle('Hidden page')
            ->setCode('page-'.bin2hex(random_bytes(4)))
            ->setVisible(0)
            ->insertAsLastChildOf($root)
            ->save();

        return $page;
    }

    private function tag(): PageTag
    {
        $tag = (new PageTag())->setTag('tag-'.bin2hex(random_bytes(4)));
        $tag->save();

        return $tag;
    }

    /**
     * @param list<string> $accesses
     */
    private function administratorWithModuleAccesses(array $accesses): Admin
    {
        $admin = $this->fixtures->restrictedAdmin([AdminResources::FOLDER => [AccessManager::VIEW]]);

        $access = new AccessManager(0);
        $access->build($accesses);

        (new ProfileModule())
            ->setProfileId($admin->getProfileId())
            ->setModuleId(Page::getModuleId())
            ->setAccess($access->getAccessValue())
            ->save();

        return $admin;
    }

    private function logIn(Admin $admin): void
    {
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }
}
