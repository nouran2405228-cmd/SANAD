<?php
declare(strict_types=1);
namespace Sanad\Models;

/** An error that is safe to show to the client; the code is the HTTP status. */
final class DashboardException extends \RuntimeException
{
}
