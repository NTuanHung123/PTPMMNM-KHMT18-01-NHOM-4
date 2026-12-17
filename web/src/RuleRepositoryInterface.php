<?php
declare(strict_types=1);

namespace App;

interface RuleRepositoryInterface
{
    public function getAllLocations(): array;
    public function findLocationById(int $locationId): ?array;
    public function getAllWasteGroups(): array;
    public function findRule(int $locationId, string $wasteGroupCode): ?array;

    public function findRecognitionRequest(string $requestUuid): ?array;
    public function saveRecognitionRequest(array $data): void;
    public function updateRecognitionResult(string $requestUuid, array $data): void;
    public function updateConfirmedSelection(string $requestUuid, int $locationId, string $wasteGroupCode, ?string $wasteLabel): void;

    public function createFeedback(?string $requestUuid, int $locationId, string $wasteGroupCode, string $message): int;
    public function listFeedbacks(): array;
    public function updateFeedbackStatus(int $feedbackId, string $status): void;

    // Admin CRUD
    public function upsertLocation(string $code, string $name, ?string $description): int;
    public function listBins(?int $locationId = null): array;
    public function upsertBin(string $code, string $name, int $locationId, string $status, ?string $note): int;
    public function listRules(?int $locationId = null): array;
    public function upsertRule(int $locationId, string $wasteGroupCode, int $binId, string $instruction, ?string $notes): void;
    public function deleteRule(int $ruleId): void;
}
