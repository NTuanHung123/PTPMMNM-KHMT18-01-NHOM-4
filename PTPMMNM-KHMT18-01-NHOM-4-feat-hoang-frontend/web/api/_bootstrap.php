<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Validator.php';
require_once __DIR__ . '/../src/AiClient.php';
require_once __DIR__ . '/../src/RuleRepositoryInterface.php';
require_once __DIR__ . '/../src/MysqlRuleRepository.php';
require_once __DIR__ . '/../src/JsonRuleRepository.php';
require_once __DIR__ . '/../src/RepositoryFactory.php';
require_once __DIR__ . '/../src/RuleService.php';

use App\RepositoryFactory;
use App\RuleService;

$config = require __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function jsonResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonError(int $statusCode, string $code, string $message, ?string $field = null, array $extra = []): void
{
    $error = ['code' => $code, 'message' => $message];
    if ($field !== null) {
        $error['field'] = $field;
    }
    foreach ($extra as $k => $v) {
        $error[$k] = $v;
    }
    jsonResponse($statusCode, ['ok' => false, 'error' => $error]);
}

function readJsonOrPostInput(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw ?: '', true);
        return is_array($decoded) ? $decoded : [];
    }
    return $_POST;
}

function createRuleService(array $config): array
{
    try {
        $repo = RepositoryFactory::create($config);
        $service = new RuleService($repo, $config);
        return [$repo, $service];
    } catch (\Throwable $e) {
        jsonError(500, 'DB_CONNECTION_ERROR', 'Không thể kết nối cơ sở dữ liệu.');
        exit;
    }
}
