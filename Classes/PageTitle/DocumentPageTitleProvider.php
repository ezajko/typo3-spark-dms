<?php

declare(strict_types=1);

namespace RootBa\SparkDms\PageTitle;

use TYPO3\CMS\Core\PageTitle\AbstractPageTitleProvider;

/**
 * Provides the document title as the page title on the DMS detail page.
 */
class DocumentPageTitleProvider extends AbstractPageTitleProvider
{
    public function setTitle(string $title): void
    {
        $this->title = $title;
    }
}
