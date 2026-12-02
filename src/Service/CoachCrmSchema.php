<?php

declare(strict_types=1);

namespace App\Service;

final class CoachCrmSchema
{
    public static function install(GymStore $store): void
    {
        $store->db()->executeStatement("CREATE TABLE IF NOT EXISTS coach_crm_contacts (
            id VARCHAR(32) PRIMARY KEY,
            coach_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            email VARCHAR(254) NOT NULL,
            name TEXT NOT NULL,
            notes TEXT NOT NULL DEFAULT '',
            follow_up TEXT,
            created_at TEXT NOT NULL,
            UNIQUE(coach_id,email)
        )");
    }
}
