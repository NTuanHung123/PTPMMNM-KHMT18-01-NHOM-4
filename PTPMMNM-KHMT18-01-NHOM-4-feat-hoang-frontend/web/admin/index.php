<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/RuleRepositoryInterface.php';
require_once __DIR__ . '/../src/MysqlRuleRepository.php';
require_once __DIR__ . '/../src/JsonRuleRepository.php';
require_once __DIR__ . '/../src/RepositoryFactory.php';
require_once __DIR__ . '/../src/RuleService.php';

use App\RepositoryFactory;
use App\RuleService;

$config = require __DIR__ . '/../config/config.php';
$flash = null;
$error = null;

if (isset($_GET['logout'])) {
    unset($_SESSION['admin_logged_in']);
    header('Location: index.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['admin_password'])) {
    if (hash_equals($config['admin']['password'], (string) $_POST['admin_password'])) {
        $_SESSION['admin_logged_in'] = true;
        header('Location: index.php');
        exit;
    }
    $error = 'Mật khẩu quản trị không đúng.';
}

$isLoggedIn = !empty($_SESSION['admin_logged_in']);

if ($isLoggedIn):
    try {
        $repo = RepositoryFactory::create($config);
        $service = new RuleService($repo, $config);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action'])) {
            $action = (string) $_POST['action'];
            if ($action === 'save_location') {
                $code = strtoupper(trim((string) ($_POST['loc_code'] ?? '')));
                $name = trim((string) ($_POST['loc_name'] ?? ''));
                $desc = trim((string) ($_POST['loc_desc'] ?? '')) ?: null;
                if ($code !== '' && $name !== '') {
                    $repo->upsertLocation($code, $name, $desc);
                    $flash = 'Đã lưu địa điểm.';
                } else {
                    $error = 'Mã và tên địa điểm không được để trống.';
                }
            } elseif ($action === 'save_bin') {
                $code = strtoupper(trim((string) ($_POST['bin_code'] ?? '')));
                $name = trim((string) ($_POST['bin_name'] ?? ''));
                $locId = (int) ($_POST['bin_location_id'] ?? 0);
                $status = (string) ($_POST['bin_status'] ?? 'active');
                $note = trim((string) ($_POST['bin_note'] ?? '')) ?: null;
                if ($code !== '' && $name !== '' && $locId > 0 && array_key_exists($status, $config['bin_statuses'])) {
                    $repo->upsertBin($code, $name, $locId, $status, $note);
                    $flash = 'Đã lưu thùng rác.';
                } else {
                    $error = 'Vui lòng điền đủ thông tin thùng rác hợp lệ.';
                }
            } elseif ($action === 'save_rule') {
                $locId = (int) ($_POST['rule_location_id'] ?? 0);
                $wg = (string) ($_POST['rule_waste_group'] ?? '');
                $binId = (int) ($_POST['rule_bin_id'] ?? 0);
                $inst = trim((string) ($_POST['rule_instruction'] ?? ''));
                $notes = trim((string) ($_POST['rule_notes'] ?? '')) ?: null;
                if ($locId > 0 && $binId > 0 && $inst !== '' && array_key_exists($wg, $config['waste_groups']) && $wg !== 'khong_ro') {
                    $repo->upsertRule($locId, $wg, $binId, $inst, $notes);
                    $flash = 'Đã lưu quy tắc phân loại.';
                } else {
                    $error = 'Vui lòng chọn địa điểm, nhóm rác, thùng và nhập hướng dẫn.';
                }
            } elseif ($action === 'delete_rule') {
                $ruleId = (int) ($_POST['rule_id'] ?? 0);
                if ($ruleId > 0) {
                    $repo->deleteRule($ruleId);
                    $flash = 'Đã xóa quy tắc.';
                }
            } elseif ($action === 'update_feedback_status') {
                $fbId = (int) ($_POST['feedback_id'] ?? 0);
                $status = (string) ($_POST['fb_status'] ?? 'reviewed');
                if ($fbId > 0 && in_array($status, ['new', 'reviewed', 'resolved'], true)) {
                    $repo->updateFeedbackStatus($fbId, $status);
                    $flash = 'Đã cập nhật trạng thái góp ý.';
                }
            }
        }

        $locations = $repo->getAllLocations();
        $bins = $repo->listBins();
        $rules = $repo->listRules();
        $feedbacks = $repo->listFeedbacks();
    } catch (\Throwable $e) {
        $error = 'Lỗi kết nối CSDL: ' . $e->getMessage();
        $locations = $bins = $rules = $feedbacks = [];
    }
endif;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Quản trị quy tắc phân loại rác — ĐH Đại Nam</title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; margin: 0; background: #f8fafc; color: #0f172a; }
    .wrap { max-width: 1120px; margin: 0 auto; padding: 20px 16px 48px; }
    header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px; }
    .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 20px; }
    h1, h2 { margin-top: 0; }
    .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
    label { display: block; font-size: 13px; font-weight: 600; margin: 10px 0 4px; }
    input, select, textarea { width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font: inherit; }
    button { margin-top: 12px; padding: 9px 14px; border: 0; border-radius: 6px; background: #0f766e; color: #fff; font-weight: 600; cursor: pointer; }
    button.danger { background: #b91c1c; margin-top: 0; padding: 5px 10px; font-size: 12px; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    .alert { padding: 10px 14px; border-radius: 8px; margin-bottom: 16px; }
    .alert.ok { background: #dcfce7; color: #166534; }
    .alert.err { background: #fee2e2; color: #991b1b; }
    .alert.warn { background: #fef3c7; color: #92400e; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; background: #e2e8f0; }
  </style>
</head>
<body>
<div class="wrap">
  <header>
    <h1>Quản trị quy tắc phân loại rác</h1>
    <?php if ($isLoggedIn): ?>
      <a href="?logout=1">Đăng xuất</a>
    <?php endif; ?>
  </header>

  <?php if ($flash): ?><div class="alert ok"><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

  <?php if (!$isLoggedIn): ?>
    <div class="card" style="max-width:380px;">
      <h2>Đăng nhập quản trị</h2>
      <form method="post">
        <label for="admin_password">Mật khẩu quản trị</label>
        <input id="admin_password" type="password" name="admin_password" required>
        <button type="submit">Đăng nhập</button>
      </form>
    </div>
  <?php else: ?>
    <div class="card">
      <h2>Cảnh báo thiếu hướng dẫn theo địa điểm</h2>
      <?php foreach ($locations as $loc):
          $missing = $service->getMissingWasteGroupsForLocation((int) $loc['id']);
      ?>
        <div style="margin-bottom:8px;">
          <strong><?= htmlspecialchars($loc['name'], ENT_QUOTES, 'UTF-8') ?>:</strong>
          <?php if (empty($missing)): ?>
            <span class="badge">Đã đủ cả 4 nhóm rác</span>
          <?php else: ?>
            <span class="alert warn" style="display:inline-block;padding:3px 8px;margin:0;">
              Chưa có hướng dẫn cho: <?= htmlspecialchars(implode(', ', array_column($missing, 'name')), ENT_QUOTES, 'UTF-8') ?>
            </span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="grid">
      <div class="card">
        <h2>Thêm / Cập nhật Địa điểm</h2>
        <form method="post">
          <input type="hidden" name="action" value="save_location">
          <label for="loc_code">Mã địa điểm (VD: TOA_B)</label>
          <input id="loc_code" name="loc_code" required>
          <label for="loc_name">Tên địa điểm</label>
          <input id="loc_name" name="loc_name" required>
          <label for="loc_desc">Mô tả</label>
          <input id="loc_desc" name="loc_desc">
          <button type="submit">Lưu địa điểm</button>
        </form>
      </div>

      <div class="card">
        <h2>Thêm / Cập nhật Thùng rác</h2>
        <form method="post">
          <input type="hidden" name="action" value="save_bin">
          <label for="bin_code">Mã thùng (VD: BIN_B_NHUA)</label>
          <input id="bin_code" name="bin_code" required>
          <label for="bin_name">Tên thùng hiển thị</label>
          <input id="bin_name" name="bin_name" required>
          <label for="bin_location_id">Thuộc địa điểm</label>
          <select id="bin_location_id" name="bin_location_id" required>
            <?php foreach ($locations as $loc): ?>
              <option value="<?= (int) $loc['id'] ?>"><?= htmlspecialchars($loc['name'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
          <label for="bin_status">Trạng thái thùng</label>
          <select id="bin_status" name="bin_status">
            <?php foreach ($config['bin_statuses'] as $stCode => $stName): ?>
              <option value="<?= htmlspecialchars($stCode, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($stName, ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
          <label for="bin_note">Ghi chú vị trí thùng</label>
          <input id="bin_note" name="bin_note">
          <button type="submit">Lưu thùng rác</button>
        </form>
      </div>

      <div class="card">
        <h2>Thêm / Sửa Quy tắc phân loại</h2>
        <form method="post">
          <input type="hidden" name="action" value="save_rule">
          <label for="rule_location_id">Địa điểm</label>
          <select id="rule_location_id" name="rule_location_id" required>
            <?php foreach ($locations as $loc): ?>
              <option value="<?= (int) $loc['id'] ?>"><?= htmlspecialchars($loc['name'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
          <label for="rule_waste_group">Nhóm rác</label>
          <select id="rule_waste_group" name="rule_waste_group" required>
            <?php foreach ($config['waste_groups'] as $wgCode => $wgName): if ($wgCode === 'khong_ro') continue; ?>
              <option value="<?= htmlspecialchars($wgCode, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($wgName, ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
          <label for="rule_bin_id">Thùng cần bỏ</label>
          <select id="rule_bin_id" name="rule_bin_id" required>
            <?php foreach ($bins as $bin): ?>
              <option value="<?= (int) $bin['id'] ?>"><?= htmlspecialchars($bin['location_name'] . ' — ' . $bin['name'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
          <label for="rule_instruction">Hướng dẫn xử lý</label>
          <textarea id="rule_instruction" name="rule_instruction" rows="2" required></textarea>
          <label for="rule_notes">Chú thích thêm</label>
          <input id="rule_notes" name="rule_notes">
          <button type="submit">Lưu quy tắc</button>
        </form>
      </div>
    </div>

    <div class="card">
      <h2>Bảng quy tắc hiện tại</h2>
      <table>
        <thead>
          <tr><th>Địa điểm</th><th>Nhóm rác</th><th>Thùng đích</th><th>Trạng thái</th><th>Hướng dẫn &amp; Chú thích</th><th>Thao tác</th></tr>
        </thead>
        <tbody>
          <?php foreach ($rules as $r): ?>
            <tr>
              <td><?= htmlspecialchars($r['location_name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($r['waste_group_name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($r['bin_name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="badge"><?= htmlspecialchars($config['bin_statuses'][$r['bin_status']] ?? $r['bin_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
              <td>
                <?= htmlspecialchars($r['instruction'], ENT_QUOTES, 'UTF-8') ?>
                <?php if (!empty($r['notes'])): ?>
                  <br><small>Chú thích: <?= htmlspecialchars($r['notes'], ENT_QUOTES, 'UTF-8') ?></small>
                <?php endif; ?>
              </td>
              <td>
                <form method="post" onsubmit="return confirm('Xóa quy tắc này?');">
                  <input type="hidden" name="action" value="delete_rule">
                  <input type="hidden" name="rule_id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" class="danger">Xóa</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h2>Góp ý / Báo sai từ người dùng</h2>
      <table>
        <thead>
          <tr><th>Thời gian</th><th>Địa điểm</th><th>Loại rác</th><th>Nội dung góp ý</th><th>Trạng thái</th></tr>
        </thead>
        <tbody>
          <?php foreach ($feedbacks as $fb): ?>
            <tr>
              <td><?= htmlspecialchars((string) $fb['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($fb['location_name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string) ($fb['waste_group_name'] ?? $fb['waste_group_code']), ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($fb['message'], ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <form method="post" style="display:flex;gap:6px;align-items:center;">
                  <input type="hidden" name="action" value="update_feedback_status">
                  <input type="hidden" name="feedback_id" value="<?= (int) $fb['id'] ?>">
                  <select name="fb_status" style="width:auto;">
                    <?php foreach (['new' => 'Mới', 'reviewed' => 'Đã xem', 'resolved' => 'Đã xử lý'] as $k => $v): ?>
                      <option value="<?= $k ?>" <?= $fb['status'] === $k ? 'selected' : '' ?>><?= $v ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" style="margin-top:0;padding:5px 10px;font-size:12px;">Lưu</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
