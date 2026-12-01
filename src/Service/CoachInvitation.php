<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final class CoachInvitation
{
    public function __construct(private readonly GymStore $store)
    {
    }

    public static function install(GymStore $store): void
    {
        $db = $store->db();
        $db->executeStatement('CREATE TABLE IF NOT EXISTS coach_invitations (
            id VARCHAR(32) PRIMARY KEY,
            coach_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            email VARCHAR(254) NOT NULL,
            token_hash VARCHAR(64) NOT NULL UNIQUE,
            created_at TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            sent_at TEXT,
            accepted_at TEXT,
            revoked_at TEXT,
            member_id INTEGER REFERENCES users(id) ON DELETE SET NULL
        )');
        $db->executeStatement('CREATE INDEX IF NOT EXISTS coach_invitations_owner ON coach_invitations(coach_id, created_at)');
        $db->executeStatement('CREATE INDEX IF NOT EXISTS coach_clients_member ON coach_clients(member_id, coach_id)');
    }

    public function current(string $hash): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            return null;
        }
        $row = $this->store->db()->fetchAssociative(
            "SELECT i.*, u.name coach_name FROM coach_invitations i
             JOIN users u ON u.id=i.coach_id AND u.active=1 AND u.role='coach'
             WHERE i.token_hash=? AND i.expires_at>? AND i.accepted_at IS NULL AND i.revoked_at IS NULL",
            [$hash, gmdate('Y-m-d H:i:s')],
        );
        return $row ?: null;
    }

    public function atomic(callable $operation): mixed
    {
        $this->store->beginWrite();
        $db = $this->store->db();
        try {
            $result = $operation($db);
            $db->executeStatement('COMMIT');
            return $result;
        } catch (\Throwable $error) {
            $db->executeStatement('ROLLBACK');
            throw $error;
        }
    }

    public function accept(string $hash, int $member): bool
    {
        return $this->atomic(function (Connection $db) use ($hash, $member): bool {
            $invite = $this->current($hash);
            $user = $db->fetchAssociative("SELECT id,email FROM users WHERE id=? AND active=1 AND role='member'", [$member]);
            if (!$invite || !$user || strcasecmp($invite['email'], $user['email']) !== 0 || (int) $invite['coach_id'] === $member) {
                return false;
            }
            $db->executeStatement('INSERT INTO coach_clients(coach_id,member_id) VALUES(?,?) ON CONFLICT(coach_id,member_id) DO NOTHING', [$invite['coach_id'], $member]);
            $db->update('coach_invitations', ['accepted_at' => gmdate('Y-m-d H:i:s'), 'member_id' => $member], ['id' => $invite['id']]);
            return true;
        });
    }
}
