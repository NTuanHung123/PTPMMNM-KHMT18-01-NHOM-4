<?php
declare(strict_types=1);

namespace App;

use PDO;

class MysqlRuleRepository implements RuleRepositoryInterface
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getAllLocations(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, code, name, description, is_active FROM locations WHERE is_active = 1 ORDER BY id ASC'
        );
        return $stmt->fetchAll();
    }

    public function findLocationById(int $locationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, code, name, description, is_active FROM locations WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $locationId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getAllWasteGroups(): array
    {
        $stmt = $this->pdo->query(
            'SELECT code, name, description, sort_order FROM waste_groups ORDER BY sort_order ASC'
        );
        return $stmt->fetchAll();
    }

    public function findRule(int $locationId, string $wasteGroupCode): ?array
    {
        $sql = <<<SQL
            SELECT
                r.id AS rule_id,
                r.location_id,
                r.waste_group_code,
                r.instruction,
                r.notes,
                r.updated_at,
                b.id AS bin_id,
                b.code AS bin_code,
                b.name AS bin_name,
                b.status AS bin_status,
                b.note AS bin_note
            FROM sorting_rules r
            INNER JOIN bins b ON b.id = r.bin_id
            WHERE r.location_id = :location_id AND r.waste_group_code = :waste_group
            LIMIT 1
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':location_id' => $locationId,
            ':waste_group' => $wasteGroupCode,
        ]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findRecognitionRequest(string $requestUuid): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM recognition_requests WHERE request_uuid = :uuid LIMIT 1'
        );
        $stmt->execute([':uuid' => $requestUuid]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function saveRecognitionRequest(array $data): void
    {
        $sql = <<<SQL
            INSERT INTO recognition_requests
                (request_uuid, location_id, image_path, image_source, ai_status, ai_waste_group, ai_waste_label, ai_confidence)
            VALUES
                (:request_uuid, :location_id, :image_path, :image_source, :ai_status, :ai_waste_group, :ai_waste_label, :ai_confidence)
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':request_uuid' => $data['request_uuid'],
            ':location_id' => $data['location_id'],
            ':image_path' => $data['image_path'],
            ':image_source' => $data['image_source'],
            ':ai_status' => $data['ai_status'] ?? 'pending',
            ':ai_waste_group' => $data['ai_waste_group'] ?? null,
            ':ai_waste_label' => $data['ai_waste_label'] ?? null,
            ':ai_confidence' => $data['ai_confidence'] ?? null,
        ]);
    }

    public function updateRecognitionResult(string $requestUuid, array $data): void
    {
        $sql = <<<SQL
            UPDATE recognition_requests
            SET ai_status = :ai_status,
                ai_waste_group = :ai_waste_group,
                ai_waste_label = :ai_waste_label,
                ai_confidence = :ai_confidence
            WHERE request_uuid = :request_uuid
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':request_uuid' => $requestUuid,
            ':ai_status' => $data['ai_status'],
            ':ai_waste_group' => $data['ai_waste_group'] ?? null,
            ':ai_waste_label' => $data['ai_waste_label'] ?? null,
            ':ai_confidence' => $data['ai_confidence'] ?? null,
        ]);
    }

    public function updateConfirmedSelection(string $requestUuid, int $locationId, string $wasteGroupCode, ?string $wasteLabel): void
    {
        $sql = <<<SQL
            UPDATE recognition_requests
            SET confirmed_location_id = :location_id,
                confirmed_waste_group = :waste_group,
                confirmed_waste_label = :waste_label
            WHERE request_uuid = :request_uuid
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':request_uuid' => $requestUuid,
            ':location_id' => $locationId,
            ':waste_group' => $wasteGroupCode,
            ':waste_label' => $wasteLabel,
        ]);
    }

    public function createFeedback(?string $requestUuid, int $locationId, string $wasteGroupCode, string $message): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO feedbacks (request_uuid, location_id, waste_group_code, message) VALUES (:req, :loc, :wg, :msg)'
        );
        $stmt->execute([
            ':req' => $requestUuid,
            ':loc' => $locationId,
            ':wg' => $wasteGroupCode,
            ':msg' => $message,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function listFeedbacks(): array
    {
        $sql = <<<SQL
            SELECT
                f.id, f.request_uuid, f.location_id, l.name AS location_name,
                f.waste_group_code, wg.name AS waste_group_name,
                f.message, f.status, f.created_at
            FROM feedbacks f
            INNER JOIN locations l ON l.id = f.location_id
            LEFT JOIN waste_groups wg ON wg.code = f.waste_group_code
            ORDER BY f.id DESC
        SQL;
        return $this->pdo->query($sql)->fetchAll();
    }

    public function updateFeedbackStatus(int $feedbackId, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE feedbacks SET status = :status WHERE id = :id');
        $stmt->execute([':status' => $status, ':id' => $feedbackId]);
    }

    public function upsertLocation(string $code, string $name, ?string $description): int
    {
        $sql = <<<SQL
            INSERT INTO locations (code, name, description, is_active)
            VALUES (:code, :name, :description, 1)
            ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), is_active = 1
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':code' => $code, ':name' => $name, ':description' => $description]);

        $idStmt = $this->pdo->prepare('SELECT id FROM locations WHERE code = :code LIMIT 1');
        $idStmt->execute([':code' => $code]);
        return (int) $idStmt->fetchColumn();
    }

    public function listBins(?int $locationId = null): array
    {
        if ($locationId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT b.*, l.name AS location_name FROM bins b INNER JOIN locations l ON l.id = b.location_id WHERE b.location_id = :loc ORDER BY b.id ASC'
            );
            $stmt->execute([':loc' => $locationId]);
            return $stmt->fetchAll();
        }
        return $this->pdo->query(
            'SELECT b.*, l.name AS location_name FROM bins b INNER JOIN locations l ON l.id = b.location_id ORDER BY b.location_id ASC, b.id ASC'
        )->fetchAll();
    }

    public function upsertBin(string $code, string $name, int $locationId, string $status, ?string $note): int
    {
        $sql = <<<SQL
            INSERT INTO bins (code, name, location_id, status, note)
            VALUES (:code, :name, :location_id, :status, :note)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                location_id = VALUES(location_id),
                status = VALUES(status),
                note = VALUES(note)
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':code' => $code,
            ':name' => $name,
            ':location_id' => $locationId,
            ':status' => $status,
            ':note' => $note,
        ]);

        $idStmt = $this->pdo->prepare('SELECT id FROM bins WHERE code = :code LIMIT 1');
        $idStmt->execute([':code' => $code]);
        return (int) $idStmt->fetchColumn();
    }

    public function listRules(?int $locationId = null): array
    {
        $sql = <<<SQL
            SELECT
                r.id, r.location_id, l.name AS location_name,
                r.waste_group_code, wg.name AS waste_group_name,
                r.bin_id, b.code AS bin_code, b.name AS bin_name, b.status AS bin_status,
                r.instruction, r.notes, r.updated_at
            FROM sorting_rules r
            INNER JOIN locations l ON l.id = r.location_id
            INNER JOIN waste_groups wg ON wg.code = r.waste_group_code
            INNER JOIN bins b ON b.id = r.bin_id
        SQL;
        if ($locationId !== null) {
            $stmt = $this->pdo->prepare($sql . ' WHERE r.location_id = :loc ORDER BY wg.sort_order ASC');
            $stmt->execute([':loc' => $locationId]);
            return $stmt->fetchAll();
        }
        return $this->pdo->query($sql . ' ORDER BY r.location_id ASC, wg.sort_order ASC')->fetchAll();
    }

    public function upsertRule(int $locationId, string $wasteGroupCode, int $binId, string $instruction, ?string $notes): void
    {
        $sql = <<<SQL
            INSERT INTO sorting_rules (location_id, waste_group_code, bin_id, instruction, notes)
            VALUES (:loc, :wg, :bin, :inst, :notes)
            ON DUPLICATE KEY UPDATE
                bin_id = VALUES(bin_id),
                instruction = VALUES(instruction),
                notes = VALUES(notes)
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':loc' => $locationId,
            ':wg' => $wasteGroupCode,
            ':bin' => $binId,
            ':inst' => $instruction,
            ':notes' => $notes,
        ]);
    }

    public function deleteRule(int $ruleId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM sorting_rules WHERE id = :id');
        $stmt->execute([':id' => $ruleId]);
    }
}
