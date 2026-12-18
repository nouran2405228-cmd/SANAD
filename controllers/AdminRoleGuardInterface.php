<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\AdminIdentity;

/**
 * DESIGN PATTERN - STRATEGY (role guard / middleware)
 *
 * Every dashboard controller can be given a different guard without changing
 * its own code. authorize() returns the verified admin or throws a
 * DashboardException (401 not signed in, 403 wrong role).
 */
interface AdminRoleGuardInterface
{
    public function authorize(): AdminIdentity;
}
