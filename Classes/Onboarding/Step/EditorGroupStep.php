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

namespace AutoDudes\AiSuite\Onboarding\Step;

use AutoDudes\AiSuite\Onboarding\OnboardingGdprModels;
use AutoDudes\AiSuite\Onboarding\OnboardingGroupService;
use AutoDudes\AiSuite\Onboarding\OnboardingNote;
use AutoDudes\AiSuite\Onboarding\OnboardingOption;
use AutoDudes\AiSuite\Onboarding\OnboardingQuestion;
use AutoDudes\AiSuite\Onboarding\OnboardingStepInterface;
use AutoDudes\AiSuite\Onboarding\OnboardingValidationException;
use AutoDudes\AiSuite\Service\LocalizationService;
use AutoDudes\AiSuite\Utility\ByomIdentifierUtility;
use TYPO3\CMS\Backend\Module\ModuleProvider;

class EditorGroupStep implements OnboardingStepInterface
{
    public const FEATURES = 'tx_aisuite_features';
    public const MODELS = 'tx_aisuite_models';
    public const NEW_GROUP = 'new';
    public const FULL = 'full';
    public const CUSTOM = 'custom';
    public const MODULES = ['web_aisuite' => 'actions-document-open', 'files_aisuite' => 'apps-filetree-folder-media'];
    public const TABLES = [
        'tx_aisuite_domain_model_custom_prompt_template',
        'tx_aisuite_domain_model_global_instructions',
        'tx_aisuite_domain_model_glossar',
    ];

    public const CATEGORIES = [
        'content' => ['enable_content_element_generation', 'enable_pages_generation', 'enable_news_generation', 'enable_image_generation', 'enable_rte_aiplugin', 'enable_rte_aieasylanguageplugin'],
        'metadata' => ['enable_metadata_generation'],
        'translation' => ['enable_translation', 'enable_translation_whole_page', 'enable_translation_sys_file_metadata', 'enable_translation_list_wizard', 'enable_auto_translation', 'enable_translation_deepl_sync'],
        'workflows' => ['enable_massaction_generation', 'enable_background_task_handling', 'enable_cli_workflow_execution'],
        'audits' => ['enable_audit'],
        'prompts' => ['enable_prompt_template_button', 'enable_global_instructions_button'],
        'transparency' => ['enable_provenance_overview', 'enable_statistics', 'enable_toolbar_stats_item'],
        'assistants' => ['enable_mcp_access', 'enable_mcp_media_upload', 'enable_mcp_rendered_page_read'],
        'administration' => ['enable_global_settings', 'enable_agency'],
    ];

    private const LL = 'LLL:EXT:ai_suite/Resources/Private/Language/locallang_module.xlf:aiSuite.module.onboarding.editorGroup.';
    private const OTHER = 'other';
    private const ADMINISTRATION = 'administration';
    private const NOT_PRESELECTED = ['enable_mcp_access', 'enable_mcp_media_upload', 'enable_mcp_rendered_page_read', 'enable_cli_workflow_execution'];
    private const CUSTOM_ONLY = ['preset' => self::CUSTOM];

    public function __construct(
        protected readonly OnboardingGroupService $groupService,
        protected readonly LocalizationService $localizationService,
        protected readonly ModuleProvider $moduleProvider,
        protected readonly OnboardingGdprModels $gdprModels,
    ) {}

    public function getIdentifier(): string
    {
        return 'editorGroup';
    }

    public function getLabel(): string
    {
        return self::LL.'label';
    }

    public function getTitle(): string
    {
        return self::LL.'title';
    }

    public function getDescription(): string
    {
        return self::LL.'description';
    }

    public function getSorting(): int
    {
        return 40;
    }

    public function isRequired(): bool
    {
        return false;
    }

    public function isComplete(): bool
    {
        return null !== $this->groupService->find();
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function getLinks(): array
    {
        return [];
    }

    public function getQuestions(): array
    {
        $groups = [new OnboardingOption(self::NEW_GROUP, self::LL.'option.newGroup')];
        foreach ($this->groupService->selectableGroups() as $group) {
            $groups[] = new OnboardingOption((string) $group['uid'], $group['title']);
        }
        $questions = [
            new OnboardingQuestion('group', OnboardingQuestion::TYPE_SELECT, self::LL.'question.group', self::LL.'question.group.description', $groups, half: true),
            new OnboardingQuestion('title', OnboardingQuestion::TYPE_TEXT, self::LL.'question.title', self::LL.'question.title.description', visibleWhen: ['group' => self::NEW_GROUP], half: true),
            new OnboardingQuestion('modules', OnboardingQuestion::TYPE_MULTICHOICE, self::LL.'question.modules', self::LL.'question.modules.description', $this->moduleOptions()),
            new OnboardingQuestion('preset', OnboardingQuestion::TYPE_CHOICE, self::LL.'question.preset', '', [
                new OnboardingOption(self::FULL, self::LL.'preset.full', self::LL.'preset.full.description', icon: 'actions-star'),
                new OnboardingOption(self::CUSTOM, self::LL.'preset.custom', self::LL.'preset.custom.description', icon: 'actions-cog'),
            ]),
        ];
        foreach ($this->featureCategories() as $category => $options) {
            $questions[] = new OnboardingQuestion('features_'.$category, OnboardingQuestion::TYPE_CHECKLIST, self::LL.'category.'.$category, '', $options, advanced: true, section: self::LL.'section.custom', visibleWhen: self::CUSTOM_ONLY);
        }
        $questions[] = new OnboardingQuestion('tables', OnboardingQuestion::TYPE_CHECKLIST, self::LL.'category.records', self::LL.'category.records.description', $this->tableOptions(), advanced: true, section: self::LL.'section.custom', visibleWhen: self::CUSTOM_ONLY);
        $questions[] = new OnboardingQuestion('models', OnboardingQuestion::TYPE_CHECKLIST, self::LL.'category.models', self::LL.($this->gdprModels->isEuOnly() ? 'category.models.eu' : 'category.models.description'), $this->modelOptions(), advanced: true, section: self::LL.'section.custom', visibleWhen: self::CUSTOM_ONLY);

        return $questions;
    }

    public function getAnswers(): array
    {
        $group = $this->groupService->find();
        $features = null === $group ? $this->defaultFeatures() : self::selected($group['permissions'], self::FEATURES);
        $answers = [
            'group' => null === $group ? self::NEW_GROUP : (string) $group['uid'],
            'title' => null === $group ? $this->localizationService->translate(self::LL.'defaultTitle') : $group['title'],
            'modules' => null === $group ? $this->availableModules() : array_values(array_intersect($group['modules'], $this->availableModules())),
            'tables' => null === $group ? $this->availableTables() : array_values(array_intersect($group['tables'], $this->availableTables())),
            'models' => null === $group ? $this->allowedModels() : self::selected($group['permissions'], self::MODELS),
        ];
        $answers['preset'] = null !== $group && $this->isEverything($features, $answers['tables'], $answers['models']) ? self::FULL : self::CUSTOM;
        foreach ($this->featureCategories() as $category => $options) {
            $answers['features_'.$category] = array_values(array_intersect($features, self::values($options)));
        }

        return $answers;
    }

    public function getNotes(): array
    {
        return [new OnboardingNote(self::LL.'note.assign')];
    }

    public function getSummary(): array
    {
        $group = $this->groupService->find();
        if (null === $group) {
            return [new OnboardingNote(self::LL.'summary.none', OnboardingNote::WARNING)];
        }

        return [new OnboardingNote(self::LL.'summary.group', OnboardingNote::SUCCESS, [
            $group['title'],
            \count(array_intersect($group['modules'], $this->availableModules())),
            \count(self::selected($group['permissions'], self::FEATURES)),
            \count(self::selected($group['permissions'], self::MODELS)),
        ])];
    }

    public function apply(array $submitted): void
    {
        $questions = $this->getQuestions();
        $group = (string) ($submitted['group'] ?? '');
        if (!$questions[0]->hasOption($group)) {
            throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.invalidOption');
        }
        $title = trim((string) ($submitted['title'] ?? ''));
        if (self::NEW_GROUP === $group && '' === $title) {
            throw new OnboardingValidationException(self::LL.'error.titleMissing');
        }
        $modules = self::strings($submitted['modules'] ?? []);
        if ([] !== array_diff($modules, $this->availableModules())) {
            throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.invalidOption');
        }
        $preset = (string) ($submitted['preset'] ?? '');
        if (!$questions[3]->hasOption($preset)) {
            throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.invalidOption');
        }
        if (self::FULL === $preset) {
            $features = $this->allFeatures();
            $tables = $this->availableTables();
            $models = $this->allowedModels();
        } else {
            $features = [];
            foreach (array_keys($this->featureCategories()) as $category) {
                $features = [...$features, ...self::checked($submitted['features_'.$category] ?? [], self::FEATURES)];
            }
            $tables = self::strings($submitted['tables'] ?? []);
            if ([] !== array_diff($tables, $this->availableTables())) {
                throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.invalidOption');
            }
            $models = array_values(array_intersect(self::checked($submitted['models'] ?? [], self::MODELS), $this->allowedModels()));
        }

        $this->groupService->assign(
            self::NEW_GROUP === $group ? null : (int) $group,
            $title,
            [self::FEATURES, self::MODELS],
            [...$features, ...$models],
            $this->availableModules(),
            $modules,
            $this->availableTables(),
            $tables,
        );
    }

    /**
     * @return list<string>
     */
    public function availableModules(): array
    {
        return array_values(array_filter(
            array_keys(self::MODULES),
            fn (string $module): bool => $this->moduleProvider->isModuleRegistered($module),
        ));
    }

    /**
     * @return list<OnboardingOption>
     */
    public static function permissionOptions(string $permissionGroup): array
    {
        $items = $GLOBALS['TYPO3_CONF_VARS']['BE']['customPermOptions'][$permissionGroup]['items'] ?? [];
        $options = [];
        foreach (is_array($items) ? $items : [] as $key => $item) {
            $options[] = new OnboardingOption($permissionGroup.':'.$key, is_array($item) ? (string) ($item[0] ?? $key) : (string) $key);
        }

        return $options;
    }

    /**
     * @param list<string> $permissions
     *
     * @return list<string>
     */
    public static function selected(array $permissions, string $permissionGroup): array
    {
        return array_values(array_filter($permissions, static fn (string $permission): bool => str_starts_with($permission, $permissionGroup.':')));
    }

    /**
     * @return list<string>
     *
     * @throws OnboardingValidationException
     */
    public static function checked(mixed $submitted, string $permissionGroup): array
    {
        $submitted = self::strings($submitted);
        $allowed = self::values(self::permissionOptions($permissionGroup));
        foreach ($submitted as $permission) {
            if (!in_array($permission, $allowed, true)) {
                throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.invalidOption');
            }
        }

        return $submitted;
    }

    /**
     * @return array<string, list<OnboardingOption>>
     */
    private function featureCategories(): array
    {
        $categories = [];
        foreach (self::permissionOptions(self::FEATURES) as $option) {
            $flag = substr($option->value, strlen(self::FEATURES) + 1);
            $category = self::OTHER;
            foreach (self::CATEGORIES as $name => $flags) {
                if (in_array($flag, $flags, true)) {
                    $category = $name;

                    break;
                }
            }
            $label = self::OTHER === $category ? $option->label : self::LL.'feature.'.$flag;
            $categories[$category][] = new OnboardingOption($option->value, $label);
        }
        $ordered = [];
        foreach ([...array_keys(self::CATEGORIES), self::OTHER] as $name) {
            if (isset($categories[$name])) {
                $ordered[$name] = $categories[$name];
            }
        }

        return $ordered;
    }

    /**
     * @return list<string>
     */
    private function defaultFeatures(): array
    {
        $excluded = array_map(static fn (string $flag): string => self::FEATURES.':'.$flag, [...self::CATEGORIES[self::ADMINISTRATION], ...self::NOT_PRESELECTED]);

        return array_values(array_diff($this->allFeatures(), $excluded));
    }

    /**
     * @return list<string>
     */
    private function allFeatures(): array
    {
        return self::values(self::permissionOptions(self::FEATURES));
    }

    /**
     * @return list<string>
     */
    private function availableTables(): array
    {
        return array_values(array_filter(self::TABLES, static fn (string $table): bool => isset($GLOBALS['TCA'][$table])));
    }

    /**
     * @return list<string>
     */
    private function allowedModels(): array
    {
        return self::values(array_values(array_filter($this->modelOptions(), static fn (OnboardingOption $option): bool => !$option->disabled)));
    }

    /**
     * @return list<OnboardingOption>
     */
    private function modelOptions(): array
    {
        $allowed = $this->gdprModels->allowedModels();
        $options = [];
        foreach (self::permissionOptions(self::MODELS) as $option) {
            $key = substr($option->value, strlen(self::MODELS) + 1);
            $blocked = null !== $allowed && ByomIdentifierUtility::PERMISSION !== $key && !in_array($key, $allowed, true);
            $options[] = new OnboardingOption($option->value, $option->label, $blocked ? self::LL.'model.notGdpr' : '', disabled: $blocked);
        }

        return $options;
    }

    /**
     * @return list<OnboardingOption>
     */
    private function moduleOptions(): array
    {
        return array_map(
            static fn (string $module): OnboardingOption => new OnboardingOption($module, self::LL.'module.'.$module, self::LL.'module.'.$module.'.description', icon: self::MODULES[$module]),
            $this->availableModules(),
        );
    }

    /**
     * @return list<OnboardingOption>
     */
    private function tableOptions(): array
    {
        return array_map(
            static fn (string $table): OnboardingOption => new OnboardingOption($table, self::LL.'table.'.$table),
            $this->availableTables(),
        );
    }

    /**
     * @param list<string> $features
     * @param list<string> $tables
     * @param list<string> $models
     */
    private function isEverything(array $features, array $tables, array $models): bool
    {
        return [] === array_diff($this->allFeatures(), $features)
            && [] === array_diff($this->availableTables(), $tables)
            && [] === array_diff($this->allowedModels(), $models);
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    /**
     * @param list<OnboardingOption> $options
     *
     * @return list<string>
     */
    private static function values(array $options): array
    {
        return array_map(static fn (OnboardingOption $option): string => $option->value, $options);
    }
}
