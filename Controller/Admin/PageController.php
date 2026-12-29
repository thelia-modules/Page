<?php

namespace Page\Controller\Admin;

use Exception;
use Page\Form\EditPageForm;
use Page\Form\EditPageSeoForm;
use Page\Model\Page;
use Page\Model\PageTagCombinationQuery;
use Page\Service\PageProvider;
use Page\Service\PageService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Controller\Admin\BaseAdminController;
use Page\Form\PageForm;
use Page\Model\PageQuery;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Template\ParserContext;
use Thelia\Form\Exception\FormValidationException;
use Thelia\Model\LangQuery;
use Thelia\Tools\TokenProvider;
use Thelia\Tools\URL;

/**
 * Class PageController
 *
 * @author Damien Foulhoux <dfoulhoux@openstudio.fr>
 * @author Bertrand Tourlonias <btourlonias@openstudio.fr>
 */

#[Route('/admin/page', name: 'page')]
class PageController extends BaseAdminController
{
    use ChecksAdminWriteAccess;

    #[Route('', name: '_list', methods: ['GET'])]
    public function listPageAction(Session $session): Response
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::VIEW)) {
            return $refusal;
        }

        $locale = $session->getLang()->getLocale();

        return $this->render('pages-list', [
            'pages' => $this->buildPageRows($locale, 0),
        ]);
    }

    /**
     */
    #[Route('/new', name: '_new_page', methods: ['GET'])]
    public function newPageViewAction(Request $request): Response
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::VIEW)) {
            return $refusal;
        }

        $parent = $request->query->get('parent');

        return $this->render('new-page', [
            'parent' => $parent,
            'create_form' => $this->createForm(PageForm::class)->getForm()->createView(),
        ]);
    }

    /**
     * Build the rows displayed by the pages list, mirroring the legacy `page_loop`
     * (direct children of a parent tree level, ordered by position/tree-left).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildPageRows(string $locale, int $parentTreeLevel, ?int $parentTreeLeft = null, ?int $parentTreeRight = null): array
    {
        $search = PageQuery::create()
            ->filterByTreeLevel($parentTreeLevel + 1)
            ->orderByTreeLeft();

        if (null !== $parentTreeLeft && null !== $parentTreeRight) {
            $search
                ->filterByTreeLeft($parentTreeLeft, \Propel\Runtime\ActiveQuery\Criteria::GREATER_THAN)
                ->filterByTreeRight($parentTreeRight, \Propel\Runtime\ActiveQuery\Criteria::LESS_THAN);
        }

        $rows = [];
        $position = 0;
        foreach ($search->find() as $page) {
            $page->setLocale($locale);

            $tags = [];
            foreach (PageTagCombinationQuery::create()->findByPageId($page->getId()) as $combination) {
                $pageTag = $combination->getPageTag();
                if (null !== $pageTag) {
                    $tags[] = $pageTag->getTag();
                }
            }

            $blockGroupTitle = null;
            if (class_exists(\TheliaBlocks\Model\ItemBlockGroupQuery::class)) {
                $itemBlockGroup = \TheliaBlocks\Model\ItemBlockGroupQuery::create()
                    ->filterByItemType('page')
                    ->filterByItemId($page->getId())
                    ->findOne();
                if (null !== $itemBlockGroup) {
                    $blockGroup = $itemBlockGroup->getBlockGroup();
                    if (null !== $blockGroup) {
                        $blockGroupTitle = $blockGroup->setLocale($locale)->getTitle();
                    }
                }
            }

            $rows[] = [
                'id' => $page->getId(),
                'title' => $page->getTitle(),
                'code' => $page->getCode(),
                'block_group_title' => $blockGroupTitle,
                'url' => $page->getUrl($locale),
                'tag' => implode(', ', array_filter($tags)),
                'visible' => (bool) $page->getVisible(),
                'is_home' => (bool) $page->getIsHome(),
                'position' => ++$position,
            ];
        }

        return $rows;
    }

    /**
     *
     * @param Session $session
     * @param PageProvider $pageProvider
     * @param ParserContext $parserContext
     * @return RedirectResponse|Response|null
     */
    #[Route('/create', name: '_create_page_action', methods: ['POST'])]
    public function createPageAction(Session $session, PageProvider $pageProvider, ParserContext $parserContext): RedirectResponse|Response|null
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::CREATE)) {
            return $refusal;
        }

        $form = $this->createForm(PageForm::class);
        $locale = $session->getAdminEditionLang()->getLocale();

        try {
            $formData = $this->validateForm($form)->getData();

            $pageProvider->createPage(
                $formData['title'],
                $formData['code'],
                $formData['type'] ?: null,
                $formData['thelia-block'],
                $formData['description'],
                $locale,
                $formData['parent']
            );

            return $this->generateSuccessRedirect($form);
        } catch (FormValidationException $e) {
            $error_message = $this->createStandardFormValidationErrorMessage($e);
        } catch (Exception $e) {
            $error_message = $e->getMessage();
        }

        $form->setErrorMessage($error_message);
        $parserContext
            ->addForm($form)
            ->setGeneralError($error_message);

        return $this->generateErrorRedirect($form);
    }

    /**
     *
     * @param Request $request
     * @param Session $session
     * @param PageService $pageService
     * @param $pageId
     * @return RedirectResponse|Response
     */
    #[Route('/edit/{pageId}', name: '_edit_page', methods: ['GET'])]
    public function editPageViewAction(Request $request, Session $session, PageService $pageService, $pageId): RedirectResponse|Response
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::VIEW)) {
            return $refusal;
        }

        try {
            $locale = $session->getAdminEditionLang()->getLocale();

            if ($editlanguageId = $request->attributes->get('edit_language_id', $request->query->get('edit_language_id', $request->request->get('edit_language_id')))) {
                $lang = LangQuery::create()->findPk($editlanguageId);
                $locale = ($lang) ? $lang->getLocale() : $locale;
            }

            $page = $pageService->getPageData($pageId);
            $page->setLocale($locale);

            $ancestors = $page->getAncestors();
            if (!is_array($ancestors)) {
                $ancestors = iterator_to_array($ancestors);
            }

            $ancestors = array_filter(array_map(
                function (Page $page) use ($locale) {
                    $page->setLocale($locale);
                    if ($page->isRoot()) {
                        return null;
                    }
                    return [
                        'id' => $page->getId(),
                        'title' => $page->getTitle(),
                    ];
                },
                $ancestors
            ));

        } catch (Exception $e) {
            return $this->generateRedirect('/admin/page?error=' . $e->getMessage());
        }

        $tags = [];
        $pageTagCombination= PageTagCombinationQuery::create()->findByPageId($pageId);
        foreach ($pageTagCombination as $pageTag) {
            $tags[] = $pageTag->getPageTag()->getTag();
        }

        $editLanguageId = $request->query->get('edit_language_id');

        $pageTypes = [];
        foreach (\Page\Model\PageTypeQuery::create()->orderById()->find() as $type) {
            $pageTypes[] = ['id' => $type->getId(), 'type' => $type->getType()];
        }

        return $this->render('edit-page', [
            "page_id" => $pageId,
            "page_url" => $page->getRewrittenUrl($locale),
            "page_title" => $page->getTitle(),
            "page_code" => $page->getCode(),
            "page_tag" => implode(", ", $tags),
            "page_tree_left" => $page->getTreeLeft(),
            "page_tree_right" => $page->getTreeRight(),
            "page_tree_level" => $page->getTreeLevel(),
            "page_type_id" => $page->getTypeId(),
            "page_description" => $page->getDescription(),
            "page_chapo" => $page->getChapo(),
            "page_postscriptum" => $page->getPostscriptum(),
            "page_meta_title" => $page->getMetaTitle(),
            "page_meta_description" => $page->getMetaDescription(),
            "page_meta_keywords" => $page->getMetaKeywords(),
            "ancestors" => $ancestors,
            'current_tab' => $request->query->get('current_tab'),
            'edit_language_id' => $editLanguageId,
            'page_types' => $pageTypes,
            'sub_pages' => $this->buildPageRows($locale, (int) $page->getTreeLevel(), (int) $page->getTreeLeft(), (int) $page->getTreeRight()),
            'edit_form' => $this->createForm(EditPageForm::class)->getForm()->createView(),
            'seo_form' => $this->createForm(EditPageSeoForm::class)->getForm()->createView(),
        ]);
    }

    /**
     */
    #[Route('/update/{pageId}', name: '_update_page_action', methods: ['POST'])]
    public function updatePageAction(Request $request, Session $session, PageProvider $pageProvider, ParserContext $parserContext, int $pageId): ?Response
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::UPDATE)) {
            return $refusal;
        }

        $form = $this->createForm(EditPageForm::class);

        $locale = $session->getAdminEditionLang()->getLocale();

        if ($editlanguageId = $request->attributes->get('edit_language_id', $request->query->get('edit_language_id', $request->request->get('edit_language_id')))) {
            $lang = LangQuery::create()->findPk($editlanguageId);
            $locale = ($lang) ? $lang->getLocale() : $locale;
        }

        try {
            $formData = $this->validateForm($form)->getData();

            $pageProvider->updatePage(
                $pageId,
                $formData['title'],
                $formData['code'],
                explode(',', (string) $formData['tag']),
                $formData['type'] ?: null,
                $formData['description'],
                $formData['chapo'],
                $formData['postscriptum'],
                $locale
            );

            return $this->generateSuccessRedirect($form);
        } catch (FormValidationException $e) {
            $error_message = $this->createStandardFormValidationErrorMessage($e);
        } catch (Exception $e) {
            $error_message = $e->getMessage();
        }

        $form->setErrorMessage($error_message);
        $parserContext
            ->addForm($form)
            ->setGeneralError($error_message);

        return $this->generateErrorRedirect($form);
    }

    /**
     */
    #[Route('/update/{pageId}/seo', name: '_update_seo_page_action', methods: ['POST'])]
    public function updateSeoPageAction(Request $request, Session $session, PageProvider $pageProvider, ParserContext $parserContext, int $pageId): ?Response
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::UPDATE)) {
            return $refusal;
        }

        $form = $this->createForm(EditPageSeoForm::class);

        $locale = $session->getAdminEditionLang()->getLocale();

        if ($editlanguageId = $request->attributes->get('edit_language_id', $request->query->get('edit_language_id', $request->request->get('edit_language_id')))) {
            $lang = LangQuery::create()->findPk($editlanguageId);
            $locale = ($lang) ? $lang->getLocale() : $locale;
        }

        try {
            $formData = $this->validateForm($form)->getData();

            $pageProvider->updateSeoPage(
                $pageId,
                $formData['title'],
                $formData['url'],
                $formData['meta_title'],
                $formData['meta_description'],
                $formData['meta_keyword'],
                $locale
            );

            return $this->generateSuccessRedirect($form);
        } catch (FormValidationException $e) {
            $error_message = $this->createStandardFormValidationErrorMessage($e);
        } catch (Exception $e) {
            $error_message = $e->getMessage();
        }

        $form->setErrorMessage($error_message);
        $parserContext
            ->addForm($form)
            ->setGeneralError($error_message);

        return $this->generateErrorRedirect($form);
    }

    /**
     */
    #[Route('/update-position', name: '_update_page_position_action', methods: ['POST'])]
    public function updatePagePosition(
        Request       $request,
        PageService   $pageService,
        TokenProvider $tokenProvider
    ): Response
    {
        if (null !== $refusal = $this->refuseUnlessAllowed($request, $tokenProvider, AccessManager::UPDATE)) {
            return $refusal;
        }

        try {
            $mode = $request->request->get('mode');
            $pageId = $request->request->get('page_id');

            if (!$mode || !$pageId) {
                throw new Exception('Page or positon not set');
            }

            $position = $request->request->get('position');

            $pageService->changePosition($mode, $pageId, $position);

        } catch (Exception $ex) {
            return $this->generateRedirect(URL::getInstance()->absoluteUrl(
                '/admin/page',
                [
                    "error" => $ex->getMessage()
                ]
            ));
        }

        return $this->generateRedirect(URL::getInstance()->absoluteUrl('/admin/page'));
    }

    /**
     */
    #[Route('/set-visible', name: '_toggle_page_visibility_action', methods: ['POST'])]
    public function togglePageVisibility(
        Request       $request,
        TokenProvider $tokenProvider
    ): Response
    {
        if (null !== $refusal = $this->refuseUnlessAllowed($request, $tokenProvider, AccessManager::UPDATE)) {
            return $refusal;
        }

        try {
            $pageId = $request->request->get('page_id');
            $visible = $request->request->get('visible');

            if (!$pageId) {
                throw new Exception("Page not found");
            }

            $page = PageQuery::create()
                ->filterById($pageId)
                ->findOne();

            if (!$page) {
                throw new Exception("Page not found");
            }

            $page->setVisible($visible)->save();

        } catch (Exception $ex) {
            return $this->generateRedirect(URL::getInstance()->absoluteUrl(
                '/admin/page',
                [
                    "error" => $ex->getMessage()
                ]
            ));
        }

        return $this->generateRedirect(URL::getInstance()->absoluteUrl('/admin/page'));
    }

    /**
     */
    #[Route('/set-home', name: '_toggle_page_home_action', methods: ['POST'])]
    public function toggleHome(
        Request       $request,
        TokenProvider $tokenProvider
    ): Response
    {
        if (null !== $refusal = $this->refuseUnlessAllowed($request, $tokenProvider, AccessManager::UPDATE)) {
            return $refusal;
        }

        try {
            $pageId = $request->request->get('page_id');

            if (!$pageId) {
                throw new Exception("Page not found");
            }

            $prevHomepage = PageQuery::create()
                ->filterByIsHome(1)
                ->findOne();

            $page = PageQuery::create()
                ->filterById($pageId)
                ->findOne();

            if (!$page) {
                throw new Exception("Page not found");
            }

            if (null !== $prevHomepage) {
                $prevHomepage->setIsHome(0)->save();
            }

            $page->setIsHome(1);
            $page->save();

        } catch (Exception $ex) {
            return $this->generateRedirect(URL::getInstance()->absoluteUrl(
                '/admin/page',
                [
                    "error" => $ex->getMessage()
                ]
            ));
        }

        return $this->generateRedirect(URL::getInstance()->absoluteUrl('/admin/page'));
    }

    /**
     * @param $pageId
     * @return RedirectResponse|Response
     */
    #[Route('/delete/{pageId}', name: '_delete_page_action', methods: ['POST'])]
    public function deletePageAction(Request $request, TokenProvider $tokenProvider, $pageId): RedirectResponse|Response
    {
        if (null !== $refusal = $this->refuseUnlessAllowed($request, $tokenProvider, AccessManager::DELETE)) {
            return $refusal;
        }

        try {
            $page = PageQuery::create()
                ->filterById($pageId)
                ->findOne();

            if (!$page) {
                throw new Exception("Page not found");
            }

            $page->delete();

        } catch (Exception $e) {
            $error_message = $e->getMessage();
            return $this->generateRedirect('/admin/page?error=' . $error_message);
        }

        return $this->generateRedirect('/admin/page');
    }
}
