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

namespace AutoDudes\AiSuite\Onboarding;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class OnboardingGroupService
{
    public const MARKER_FIELD = 'tx_aisuite_onboarding_key';
    public const EDITOR_GROUP = 'ai_suite_editors';

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * @return null|array{uid: int, title: string, permissions: list<string>, modules: list<string>, tables: list<string>, tablesSelect: list<string>}
     */
    public function find(string $marker = self::EDITOR_GROUP): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('be_groups');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('uid', 'title', 'custom_options', 'groupMods', 'tables_select', 'tables_modify')
            ->from('be_groups')
            ->where($queryBuilder->expr()->eq(self::MARKER_FIELD, $queryBuilder->createNamedParameter($marker)))
            ->orderBy('uid')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative()
        ;

        return false === $row ? null : self::group($row);
    }

    /**
     * @return list<array{uid: int, title: string}>
     */
    public function selectableGroups(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('be_groups');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $queryBuilder
            ->select('uid', 'title')
            ->from('be_groups')
            ->orderBy('title')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        return array_map(static fn (array $row): array => ['uid' => (int) $row['uid'], 'title' => (string) $row['title']], $rows);
    }

    /**
     * @param list<string> $managedPrefixes
     * @param list<string> $permissions
     * @param list<string> $managedModules
     * @param list<string> $modules
     * @param list<string> $managedTables
     * @param list<string> $tables
     *
     * @throws OnboardingValidationException
     */
    public function assign(?int $groupUid, string $title, array $managedPrefixes, array $permissions, array $managedModules = [], array $modules = [], array $managedTables = [], array $tables = [], string $marker = self::EDITOR_GROUP): int
    {
        $marked = $this->find($marker);
        $target = null === $groupUid ? null : $this->findByUid($groupUid);
        if (null !== $groupUid && null === $target) {
            throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.invalidOption');
        }
        $data = [];
        if (null !== $marked && $marked['uid'] !== ($target['uid'] ?? 0)) {
            $data[$marked['uid']] = [self::MARKER_FIELD => ''];
        }
        $record = ['custom_options' => $this->mergedOptions($target['permissions'] ?? [], $managedPrefixes, $permissions)];
        if ([] !== $managedModules) {
            $record['groupMods'] = self::replaced($target['modules'] ?? [], $managedModules, $modules);
        }
        if ([] !== $managedTables) {
            $record['tables_select'] = self::replaced($target['tablesSelect'] ?? [], $managedTables, $tables);
            $record['tables_modify'] = self::replaced($target['tables'] ?? [], $managedTables, $tables);
        }
        if (null === $target) {
            $record += ['pid' => 0, 'title' => $title, self::MARKER_FIELD => $marker];
            $data['NEW_onboarding'] = $record;
        } else {
            $record[self::MARKER_FIELD] = $marker;
            $data[$target['uid']] = $record;
        }
        $substituted = $this->process($data);

        return (int) ($substituted['NEW_onboarding'] ?? $target['uid'] ?? 0);
    }

    /**
     * @param list<string> $managedPrefixes
     * @param list<string> $permissions
     *
     * @throws OnboardingValidationException
     */
    public function updateMarked(array $managedPrefixes, array $permissions, string $marker = self::EDITOR_GROUP): void
    {
        $marked = $this->find($marker);
        if (null === $marked) {
            throw new OnboardingValidationException('module:aiSuite.module.onboarding.error.groupMissing');
        }
        $this->process([$marked['uid'] => ['custom_options' => $this->mergedOptions($marked['permissions'], $managedPrefixes, $permissions)]]);
    }

    /**
     * @return null|array{uid: int, title: string, permissions: list<string>, modules: list<string>, tables: list<string>, tablesSelect: list<string>}
     */
    private function findByUid(int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('be_groups');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder
            ->select('uid', 'title', 'custom_options', 'groupMods', 'tables_select', 'tables_modify')
            ->from('be_groups')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative()
        ;

        return false === $row ? null : self::group($row);
    }

    /**
     * @param list<string> $current
     * @param list<string> $managedPrefixes
     * @param list<string> $permissions
     */
    private function mergedOptions(array $current, array $managedPrefixes, array $permissions): string
    {
        $kept = array_filter(
            $current,
            static function (string $permission) use ($managedPrefixes): bool {
                foreach ($managedPrefixes as $prefix) {
                    if (str_starts_with($permission, $prefix.':')) {
                        return false;
                    }
                }

                return true;
            },
        );

        return implode(',', array_values(array_unique([...$kept, ...$permissions])));
    }

    /**
     * @param array<int|string, array<string, int|string>> $data
     *
     * @return array<string, int>
     *
     * @throws OnboardingValidationException
     */
    private function process(array $data): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['be_groups' => $data], []);
        $dataHandler->process_datamap();
        if ([] !== $dataHandler->errorLog) {
            throw new OnboardingValidationException(implode(' ', $dataHandler->errorLog));
        }

        return array_map('intval', $dataHandler->substNEWwithIDs);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{uid: int, title: string, permissions: list<string>, modules: list<string>, tables: list<string>, tablesSelect: list<string>}
     */
    private static function group(array $row): array
    {
        return [
            'uid' => (int) $row['uid'],
            'title' => (string) $row['title'],
            'permissions' => self::split((string) $row['custom_options']),
            'modules' => self::split((string) ($row['groupMods'] ?? '')),
            'tables' => self::split((string) ($row['tables_modify'] ?? '')),
            'tablesSelect' => self::split((string) ($row['tables_select'] ?? '')),
        ];
    }

    /**
     * @param list<string> $current
     * @param list<string> $managed
     * @param list<string> $wanted
     */
    private static function replaced(array $current, array $managed, array $wanted): string
    {
        return implode(',', array_values(array_unique([...array_diff($current, $managed), ...array_intersect($wanted, $managed)])));
    }

    /**
     * @return list<string>
     */
    private static function split(string $list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $list))));
    }
}
