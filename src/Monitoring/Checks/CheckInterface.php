<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring\Checks;

use InfraPilot\Monitoring\CheckResult;

interface CheckInterface
{
    /**
     * @param array{target:string,port:?int,timeout_seconds:int,params:array} $check
     */
    public function run(array $check): CheckResult;
}
