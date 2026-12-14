<?php

namespace App\Logging;

use Illuminate\Log\LogManager;

/**
 * F-009 R9: Laravel's emergency logger — used when a configured channel cannot
 * be built — takes no taps. It gets the same redaction as every channel (A24).
 */
class RedactingLogManager extends LogManager
{
    protected function createEmergencyLogger()
    {
        $logger = parent::createEmergencyLogger();
        $logger->getLogger()->pushProcessor(new RedactSensitiveData);

        return $logger;
    }
}
