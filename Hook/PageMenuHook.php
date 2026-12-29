<?php

namespace Page\Hook;

use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Event\Hook\HookRenderEvent;
use Thelia\Core\Hook\BaseHook;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\SecurityContext;
use Thelia\Core\Template\Parser\ParserResolver;

class PageMenuHook extends BaseHook
{
    public function __construct(
        ?EventDispatcherInterface $dispatcher = null,
        ?ParserResolver $parserResolver = null,
        private readonly ?SecurityContext $securityContext = null,
    ) {
        parent::__construct($dispatcher, $parserResolver);
    }

    public static function getSubscribedHooks(): array
    {
        return [
            "main.in-top-menu-items" => [
                [
                    "type" => "back",
                    "method" => "onMainInTopMenuItems"
                ],
            ],
            "module.configuration" => [
                [
                    "type" => "back",
                    "method" => "onModuleConfiguration"
                ],
            ],
        ];
    }

    public function onMainInTopMenuItems(HookRenderEvent $event): void
    {
        if (true !== $this->securityContext?->isGranted(['ADMIN'], [], ['Page'], [AccessManager::VIEW])) {
            return;
        }

        $event->add(
            $this->render('Page/hook/hook-in-top-menu-item.html.twig', $event->getTemplateVars())
        );
    }

    public function onModuleConfiguration(HookRenderEvent $event): void
    {
        $event->add(
            $this->render('Page/hook/module-configuration.html.twig')
        );
    }
}
