<?php

declare(strict_types=1);

namespace RootBa\SparkDms\Domain\Repository;

use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

/**
 * Repository for DocumentCategory entities
 * 
 * @extends Repository<\RootBa\SparkDms\Domain\Model\DocumentCategory>
 * @author Ernedin Zajko <ezajko@root.ba>
 */
class DocumentCategoryRepository extends Repository
{
    protected $defaultOrderings = [
        'title' => QueryInterface::ORDER_ASCENDING,
    ];

    /**
     * Initialize repository - disable storagePid restriction
     */
    public function initializeObject(): void
    {
        $querySettings = $this->createQuery()->getQuerySettings();
        $querySettings->setRespectStoragePage(false);
        $querySettings->setRespectSysLanguage(false);
        $this->setDefaultQuerySettings($querySettings);
    }
}
