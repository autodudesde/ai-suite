<?php

declare(strict_types=1);

/*
 *
 * This file is part of the "ai_suite" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 *
 */

namespace AutoDudes\AiSuite\Controller;

use AutoDudes\AiSuite\Onboarding\OnboardingLink;
use AutoDudes\AiSuite\Onboarding\OnboardingNote;
use AutoDudes\AiSuite\Onboarding\OnboardingOption;
use AutoDudes\AiSuite\Onboarding\OnboardingProgress;
use AutoDudes\AiSuite\Onboarding\OnboardingQuestion;
use AutoDudes\AiSuite\Onboarding\OnboardingStepCollector;
use AutoDudes\AiSuite\Onboarding\OnboardingStepInterface;
use AutoDudes\AiSuite\Onboarding\OnboardingValidationException;
use AutoDudes\AiSuite\Service\AiSuiteContext;
use AutoDudes\AiSuite\Service\SendRequestService;
use AutoDudes\AiSuite\Service\TranslationService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Security\SudoMode\Exception\VerificationRequiredException;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

#[AsController]
class OnboardingController extends AbstractBackendController
{
    public const ROUTE = 'web_aisuite.onboarding';
    public const SAVE_ROUTE = 'ai_suite_onboarding_save';
    public const MARK_ROUTE = 'ai_suite_onboarding_mark';
    public const DONE = 'done';

    public function __construct(
        ModuleTemplateFactory $moduleTemplateFactory,
        UriBuilder $uriBuilder,
        PageRenderer $pageRenderer,
        FlashMessageService $flashMessageService,
        SendRequestService $requestService,
        TranslationService $translationService,
        EventDispatcher $eventDispatcher,
        AiSuiteContext $aiSuiteContext,
        protected readonly OnboardingStepCollector $stepCollector,
        protected readonly OnboardingProgress $progress,
        protected readonly LoggerInterface $logger,
    ) {
        parent::__construct(
            $moduleTemplateFactory,
            $uriBuilder,
            $pageRenderer,
            $flashMessageService,
            $requestService,
            $translationService,
            $eventDispatcher,
            $aiSuiteContext,
        );
    }

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $this->initialize($request);
        if (!($this->aiSuiteContext->backendUserService->getBackendUser()?->isAdmin() ?? false)) {
            $this->view->addFlashMessage(
                $this->aiSuiteContext->localizationService->translate('module:aiSuite.module.onboarding.adminOnly'),
                '',
                ContextualFeedbackSeverity::ERROR,
                false,
            );

            return $this->view->renderResponse('Onboarding/Index')->withStatus(403);
        }
        $this->pageRenderer->addCssFile('EXT:ai_suite/Resources/Public/Css/onboarding.css');
        $this->pageRenderer->loadJavaScriptModule('@autodudes/ai-suite/onboarding/wizard.js');
        $steps = $this->stepCollector->steps();
        $routeIdentifier = $request->getAttribute('route')?->getOption('_identifier') ?? '';
        if (self::SAVE_ROUTE === $routeIdentifier) {
            return $this->saveAction($request, $steps);
        }
        if (self::MARK_ROUTE === $routeIdentifier) {
            return $this->markAction($request, $steps);
        }
        $query = $request->getQueryParams();
        $identifier = (string) ($query['step'] ?? '');
        if (self::DONE === $identifier) {
            return $this->doneAction($steps);
        }
        $step = $this->findStep($steps, $identifier);
        if (null === $step) {
            return $this->introAction($steps);
        }
        $notes = $step->getNotes();
        if ('1' === (string) ($query['advance'] ?? '') && [] === array_filter($notes, static fn (OnboardingNote $note): bool => $note->blocks())) {
            return $this->redirect(self::ROUTE, ['step' => $this->nextIdentifier($steps, $step)]);
        }

        return $this->stepAction($steps, $step, $notes);
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     */
    private function introAction(array $steps): ResponseInterface
    {
        $this->view->assignMultiple($this->frame($steps, null) + [
            'screen' => 'intro',
            'overview' => $this->overview($steps),
            'startUrl' => $this->stepUrl($this->firstOpenStep($steps)->getIdentifier()),
        ]);

        return $this->view->renderResponse('Onboarding/Index');
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     * @param list<OnboardingNote>          $notes
     */
    private function stepAction(array $steps, OnboardingStepInterface $current, array $notes): ResponseInterface
    {
        $index = (int) array_search($current, $steps, true);
        $questions = $this->questionsForView($current);
        $questionNames = array_column($questions, 'name');
        foreach ($notes as $key => $note) {
            $position = array_search($note->question, $questionNames, true);
            if ('' !== $note->question && false !== $position) {
                $questions[$position]['status'][] = $this->notesForView([$note])[0];
                unset($notes[$key]);
            }
        }
        $notes = array_values($notes);

        $this->view->assignMultiple($this->frame($steps, $current) + [
            'screen' => 'step',
            'current' => [
                'identifier' => $current->getIdentifier(),
                'title' => $this->translate($current->getTitle()),
                'description' => $this->translate($current->getDescription()),
                'notes' => $this->notesForView($notes),
                'links' => $this->linksForView($current->getLinks()),
                'hasQuestions' => [] !== $questions,
                'questions' => array_values(array_filter($questions, static fn (array $q): bool => !$q['advanced'] || OnboardingQuestion::TYPE_CHECKLIST === $q['type'])),
                'advanced' => array_values(array_filter($questions, static fn (array $q): bool => $q['advanced'] && OnboardingQuestion::TYPE_CHECKLIST !== $q['type'])),
            ],
            'saveUrl' => (string) $this->uriBuilder->buildUriFromRoute(self::SAVE_ROUTE, ['step' => $current->getIdentifier()]),
            'previousUrl' => $index > 0 ? $this->stepUrl($steps[$index - 1]->getIdentifier()) : $this->introUrl(),
            'skipUrl' => $current->isRequired() ? '' : $this->stepUrl($this->nextIdentifier($steps, $current)),
            'isLast' => !isset($steps[$index + 1]),
        ]);

        return $this->view->renderResponse('Onboarding/Index');
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     */
    private function doneAction(array $steps): ResponseInterface
    {
        $summary = [];
        foreach ($steps as $step) {
            $summary[] = [
                'label' => $this->translate($step->getLabel()),
                'status' => $this->progress->status($step),
                'url' => $this->stepUrl($step->getIdentifier()),
                'notes' => $this->notesForView($step->getSummary()),
            ] + $this->markForView($step);
        }
        $ll = 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:aiSuite.module.onboarding.done.';
        $nextLinks = [
            new OnboardingLink($ll.'try', (string) $this->uriBuilder->buildUriFromRoute('web_aisuite'), $ll.'try.description', 'actions-play'),
        ];
        if (null !== $this->findStep($steps, 'byom')) {
            $nextLinks[] = new OnboardingLink($ll.'byom', $this->stepUrl('byom'), $ll.'byom.description', 'actions-plug');
        }
        $nextLinks[] = new OnboardingLink($ll.'settings', (string) $this->uriBuilder->buildUriFromRoute('web_aisuite.settings'), $ll.'settings.description', 'actions-cog');
        $this->view->assignMultiple($this->frame($steps, null) + [
            'screen' => 'done',
            'summary' => $summary,
            'nextLinks' => $this->linksForView($nextLinks),
        ]);

        return $this->view->renderResponse('Onboarding/Index');
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     */
    private function saveAction(ServerRequestInterface $request, array $steps): ResponseInterface
    {
        $identifier = (string) ($request->getQueryParams()['step'] ?? '');
        $step = $this->findStep($steps, $identifier);
        if (null === $step) {
            return $this->redirect(self::ROUTE, []);
        }
        $body = (array) ($request->getParsedBody() ?? []);
        $submitted = \is_array($body['values'] ?? null) ? $body['values'] : [];

        try {
            $step->apply($submitted);
            $this->progress->confirm($identifier);
        } catch (OnboardingValidationException $e) {
            $this->addSessionMessage($this->translate($e->getMessage()), ContextualFeedbackSeverity::ERROR);

            return $this->redirect(self::ROUTE, ['step' => $identifier]);
        } catch (VerificationRequiredException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Onboarding step could not be saved', ['step' => $identifier, 'exception' => $e->getMessage()]);
            $this->addSessionMessage($this->translate('module:aiSuite.module.onboarding.error.saveFailed'), ContextualFeedbackSeverity::ERROR);

            return $this->redirect(self::ROUTE, ['step' => $identifier]);
        }

        return $this->redirect(self::ROUTE, ['step' => $identifier, 'advance' => '1']);
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     */
    private function markAction(ServerRequestInterface $request, array $steps): ResponseInterface
    {
        $step = $this->findStep($steps, (string) ($request->getQueryParams()['step'] ?? ''));
        $body = (array) ($request->getParsedBody() ?? []);
        if (null !== $step && $this->progress->canMark($step)) {
            $this->progress->confirm($step->getIdentifier());
        }

        return $this->redirect(self::ROUTE, self::DONE === ($body['return'] ?? '') ? ['step' => self::DONE] : []);
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     *
     * @return list<array<string, mixed>>
     */
    private function overview(array $steps): array
    {
        $overview = [];
        foreach ($steps as $position => $step) {
            $overview[] = [
                'identifier' => $step->getIdentifier(),
                'title' => $this->translate($step->getTitle()),
                'position' => $position + 1,
                'status' => $this->progress->status($step),
                'url' => $this->stepUrl($step->getIdentifier()),
                'notes' => $this->notesForView($step->getSummary()),
            ] + $this->markForView($step);
        }

        return $overview;
    }

    /**
     * @return array{canMark: bool, markUrl: string}
     */
    private function markForView(OnboardingStepInterface $step): array
    {
        return [
            'canMark' => $this->progress->canMark($step),
            'markUrl' => (string) $this->uriBuilder->buildUriFromRoute(self::MARK_ROUTE, ['step' => $step->getIdentifier()]),
        ];
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     *
     * @return array<string, mixed>
     */
    private function frame(array $steps, ?OnboardingStepInterface $current): array
    {
        $items = [];
        foreach ($steps as $position => $step) {
            $status = $this->progress->status($step);
            $items[] = [
                'identifier' => $step->getIdentifier(),
                'label' => $this->translate($step->getLabel()),
                'title' => $this->translate($step->getTitle()),
                'position' => $position + 1,
                'status' => $status,
                'complete' => OnboardingProgress::DONE === $status,
                'active' => $step === $current,
                'url' => $this->stepUrl($step->getIdentifier()),
            ];
        }

        return [
            'steps' => $items,
            'dashboardUrl' => (string) $this->uriBuilder->buildUriFromRoute('web_aisuite'),
            'isAdmin' => true,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function questionsForView(OnboardingStepInterface $step): array
    {
        $answers = $step->getAnswers();
        $questions = [];
        $section = '';
        $previousType = '';
        foreach ($step->getQuestions() as $question) {
            $sectionStart = '' !== $question->section && $question->section !== $section;
            $section = $question->section;
            $compact = !$sectionStart && OnboardingQuestion::TYPE_TOGGLE === $question->type && OnboardingQuestion::TYPE_TOGGLE === $previousType;
            $previousType = $question->type;
            $answer = $answers[$question->name] ?? '';
            $selected = \is_array($answer) ? $answer : [(string) $answer];
            $questions[] = [
                'name' => $question->name,
                'type' => $question->type,
                'label' => $this->translate($question->label),
                'description' => '' !== $question->description ? $this->translate($question->description) : '',
                'advanced' => $question->advanced,
                'placeholder' => $question->placeholder,
                'sectionTitle' => $sectionStart ? $this->translate($question->section) : '',
                'compact' => $compact,
                'half' => $question->half,
                'status' => [],
                'category' => OnboardingQuestion::TYPE_CHECKLIST === $question->type && $question->advanced,
                'visibleWhen' => implode(' ', array_map(static fn (string $name, string $value): string => $name.'='.$value, array_keys($question->visibleWhen), $question->visibleWhen)),
                'value' => \is_array($answer) ? '' : (string) $answer,
                'checked' => OnboardingQuestion::TYPE_TOGGLE === $question->type && '1' === (string) (\is_array($answer) ? '' : $answer),
                'options' => array_map(fn (OnboardingOption $option): array => [
                    'value' => $option->value,
                    'label' => $this->translate($option->label),
                    'description' => '' !== $option->description ? $this->translate($option->description) : '',
                    'recommended' => $option->recommended,
                    'icon' => $option->icon,
                    'selected' => !$option->disabled && \in_array($option->value, $selected, true),
                    'disabled' => $option->disabled,
                ], $question->options),
            ];
        }

        return $questions;
    }

    /**
     * @param list<OnboardingLink> $links
     *
     * @return list<array{label: string, url: string, description: string, icon: string, external: bool}>
     */
    private function linksForView(array $links): array
    {
        return array_map(fn (OnboardingLink $link): array => [
            'label' => $this->translate($link->label, $link->arguments),
            'url' => $link->url,
            'description' => '' !== $link->description ? $this->translate($link->description) : '',
            'icon' => $link->icon,
            'external' => $link->external,
        ], $links);
    }

    /**
     * @param list<OnboardingNote> $notes
     *
     * @return list<array{severity: string, text: string}>
     */
    private function notesForView(array $notes): array
    {
        return array_map(fn (OnboardingNote $note): array => [
            'severity' => $note->severity,
            'text' => $this->translate($note->text, array_map(
                fn (int|string $argument): int|string => \is_string($argument) && str_starts_with($argument, 'LLL:') ? $this->translate($argument) : $argument,
                $note->arguments,
            )),
        ], $notes);
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     */
    private function nextIdentifier(array $steps, OnboardingStepInterface $step): string
    {
        $index = (int) array_search($step, $steps, true);

        return isset($steps[$index + 1]) ? $steps[$index + 1]->getIdentifier() : self::DONE;
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     */
    private function findStep(array $steps, string $identifier): ?OnboardingStepInterface
    {
        foreach ($steps as $step) {
            if ($step->getIdentifier() === $identifier) {
                return $step;
            }
        }

        return null;
    }

    /**
     * @param list<OnboardingStepInterface> $steps
     */
    private function firstOpenStep(array $steps): OnboardingStepInterface
    {
        foreach ($steps as $step) {
            if ($step->isRequired() && !$step->isComplete()) {
                return $step;
            }
        }

        return $steps[0];
    }

    private function stepUrl(string $identifier): string
    {
        return (string) $this->uriBuilder->buildUriFromRoute(self::ROUTE, ['step' => $identifier]);
    }

    private function introUrl(): string
    {
        return (string) $this->uriBuilder->buildUriFromRoute(self::ROUTE);
    }

    /**
     * @param list<int|string> $arguments
     */
    private function translate(string $label, array $arguments = []): string
    {
        if (!str_starts_with($label, 'LLL:') && !str_starts_with($label, 'module:') && !str_starts_with($label, 'aiSuite.')) {
            return [] === $arguments ? $label : vsprintf($label, $arguments);
        }
        $translated = $this->aiSuiteContext->localizationService->translate($label, $arguments);

        return '' !== $translated ? $translated : $label;
    }

    private function addSessionMessage(string $message, ContextualFeedbackSeverity $severity): void
    {
        $this->view->addFlashMessage($message, '', $severity);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function redirect(string $route, array $parameters): ResponseInterface
    {
        return new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute($route, $parameters), 303);
    }
}
