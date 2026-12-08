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
use Page\Twig\PageTwigExtension;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Domain\Localization\Service\LangService;
use Thelia\Test\IntegrationTestCase;

/**
 * getPageList() returns the texts of the current locale, and the first translation
 * of the page when the current locale has none.
 */
final class PageListLocaleTest extends IntegrationTestCase
{
    #[Test]
    public function theTextsAreThoseOfTheCurrentLocale(): void
    {
        $item = $this->listedPage('fr_FR', $this->translatedPage());

        self::assertSame('Titre', $item['TITLE']);
        self::assertSame('Description', $item['DESCRIPTION']);
        self::assertSame('Chapo', $item['CHAPO']);
        self::assertSame('Post-scriptum', $item['POSTSCRIPTUM']);
    }

    #[Test]
    public function theOtherLocaleGetsItsOwnTexts(): void
    {
        self::assertSame('Title', $this->listedPage('en_US', $this->translatedPage())['TITLE']);
    }

    #[Test]
    public function aLocaleWithoutTranslationFallsBackToTheFirstOne(): void
    {
        self::assertSame('Title', $this->listedPage('de_DE', $this->translatedPage())['TITLE']);
    }

    private function translatedPage(): PageModel
    {
        $root = PageQuery::create()->findRoot();

        if (null === $root) {
            $root = new PageModel();
            $root->safeMakeRoot('en_US')->save();
        }

        // English is stored first: it is the translation an unfiltered query returns.
        $page = new PageModel();
        $page->setLocale('en_US')
            ->setTitle('Title')
            ->setDescription('Description (en)')
            ->setChapo('Chapo (en)')
            ->setPostscriptum('Postscriptum (en)')
            ->setCode('page-locale-'.bin2hex(random_bytes(4)))
            ->setVisible(1)
            ->insertAsLastChildOf($root)
            ->save();

        $page->setLocale('fr_FR')
            ->setTitle('Titre')
            ->setDescription('Description')
            ->setChapo('Chapo')
            ->setPostscriptum('Post-scriptum')
            ->save();

        return $page;
    }

    /**
     * @return array<string, mixed>
     */
    private function listedPage(string $locale, PageModel $page): array
    {
        $langService = $this->createStub(LangService::class);
        $langService->method('getLocale')->willReturn($locale);

        $items = (new PageTwigExtension(new RequestStack(), $langService))->getPageList(['id' => $page->getId()]);

        self::assertCount(1, $items);

        return $items[0];
    }
}
