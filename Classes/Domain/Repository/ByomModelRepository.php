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

namespace AutoDudes\AiSuite\Domain\Repository;

use AutoDudes\AiSuite\Service\WorkspaceContextService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;

class ByomModelRepository extends AbstractRepository
{
    public const TABLE = 'tx_aisuite_domain_model_byom_model';

    public function __construct(
        ConnectionPool $connectionPool,
        WorkspaceContextService $workspaceContextService,
    ) {
        parent::__construct($connectionPool, $workspaceContextService, self::TABLE, 'sorting');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findActive(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new HiddenRestriction())
        ;

        return array_values($queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->orderBy('sorting')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative());
    }

    /**
     * @return array<int, int>
     */
    public function findIconFileUids(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new HiddenRestriction())
        ;

        $rows = $queryBuilder
            ->select('model.uid AS model', 'reference.uid_local AS file')
            ->from(self::TABLE, 'model')
            ->join(
                'model',
                'sys_file_reference',
                'reference',
                (string) $queryBuilder->expr()->and(
                    $queryBuilder->expr()->eq('reference.uid_foreign', $queryBuilder->quoteIdentifier('model.uid')),
                    $queryBuilder->expr()->eq('reference.tablenames', $queryBuilder->createNamedParameter(self::TABLE)),
                    $queryBuilder->expr()->eq('reference.fieldname', $queryBuilder->createNamedParameter('icon_file')),
                ),
            )
            ->orderBy('reference.sorting_foreign')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $files = [];
        foreach ($rows as $row) {
            $files[(int) $row['model']] ??= (int) $row['file'];
        }

        return $files;
    }
}
