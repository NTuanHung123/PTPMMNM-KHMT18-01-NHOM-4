<?php
declare(strict_types=1);

session_start();
require_once dirname(__DIR__) . '/config/database.php';

$cfg = app_config();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $pass = (string) ($_POST['password'] ?? '');
    if (hash_equals($cfg['admin_password'], $pass)) {
        $_SESSION['is_admin'] = true;
    } else {
        $loginError = 'Mật khẩu quản trị không đúng.';
    }
}

if (isset($_GET['logout'])) {
    unset($_SESSION['is_admin']);
    header('Location: index.php');
    exit;
}

$isAdmin = !empty($_SESSION['is_admin']);
$tab = $_GET['tab'] ?? 'bins';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($isAdmin) {
    $pdo = get_pdo();
    $locations = $pdo->query('SELECT * FROM locations ORDER BY id ASC')->fetchAll();
    $wasteTypes = $pdo->query('SELECT * FROM waste_types ORDER BY id ASC')->fetchAll();
    $roadNodes = $pdo->query('SELECT * FROM road_nodes ORDER BY code ASC')->fetchAll();
    $roadEdges = $pdo->query('SELECT * FROM road_edges ORDER BY id ASC')->fetchAll();
    $bins = $pdo->query(
        'SELECT b.*, l.name AS location_name, wt.name_vi AS waste_name_vi
         FROM trash_bins b
         INNER JOIN locations l ON l.id = b.location_id
         INNER JOIN waste_types wt ON wt.id = b.primary_waste_type_id
         ORDER BY l.id ASC, b.id ASC'
    )->fetchAll();
    $rules = $pdo->query(
        'SELECT r.*, l.name AS location_name, wt.name_vi AS waste_name_vi, b.bin_name
         FROM classification_rules r
         INNER JOIN locations l ON l.id = r.location_id
         INNER JOIN waste_types wt ON wt.id = r.waste_type_id
         INNER JOIN trash_bins b ON b.id = r.trash_bin_id
         ORDER BY l.id ASC, wt.id ASC'
    )->fetchAll();
    $logs = $pdo->query(
        'SELECT g.*, l.name AS location_name, b.bin_name
         FROM recognition_logs g
         INNER JOIN locations l ON l.id = g.location_id
         LEFT JOIN trash_bins b ON b.id = g.matched_bin_id
         ORDER BY g.id DESC LIMIT 50'
    )->fetchAll();
    $feedbacks = $pdo->query(
        'SELECT f.*, l.name AS location_name
         FROM feedback_reports f
         INNER JOIN locations l ON l.id = f.location_id
         ORDER BY f.id DESC LIMIT 50'
    )->fetchAll();
}
?><!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Quản trị hệ thống phân loại rác</title>
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    .admin-wrap { max-width: 1280px; margin: 20px auto; padding: 0 16px; }
    .tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
    .tab-link { padding: 8px 14px; border-radius: 8px; background: #fff; border: 1px solid var(--border); text-decoration: none; color: var(--text); font-weight: 600; font-size: 0.9rem; }
    .tab-link.active { background: var(--primary); color: #fff; border-color: var(--primary); }
    table { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
    th, td { padding: 8px 10px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: middle; }
    th { background: #f8fafc; font-weight: 700; }
    .inline-form { display: inline-flex; gap: 4px; align-items: center; }
    .grid-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 8px; margin-bottom: 14px; }
    .flash { padding: 10px 14px; border-radius: 8px; background: #dcfce7; color: #166534; margin-bottom: 12px; }
    .status-active { color: #15803d; font-weight: 700; }
    .status-full { color: #b91c1c; font-weight: 700; }
    .status-maintenance { color: #b45309; font-weight: 700; }
  </style>
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <span class="brand-badge">ADMIN</span>
        <div>
          <h1>Quản trị Khu vực, Thùng rác &amp; Bản đồ đường đi</h1>
          <p>Trường Đại học Đại Nam</p>
        </div>
      </div>
      <div class="topbar-actions">
        <a href="../index.php" class="btn btn-outline">Về trang người dùng</a>
        <?php if ($isAdmin): ?>
          <a href="?logout=1" class="btn btn-outline">Đăng xuất</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <div class="admin-wrap">
    <?php if (!$isAdmin): ?>
      <div class="card" style="max-width: 420px; margin: 40px auto;">
        <h2>Đăng nhập quản trị</h2>
        <?php if (!empty($loginError)): ?>
          <div class="alert alert-danger"><?= htmlspecialchars($loginError) ?></div>
        <?php endif; ?>
        <form method="post">
          <input type="hidden" name="action" value="login">
          <label class="field-label" for="adminPass">Mật khẩu quản trị</label>
          <input type="password" id="adminPass" name="password" class="text-input" required autofocus>
          <div class="btn-row"><button type="submit" class="btn btn-primary">Đăng nhập</button></div>
        </form>
      </div>
    <?php else: ?>
      <?php if ($flash): ?><div class="flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

      <div class="tabs">
        <a class="tab-link <?= $tab === 'bins' ? 'active' : '' ?>" href="?tab=bins">Thùng rác (<?= count($bins) ?>)</a>
        <a class="tab-link <?= $tab === 'locations' ? 'active' : '' ?>" href="?tab=locations">Khu vực (<?= count($locations) ?>)</a>
        <a class="tab-link <?= $tab === 'roads' ? 'active' : '' ?>" href="?tab=roads">Đồ thị đường đi (<?= count($roadEdges) ?>)</a>
        <a class="tab-link <?= $tab === 'rules' ? 'active' : '' ?>" href="?tab=rules">Hướng dẫn phân loại (<?= count($rules) ?>)</a>
        <a class="tab-link <?= $tab === 'logs' ? 'active' : '' ?>" href="?tab=logs">Lịch sử &amp; Phản hồi</a>
      </div>

      <?php if ($tab === 'bins'): ?>
        <div class="card">
          <h2>Thêm thùng rác mới</h2>
          <form method="post" action="actions.php" class="grid-form">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="add_bin">
            <input name="bin_code" class="text-input" placeholder="Mã thùng (vd: BIN-QT-TEST)" required>
            <input name="bin_name" class="text-input" placeholder="Tên thùng hiển thị" required>
            <select name="location_id" class="select-input" required>
              <?php foreach ($locations as $l): ?><option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option><?php endforeach; ?>
            </select>
            <select name="primary_waste_type_id" class="select-input" required>
              <?php foreach ($wasteTypes as $wt): ?><option value="<?= $wt['id'] ?>"><?= htmlspecialchars($wt['name_vi']) ?></option><?php endforeach; ?>
            </select>
            <select name="bin_color" class="select-input">
              <?php foreach (['xanh_duong','xanh_la','nau','do','vang','xam','cam','trang'] as $c): ?><option value="<?= $c ?>"><?= $c ?></option><?php endforeach; ?>
            </select>
            <input name="pixel_x" type="number" step="0.1" class="text-input" placeholder="Tọa độ X (0..715)" required>
            <input name="pixel_y" type="number" step="0.1" class="text-input" placeholder="Tọa độ Y (0..429)" required>
            <select name="nearest_road_node" class="select-input">
              <?php foreach ($roadNodes as $rn): ?><option value="<?= htmlspecialchars($rn['code']) ?>"><?= htmlspecialchars($rn['code']) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Thêm thùng</button>
          </form>

          <table>
            <thead><tr><th>Mã</th><th>Tên thùng</th><th>Khu vực</th><th>Nhóm rác</th><th>Trạng thái</th><th>Cập nhật</th></tr></thead>
            <tbody>
              <?php foreach ($bins as $b): ?>
              <tr>
                <td><?= htmlspecialchars($b['bin_code']) ?></td>
                <td><?= htmlspecialchars($b['bin_name']) ?></td>
                <td><?= htmlspecialchars($b['location_name']) ?></td>
                <td><?= htmlspecialchars($b['waste_name_vi']) ?></td>
                <td class="status-<?= htmlspecialchars($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></td>
                <td>
                  <form method="post" action="actions.php" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="set_bin_status">
                    <input type="hidden" name="bin_id" value="<?= $b['id'] ?>">
                    <select name="status" class="select-input" style="width:auto;padding:4px 6px;">
                      <?php foreach (['active','full','maintenance'] as $st): ?>
                        <option value="<?= $st ?>" <?= $b['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-secondary" style="padding:4px 8px;">Lưu</button>
                  </form>
                  <form method="post" action="actions.php" class="inline-form" onsubmit="return confirm('Xóa thùng này?');">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="delete_bin">
                    <input type="hidden" name="bin_id" value="<?= $b['id'] ?>">
                    <button type="submit" class="btn btn-secondary" style="padding:4px 8px;">Xóa</button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($tab === 'locations'): ?>
        <div class="card">
          <h2>Danh sách khu vực</h2>
          <form method="post" action="actions.php" class="grid-form">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="add_location">
            <input name="code" class="text-input" placeholder="Mã khu vực (VD: THU_VIEN)" required>
            <input name="name" class="text-input" placeholder="Tên khu vực" required>
            <select name="zone_group" class="select-input">
              <?php foreach (['hoc_tap','hanh_chinh','sinh_hoat','ky_tuc_xa','thuc_hanh','the_thao','giao_thong'] as $zg): ?><option value="<?= $zg ?>"><?= $zg ?></option><?php endforeach; ?>
            </select>
            <input name="pixel_x" type="number" step="0.1" class="text-input" placeholder="X (0..715)" required>
            <input name="pixel_y" type="number" step="0.1" class="text-input" placeholder="Y (0..429)" required>
            <select name="nearest_road_node" class="select-input">
              <?php foreach ($roadNodes as $rn): ?><option value="<?= htmlspecialchars($rn['code']) ?>"><?= htmlspecialchars($rn['code']) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Thêm khu vực</button>
          </form>
          <table>
            <thead><tr><th>Mã</th><th>Tên khu vực</th><th>Tọa độ (X,Y)</th><th>Nút đường</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
            <tbody>
              <?php foreach ($locations as $l): ?>
              <tr>
                <td><?= htmlspecialchars($l['code']) ?></td>
                <td><?= htmlspecialchars($l['name']) ?></td>
                <td><?= $l['pixel_x'] ?>, <?= $l['pixel_y'] ?></td>
                <td><?= htmlspecialchars($l['nearest_road_node']) ?></td>
                <td><?= $l['is_active'] ? 'Hoạt động' : 'Tạm khóa' ?></td>
                <td>
                  <form method="post" action="actions.php" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="toggle_location">
                    <input type="hidden" name="location_id" value="<?= $l['id'] ?>">
                    <button type="submit" class="btn btn-secondary" style="padding:4px 8px;"><?= $l['is_active'] ? 'Khóa' : 'Mở' ?></button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($tab === 'roads'): ?>
        <div class="card">
          <h2>Quản lý tuyến đường (Kiểm thử chặn đường)</h2>
          <table>
            <thead><tr><th>Từ nút</th><th>Đến nút</th><th>Tên tuyến đường</th><th>Khoảng cách</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
            <tbody>
              <?php foreach ($roadEdges as $e): ?>
              <tr>
                <td><?= htmlspecialchars($e['from_node_code']) ?></td>
                <td><?= htmlspecialchars($e['to_node_code']) ?></td>
                <td><?= htmlspecialchars((string) $e['street_name']) ?></td>
                <td><?= $e['distance_meters'] ?> m</td>
                <td><?= $e['is_blocked'] ? '<span class="status-full">Đang bị chặn</span>' : '<span class="status-active">Thông suốt</span>' ?></td>
                <td>
                  <form method="post" action="actions.php" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="toggle_edge">
                    <input type="hidden" name="edge_id" value="<?= $e['id'] ?>">
                    <button type="submit" class="btn btn-secondary" style="padding:4px 8px;"><?= $e['is_blocked'] ? 'Mở đường' : 'Chặn đường' ?></button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($tab === 'rules'): ?>
        <div class="card">
          <h2>Chỉnh sửa hướng dẫn phân loại</h2>
          <table>
            <thead><tr><th>Khu vực</th><th>Nhóm rác</th><th>Thùng đích</th><th>Hướng dẫn</th></tr></thead>
            <tbody>
              <?php foreach ($rules as $r): ?>
              <tr>
                <td><?= htmlspecialchars($r['location_name']) ?></td>
                <td><?= htmlspecialchars($r['waste_name_vi']) ?></td>
                <td><?= htmlspecialchars($r['bin_name']) ?></td>
                <td>
                  <form method="post" action="actions.php" class="inline-form" style="width:100%;">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="update_rule">
                    <input type="hidden" name="rule_id" value="<?= $r['id'] ?>">
                    <input type="text" name="instruction_note" class="text-input" value="<?= htmlspecialchars($r['instruction_note']) ?>">
                    <button type="submit" class="btn btn-secondary" style="padding:6px 10px;">Lưu</button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

      <?php else: ?>
        <div class="card" style="margin-bottom:14px;">
          <h2>Phản hồi từ người dùng</h2>
          <table>
            <thead><tr><th>Thời gian</th><th>Khu vực</th><th>Nhóm rác</th><th>Nội dung</th><th>Trạng thái</th><th>Xử lý</th></tr></thead>
            <tbody>
              <?php foreach ($feedbacks as $fb): ?>
              <tr>
                <td><?= htmlspecialchars($fb['created_at']) ?></td>
                <td><?= htmlspecialchars($fb['location_name']) ?></td>
                <td><?= htmlspecialchars($fb['waste_type_code']) ?></td>
                <td><?= htmlspecialchars($fb['comment']) ?></td>
                <td><?= htmlspecialchars($fb['status']) ?></td>
                <td>
                  <form method="post" action="actions.php" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="resolve_feedback">
                    <input type="hidden" name="feedback_id" value="<?= $fb['id'] ?>">
                    <button type="submit" class="btn btn-secondary" style="padding:4px 8px;">Đánh dấu đã xử lý</button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="card">
          <h2>50 lượt nhận diện gần nhất</h2>
          <table>
            <thead><tr><th>Thời gian</th><th>Khu vực</th><th>AI dự đoán</th><th>Tin cậy</th><th>Xác nhận tay</th><th>Thùng đích</th><th>Trạng thái</th></tr></thead>
            <tbody>
              <?php foreach ($logs as $lg): ?>
              <tr>
                <td><?= htmlspecialchars($lg['created_at']) ?></td>
                <td><?= htmlspecialchars($lg['location_name']) ?></td>
                <td><?= htmlspecialchars((string) $lg['predicted_waste_code']) ?></td>
                <td><?= $lg['confidence'] !== null ? round(((float) $lg['confidence']) * 100) . '%' : '-' ?></td>
                <td><?= htmlspecialchars((string) ($lg['confirmed_waste_code'] ?? '-')) ?></td>
                <td><?= htmlspecialchars((string) ($lg['bin_name'] ?? '-')) ?></td>
                <td><?= htmlspecialchars($lg['status']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</body>
</html>
