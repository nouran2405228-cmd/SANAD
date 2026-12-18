<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use PDO;
use Sanad\Models\PatientAccessMapper;
use Sanad\Models\PatientAccessRepository;
use Sanad\Models\PatientAccessService;

/**
 * DESIGN PATTERN - FACTORY
 *
 * The one place that wires the Patient Access objects together, shared by
 * patient_access_api.php and site_data.php.
 */
final class PatientAccessFactory
{
    public static function service(PDO $pdo): PatientAccessService
    {
        return new PatientAccessService(new PatientAccessRepository($pdo), new PatientAccessMapper());
    }

    public static function guard(SessionManager $session, PDO $pdo): AdminRoleGuardInterface
    {
        return new PatientAccessRoleGuard($session, new PatientAccessRepository($pdo));
    }

    public static function controller(SessionManager $session, PDO $pdo): PatientAccessDashboardController
    {
        return new PatientAccessDashboardController(
            self::service($pdo),
            self::guard($session, $pdo),
            new CsrfGuard($session)
        );
    }
}
