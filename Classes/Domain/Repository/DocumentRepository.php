<?php

declare(strict_types=1);

namespace RootBa\SparkDms\Domain\Repository;

use RootBa\SparkDms\Domain\Model\Dto\DocumentDemand;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Repository for Document entities with demand-based filtering
 * 
 * @extends Repository<\RootBa\SparkDms\Domain\Model\Document>
 * @author Ernedin Zajko <ezajko@root.ba>
 */
class DocumentRepository extends Repository
{
    protected $defaultOrderings = [
        'documentDate' => QueryInterface::ORDER_DESCENDING,
        'title' => QueryInterface::ORDER_ASCENDING,
    ];

    /**
     * Initialize repository - disable storagePid restriction if not configured
     * This allows finding records from any page, which is typical for DMS systems
     */
    public function initializeObject(): void
    {
        $querySettings = $this->createQuery()->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $querySettings->setRespectSysLanguage(false);
        $this->setDefaultQuerySettings($querySettings);
    }

    /**
     * Find documents by demand (with filtering)
     * 
     * @param DocumentDemand $demand Filter criteria
     * @return QueryResultInterface<\RootBa\SparkDms\Domain\Model\Document>
     */
    public function findByDemand(DocumentDemand $demand): QueryResultInterface
    {
        $query = $this->createQuery();
        $constraints = [];

        // Search filter (title and registryNumber)
        if (!empty($demand->getSearch())) {
            $searchTerm = '%' . $demand->getSearch() . '%';
            $constraints[] = $query->logicalOr(
                $query->like('title', $searchTerm),
                $query->like('registryNumber', $searchTerm)
            );
        }

        // Type filter
        if ($demand->getType() !== null) {
            $constraints[] = $query->equals('type', $demand->getType());
        }

        // Category filter (MM relation)
        if ($demand->getCategory() !== null) {
            $constraints[] = $query->contains('category', $demand->getCategory());
        }

        // Date range: From
        if ($demand->getDateFrom() !== null) {
            $constraints[] = $query->greaterThanOrEqual('documentDate', $demand->getDateFrom());
        }

        // Date range: To
        if ($demand->getDateTo() !== null) {
            $constraints[] = $query->lessThanOrEqual('documentDate', $demand->getDateTo());
        }

        // Allowed Categories (FlexForm constraint - document must be in one of these)
        $allowedCategories = $demand->getAllowedCategories();
        if (!empty($allowedCategories)) {
            $categoryConstraints = [];
            foreach ($allowedCategories as $categoryUid) {
                $categoryConstraints[] = $query->contains('category', $categoryUid);
            }
            $constraints[] = $query->logicalOr(...$categoryConstraints);
        }

        // Allowed Types (FlexForm constraint - document must be one of these types)
        $allowedTypes = $demand->getAllowedTypes();
        if (!empty($allowedTypes)) {
            $constraints[] = $query->in('type', $allowedTypes);
        }

        // Apply constraints
        $selectedDocumentUids = $demand->getSelectedDocumentUids();
        if (!empty($selectedDocumentUids)) {
            // Explicit selection overrides all other filters
            $query->matching($query->in('uid', $selectedDocumentUids));
        } elseif (!empty($constraints)) {
            $query->matching($query->logicalAnd(...$constraints));
        }

        // Ordering
        $orderings = $demand->getOrdering();
        if (!empty($orderings)) {
            $queryOrderings = [];
            foreach ($orderings as $field => $direction) {
                $queryOrderings[$field] = strtoupper($direction) === 'ASC' 
                    ? QueryInterface::ORDER_ASCENDING 
                    : QueryInterface::ORDER_DESCENDING;
            }
            $query->setOrderings($queryOrderings);
        }

        // Limit
        if ($demand->getLimit() > 0) {
            $query->setLimit($demand->getLimit());
        }

        // Offset (for pagination)
        if ($demand->getOffset() > 0) {
            $query->setOffset($demand->getOffset());
        }

        return $query->execute();
    }

    /**
     * Find documents by multiple type UIDs
     * 
     * @param array<int> $typeUids
     * @return QueryResultInterface<\RootBa\SparkDms\Domain\Model\Document>
     */
    public function findByTypeUids(array $typeUids): QueryResultInterface
    {
        $query = $this->createQuery();
        
        if (!empty($typeUids)) {
            $query->matching($query->in('type', $typeUids));
        }

        return $query->execute();
    }

    /**
     * Find documents by multiple category UIDs (any match)
     * 
     * @param array<int> $categoryUids
     * @return QueryResultInterface<\RootBa\SparkDms\Domain\Model\Document>
     */
    public function findByCategoryUids(array $categoryUids): QueryResultInterface
    {
        $query = $this->createQuery();
        
        if (!empty($categoryUids)) {
            $categoryConstraints = [];
            foreach ($categoryUids as $categoryUid) {
                $categoryConstraints[] = $query->contains('category', $categoryUid);
            }
            $query->matching($query->logicalOr(...$categoryConstraints));
        }

        return $query->execute();
    }
    /**
     * Get available filter options (categories, types, years) for a base demand scope
     *
     * @return array{categories: int[], types: int[], years: array<int, int>}
     */
    public function findFilterOptions(DocumentDemand $demand): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable('tx_sparkdms_domain_model_document');

        $queryBuilder
            ->select('d.uid', 'd.type', 'd.document_date')
            ->from('tx_sparkdms_domain_model_document', 'd')
            ->where(
                $queryBuilder->expr()->eq('d.deleted', 0),
                $queryBuilder->expr()->eq('d.hidden', 0)
            );

        $selectedDocumentUids = $demand->getSelectedDocumentUids();
        if (!empty($selectedDocumentUids)) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->in(
                    'd.uid',
                    $queryBuilder->createNamedParameter($selectedDocumentUids, Connection::PARAM_INT_ARRAY)
                )
            );
        } else {
            $allowedTypes = $demand->getAllowedTypes();
            if (!empty($allowedTypes)) {
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->in(
                        'd.type',
                        $queryBuilder->createNamedParameter($allowedTypes, Connection::PARAM_INT_ARRAY)
                    )
                );
            }
            $allowedCategories = $demand->getAllowedCategories();
            if (!empty($allowedCategories)) {
                $queryBuilder->innerJoin(
                    'd',
                    'tx_sparkdms_documentcategory_mm',
                    'mm',
                    'mm.uid_local = d.uid'
                );
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->in(
                        'mm.uid_foreign',
                        $queryBuilder->createNamedParameter($allowedCategories, Connection::PARAM_INT_ARRAY)
                    )
                );
            }
            if ($demand->getDateFrom() !== null) {
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->gte(
                        'd.document_date',
                        $queryBuilder->createNamedParameter($demand->getDateFrom()->getTimestamp(), Connection::PARAM_INT)
                    )
                );
            }
            if ($demand->getDateTo() !== null) {
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->lte(
                        'd.document_date',
                        $queryBuilder->createNamedParameter($demand->getDateTo()->getTimestamp(), Connection::PARAM_INT)
                    )
                );
            }
        }

        $queryBuilder->groupBy('d.uid', 'd.type', 'd.document_date');
        $rows = $queryBuilder->executeQuery()->fetchAllAssociative();

        $typeUids = [];
        $years = [];
        $documentUids = [];
        foreach ($rows as $row) {
            $documentUids[] = (int)$row['uid'];
            $typeUid = (int)$row['type'];
            if ($typeUid > 0) {
                $typeUids[$typeUid] = $typeUid;
            }
            $year = (int)date('Y', (int)$row['document_date']);
            if ($year > 0) {
                $years[$year] = $year;
            }
        }
        krsort($years);

        $categoryUids = [];
        if ($documentUids !== []) {
            $mmQueryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
                ->getQueryBuilderForTable('tx_sparkdms_documentcategory_mm');
            $categoryRows = $mmQueryBuilder
                ->select('uid_foreign')
                ->distinct()
                ->from('tx_sparkdms_documentcategory_mm')
                ->where(
                    $mmQueryBuilder->expr()->in(
                        'uid_local',
                        $mmQueryBuilder->createNamedParameter($documentUids, Connection::PARAM_INT_ARRAY)
                    )
                )
                ->executeQuery()
                ->fetchFirstColumn();
            foreach ($categoryRows as $categoryUid) {
                $categoryUid = (int)$categoryUid;
                if ($categoryUid > 0) {
                    $categoryUids[$categoryUid] = $categoryUid;
                }
            }
        }

        return [
            'categories' => array_values($categoryUids),
            'types' => array_values($typeUids),
            'years' => $years,
        ];
    }

    /**
     * Get all unique years from documentDate for filtering
     * 
     * @return array<int>
     */
    public function findAllYears(): array
    {
        $queryBuilder = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Database\ConnectionPool::class)
            ->getQueryBuilderForTable('tx_sparkdms_domain_model_document');
        
        $years = $queryBuilder
            ->select('document_date')
            ->from('tx_sparkdms_domain_model_document')
            ->where($queryBuilder->expr()->gt('document_date', 0))
            ->groupBy('document_date')
            ->orderBy('document_date', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();

        $uniqueYears = [];
        foreach ($years as $row) {
            $year = (int)date('Y', (int)$row['document_date']);
            if ($year > 0) {
                $uniqueYears[$year] = $year;
            }
        }
        
        return $uniqueYears;
    }
}
