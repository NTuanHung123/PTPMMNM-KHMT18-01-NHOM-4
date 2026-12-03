<?php
declare(strict_types=1);

session_start();
require_once dirname(__DIR__) . '/config/database.php';

if (empty($_SESSION['is_admin']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    exit('Forbidden');
}

if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
    http_response_code(400);
    exit('Invalid CSRF token');
}

$pdo = get_pdo();
$cfg = app_config();
$action = $_POST['action'] ?? '';
$redirectTab = 'bins';

try {
    if ($action === 'add_bin') {
        $px = (float) $_POST['pixel_x'];
        $py = (float) $_POST['pixel_y'];
        $wtId = (int) $_POST['primary_waste_type_id'];
        $wtStmt = $pdo->prepare('SELECT name_vi FROM waste_types WHERE id = ?');
        $wtStmt->execute([$wtId]);
        $comp = $wtStmt->fetchColumn() ?: 'Rác thải';

        $stmt = $pdo->prepare(
            'INSERT INTO trash_bins (bin_code, location_id, bin_name, bin_color, compartment_type, primary_waste_type_id, pixel_x, pixel_y, leaflet_lat, leaflet_lng, nearest_road_node)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim((string) $_POST['bin_code']),
            (int) $_POST['location_id'],
            trim((string) $_POST['bin_name']),
            (string) $_POST['bin_color'],
            $comp,
            $wtId,
            $px,
            $py,
            $cfg['map_height'] - $py,
            $px,
            (string) $_POST['nearest_road_node'],
        ]);
        $_SESSION['flash'] = 'Đã thêm thùng rác mới.';
        $redirectTab = 'bins';
    } elseif ($action === 'set_bin_status') {
        $status = (string) $_POST['status'];
        if (in_array($status, ['active', 'full', 'maintenance'], true)) {
            $stmt = $pdo->prepare('UPDATE trash_bins SET status = ? WHERE id = ?');
            $stmt->execute([$status, (int) $_POST['bin_id']]);
            $_SESSION['flash'] = 'Đã cập nhật trạng thái thùng rác.';
        }
        $redirectTab = 'bins';
    } elseif ($action === 'delete_bin') {
        $stmt = $pdo->prepare('DELETE FROM trash_bins WHERE id = ?');
        $stmt->execute([(int) $_POST['bin_id']]);
        $_SESSION['flash'] = 'Đã xóa thùng rác.';
        $redirectTab = 'bins';
    } elseif ($action === 'add_location') {
        $px = (float) $_POST['pixel_x'];
        $py = (float) $_POST['pixel_y'];
        $stmt = $pdo->prepare(
            'INSERT INTO locations (code, name, zone_group, policy_profile, pixel_x, pixel_y, leaflet_lat, leaflet_lng, nearest_road_node)
             VALUES (?, ?, ?, "tuy_chinh", ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            strtoupper(trim((string) $_POST['code'])),
            trim((string) $_POST['name']),
            (string) $_POST['zone_group'],
            $px,
            $py,
            $cfg['map_height'] - $py,
            $px,
            (string) $_POST['nearest_road_node'],
        ]);
        $_SESSION['flash'] = 'Đã thêm khu vực mới.';
        $redirectTab = 'locations';
    } elseif ($action === 'toggle_location') {
        $stmt = $pdo->prepare('UPDATE locations SET is_active = 1 - is_active WHERE id = ?');
        $stmt->execute([(int) $_POST['location_id']]);
        $_SESSION['flash'] = 'Đã cập nhật trạng thái khu vực.';
        $redirectTab = 'locations';
    } elseif ($action === 'toggle_edge') {
        $stmt = $pdo->prepare('UPDATE road_edges SET is_blocked = 1 - is_blocked WHERE id = ?');
        $stmt->execute([(int) $_POST['edge_id']]);
        $_SESSION['flash'] = 'Đã cập nhật trạng thái đoạn đường.';
        $redirectTab = 'roads';
    } elseif ($action === 'update_rule') {
        $stmt = $pdo->prepare('UPDATE classification_rules SET instruction_note = ? WHERE id = ?');
        $stmt->execute([trim((string) $_POST['instruction_note']), (int) $_POST['rule_id']]);
        $_SESSION['flash'] = 'Đã lưu hướng dẫn phân loại.';
        $redirectTab = 'rules';
    } elseif ($action === 'resolve_feedback') {
        $stmt = $pdo->prepare('UPDATE feedback_reports SET status = "resolved" WHERE id = ?');
        $stmt->execute([(int) $_POST['feedback_id']]);
        $_SESSION['flash'] = 'Đã đánh dấu phản hồi là đã xử lý.';
        $redirectTab = 'logs';
    }
} catch (Throwable $e) {
    $_SESSION['flash'] = 'Lỗi: ' . $e->getMessage();
}

header('Location: index.php?tab=' . urlencode($redirectTab));
exit;
