<?php

declare(strict_types=1);

namespace Ochorocho\Insights\EventListener;

use Ochorocho\Insights\Documentation\DocumentationTree;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A button to the documentation in every module a document's front matter
 * names, for users who have Insights in their menu.
 */
#[AsEventListener]
final readonly class AddDocumentationButton
{
    private const INSIGHTS = 'ochorocho_insights';
    private const LABEL = 'Documentation';

    /** Before the core's reload (90) and bookmark (91) */
    private const GROUP = 80;

    public function __construct(
        private DocumentationTree $tree,
        private ModuleProvider $moduleProvider,
        private UriBuilder $uriBuilder,
        private ComponentFactory $componentFactory,
        private IconFactory $iconFactory,
    ) {}

    public function __invoke(ModifyButtonBarEvent $event): void
    {
        $module = $event->getRequest()->getAttribute('module');
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$module instanceof ModuleInterface
            || !$user instanceof BackendUserAuthentication
            || !$this->showsInsights($user)
        ) {
            return;
        }
        $documents = $this->tree->documentsForModule($module->getIdentifier());
        if ($documents === []) {
            return;
        }

        $icon = $this->iconFactory->getIcon('actions-question-circle', IconSize::SMALL);
        if (count($documents) === 1) {
            $button = $this->componentFactory->createLinkButton()
                ->setHref($this->url($documents[0]))
                ->setTitle(self::LABEL)
                ->setShowLabelText(true)
                ->setIcon($icon);
        } else {
            $button = $this->componentFactory->createDropDownButton()
                ->setLabel(self::LABEL)
                ->setTitle(self::LABEL)
                ->setShowLabelText(true)
                ->setIcon($icon);
            foreach ($documents as $document) {
                $button->addItem($this->componentFactory->createDropDownItem()
                    ->setTag('a')
                    ->setHref($this->url($document))
                    ->setLabel($document['title']));
            }
        }

        $buttons = $event->getButtons();
        $buttons[ButtonBar::BUTTON_POSITION_RIGHT][self::GROUP][] = $button;
        ksort($buttons[ButtonBar::BUTTON_POSITION_RIGHT]);
        $event->setButtons($buttons);
    }

    /** Whether a user may open Insights and does not have it hidden in User TSconfig. */
    private function showsInsights(BackendUserAuthentication $user): bool
    {
        $hidden = $user->getTSConfig()['options.']['hideModules'] ?? '';

        return $this->moduleProvider->accessGranted(self::INSIGHTS, $user)
            && !in_array(self::INSIGHTS, GeneralUtility::trimExplode(',', is_string($hidden) ? $hidden : '', true), true);
    }

    /** @param array{path: string, title: string, fragment: string} $document */
    private function url(array $document): string
    {
        $url = (string)$this->uriBuilder->buildUriFromRoute(self::INSIGHTS, ['doc' => $document['path']]);

        return $url . ($document['fragment'] !== '' ? '#' . $document['fragment'] : '');
    }
}
