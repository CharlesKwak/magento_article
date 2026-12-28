<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Cron;

use ThirdParty\BlogArticle\Model\Revision\Workflow;

class PublishRevisions
{
    public function __construct(private Workflow $workflow)
    {
    }

    public function execute(): void
    {
        $this->workflow->publishDue();
    }
}
