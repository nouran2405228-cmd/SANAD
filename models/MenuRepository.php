<?php
declare(strict_types=1);
namespace Sanad\Models;

use PDO;

final class MenuRepository
{
    public function __construct(private readonly PDO $db) {}

    public function activeForRole(string $role): array
    {
        $q = $this->db->prepare('SELECT section_key, label_en, label_ar, icon FROM dashboard_menus
            WHERE role = ? AND is_active = 1 ORDER BY sort_order, menu_id');
        $q->execute([$role]);
        return $q->fetchAll();
    }
}
