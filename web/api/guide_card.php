<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Validator.php';
require_once __DIR__ . '/../src/RuleRepositoryInterface.php';
require_once __DIR__ . '/../src/MysqlRuleRepository.php';
require_once __DIR__ . '/../src/JsonRuleRepository.php';
require_once __DIR__ . '/../src/RepositoryFactory.php';
require_once __DIR__ . '/../src/RuleService.php';

use App\RepositoryFactory;
use App\RuleService;
use App\Validator;

$config = require __DIR__ . '/../config/config.php';
$format = strtolower((string) ($_GET['format'] ?? 'html'));

$locCheck = Validator::validateLocationId($_GET['location_id'] ?? null);
$wgCheck = Validator::validateWasteGroup($_GET['waste_group'] ?? null, $config['waste_groups']);

if (!$locCheck['ok'] || !$wgCheck['ok']) {
    $err = !$locCheck['ok'] ? $locCheck['error'] : $wgCheck['error'];
    if ($format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $err], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    http_response_code(400);
    echo '<div style="font-family:sans-serif;padding:12px;border:1px solid #e57373;border-radius:8px;color:#b71c1c;">'
        . htmlspecialchars($err['message'], ENT_QUOTES, 'UTF-8') . '</div>';
    exit;
}

try {
    $repo = RepositoryFactory::create($config);
    $service = new RuleService($repo, $config);
    $result = $service->resolveRule($locCheck['value'], $wgCheck['value']);
} catch (\Throwable $e) {
    if ($format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => ['code' => 'DB_ERROR', 'message' => 'Lỗi kết nối CSDL.']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    http_response_code(500);
    echo '<div style="font-family:sans-serif;padding:12px;border:1px solid #e57373;border-radius:8px;">Lỗi kết nối CSDL.</div>';
    exit;
}

if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($result['http_status']);
    echo json_encode($result['ok'] ? ['ok' => true, 'data' => $result['data']] : ['ok' => false, 'error' => $result['error']], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: text/html; charset=utf-8');
if (!$result['ok']) {
    http_response_code($result['http_status']);
    echo '<div style="font-family:sans-serif;padding:12px;border:1px solid #ccc;border-radius:8px;">'
        . htmlspecialchars($result['error']['message'], ENT_QUOTES, 'UTF-8') . '</div>';
    exit;
}

$d = $result['data'];
$locName = htmlspecialchars($d['location']['name'], ENT_QUOTES, 'UTF-8');
$wgName = htmlspecialchars($d['waste_group']['name'], ENT_QUOTES, 'UTF-8');
$binName = $d['bin'] ? htmlspecialchars($d['bin']['name'], ENT_QUOTES, 'UTF-8') : 'Chưa có thùng quy định';
$binStatus = $d['bin'] ? htmlspecialchars($d['bin']['status_label'], ENT_QUOTES, 'UTF-8') : '';
$instruction = $d['instruction'] ? htmlspecialchars($d['instruction'], ENT_QUOTES, 'UTF-8') : htmlspecialchars((string) $d['message'], ENT_QUOTES, 'UTF-8');
$notes = $d['notes'] ? htmlspecialchars($d['notes'], ENT_QUOTES, 'UTF-8') : '';
$warn = ($d['has_rule'] && !empty($d['message'])) ? htmlspecialchars($d['message'], ENT_QUOTES, 'UTF-8') : '';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Thẻ hướng dẫn phân loại rác</title>
<style>
  body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: transparent; }
  .guide-card { border: 1px solid #cbd5e1; border-left: 5px solid #0f766e; border-radius: 10px; padding: 14px 16px; background: #fff; color: #0f172a; max-width: 480px; }
  .guide-card h3 { margin: 0 0 8px; font-size: 16px; color: #0f766e; }
  .guide-row { margin: 6px 0; font-size: 14px; line-height: 1.45; }
  .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 14px; background: #e2e8f0; margin-left: 6px; }
  .warn { margin-top: 8px; padding: 8px 10px; background: #fef3c7; border-radius: 6px; font-size: 14px; color: #92400e; }
</style>
</head>
<body>
  <div class="guide-card">
    <h3>Thẻ hướng dẫn phân loại rác</h3>
    <div class="guide-row"><strong>Địa điểm:</strong> <?= $locName ?></div>
    <div class="guide-row"><strong>Loại rác:</strong> <?= $wgName ?></div>
    <div class="guide-row"><strong>Thùng cần bỏ:</strong> <?= $binName ?><?php if ($binStatus !== ''): ?><span class="badge"><?= $binStatus ?></span><?php endif; ?></div>
    <div class="guide-row"><strong>Hướng dẫn:</strong> <?= $instruction ?></div>
    <?php if ($notes !== ''): ?>
      <div class="guide-row"><strong>Ghi chú:</strong> <?= $notes ?></div>
    <?php endif; ?>
    <?php if ($warn !== ''): ?>
      <div class="warn"><?= $warn ?></div>
    <?php endif; ?>
  </div>
</body>
</html>
