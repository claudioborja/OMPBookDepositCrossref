<?php

namespace APP\plugins\importexport\OMPBookDepositCrossref\classes;

use APP\plugins\importexport\OMPBookDepositCrossref\OMPBookDepositCrossrefPlugin;
use PKP\scheduledTask\ScheduledTask;

final class PollCrossrefDeposits extends ScheduledTask
{
    public function __construct(private OMPBookDepositCrossrefPlugin $plugin)
    {
        parent::__construct();
    }

    protected function executeActions(): bool
    {
        $this->plugin->pollPendingDeposits();
        return true;
    }
}
