<?php

namespace Page\Controller\Admin;

use Exception;
use Page\Form\PageTagForm;
use Page\Model\PageTag;
use Page\Model\PageTagQuery;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Controller\Admin\BaseAdminController;
use Thelia\Core\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Template\ParserContext;
use Thelia\Form\Exception\FormValidationException;
use Thelia\Tools\TokenProvider;

#[Route('/admin/page-tag', name:'page_tag')]
class PageTagController extends BaseAdminController
{
    use ChecksAdminWriteAccess;

    #[Route('', name:'_list', methods: 'GET')]
    public function listPageTagAction(): Response|RedirectResponse
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::VIEW)) {
            return $refusal;
        }

        $tags = [];
        foreach (PageTagQuery::create()->orderById()->find() as $tag) {
            $tags[] = ['id' => $tag->getId(), 'tag' => $tag->getTag()];
        }

        return $this->render('page-tags-list', [
            'page_tags' => $tags,
        ]);
    }

    #[Route('/new', name:'_new_tag', methods: 'GET')]
    public function newPageTagViewAction(Request $request): Response|RedirectResponse
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::VIEW)) {
            return $refusal;
        }

        return $this->render('new-tag', [
            'tag_form' => $this->createForm(PageTagForm::class)->getForm()->createView(),
        ]);
    }

    #[Route('/create', name:'_create_tag_action', methods: 'POST')]
    public function createPageTagAction(ParserContext $parserContext): Response|RedirectResponse
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::CREATE)) {
            return $refusal;
        }

        $form = $this->createForm(PageTagForm::class);

        try {
            $formData = $this->validateForm($form)->getData();

            $pageTag = new PageTag();
            $pageTag->setTag($formData['tag']);
            $pageTag->save();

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

    #[Route('/edit/{tagId}', name:'_edit_page', methods: 'GET')]
    public function editPageTagViewAction($tagId): Response|RedirectResponse
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::VIEW)) {
            return $refusal;
        }

        if (null === $tag = PageTagQuery::create()->findOneById($tagId)) {
            return $this->generateRedirect('/admin/page-tags?error=' . "no tags found");
        }

        return $this->render('edit-tag', [
            "page_tag_id" => $tag->getId(),
            "page_tag" => $tag->getTag(),
            "tag_form" => $this->createForm(PageTagForm::class)->getForm()->createView(),
            ]
        );
    }

    #[Route('/update/{tagId}', name:'_update_page', methods: 'POST')]
    public function updatePageTagViewAction(ParserContext $parserContext, $tagId): Response|RedirectResponse
    {
        if (null !== $refusal = $this->refuseUnlessGranted(AccessManager::UPDATE)) {
            return $refusal;
        }

        $form = $this->createForm(PageTagForm::class);

        try {
            $formData = $this->validateForm($form)->getData();

            if (null !== $tag = PageTagQuery::create()->findOneById($tagId)) {
                $tag->setTag($formData['tag']);
                $tag->save();
            }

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

    #[Route('/delete/{tagId}', name:'_delete_page', methods: 'POST')]
    public function deletePageTagAction(Request $request, TokenProvider $tokenProvider, $tagId): Response|RedirectResponse
    {
        if (null !== $refusal = $this->refuseUnlessAllowed($request, $tokenProvider, AccessManager::DELETE)) {
            return $refusal;
        }

        try {
            $tag = PageTagQuery::create()->findOneById($tagId);

            if (!$tag) {
                throw new Exception("Tag not found");
            }

            $tag->delete();

        } catch (Exception $e) {
            $error_message = $e->getMessage();
            return $this->generateRedirect('/admin/page-tag?error=' . $error_message);
        }

        return $this->generateRedirect('/admin/page-tag');
    }
}