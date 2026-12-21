<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Auth.php';

use App\Auth;

$config = require __DIR__ . '/config/config.php';
$store = Auth::store($config);
Auth::startSession();
$currentUser = Auth::user($store);
$csrfToken = Auth::token();
$activePage = 'map';

$locationId = filter_var($_GET['location'] ?? null, FILTER_VALIDATE_INT);
$coordinates = [1 => [505, 175], 2 => [736, 175], 3 => [730, 790]];
$initial = $coordinates[$locationId] ?? [505, 175];
$group = isset($_GET['waste_group']) && is_string($_GET['waste_group']) ? $_GET['waste_group'] : 'tai_che';
if (!isset($config['waste_groups'][$group]) || $group === 'khong_ro') {
    $group = 'tai_che';
}
$groupName = $config['waste_groups'][$group];
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bản đồ khuôn viên · Đúng chỗ</title>
  <link rel="stylesheet" href="/assets/home.css">
  <link rel="stylesheet" href="/assets/campus_map.css">
</head>
<body class="subpage-body">
  <?php require __DIR__ . '/partials/site_header.php'; ?>
  <main class="subpage-shell map-page">
    <section class="page-heading page-heading-split">
      <div><p class="eyebrow">ĐƯỜNG ĐI TRONG KHUÔN VIÊN</p><h1>Tìm thùng<br><em>phù hợp gần bạn.</em></h1></div>
      <p>Chọn nhanh khu vực đứng, chọn nhóm rác, hoặc bấm trực tiếp lên sơ đồ để thay đổi vị trí. Tuyến sẽ tránh thùng đầy và thùng đang bảo trì.</p>
    </section>
    <p class="map-context">Đang xem hướng đi cho <strong><?= htmlspecialchars($groupName, ENT_QUOTES, 'UTF-8') ?></strong>. Bạn có thể đổi nhóm ngay trên bản đồ.</p>
    <div id="campusMapMount" class="map-mount"></div>
    <p class="map-footnote">Sơ đồ và vị trí thùng là dữ liệu mẫu phục vụ bài tập lớn. Hãy làm theo biển chỉ dẫn thực tế tại trường khi có khác biệt.</p>
  </main>
  <?php require __DIR__ . '/partials/site_footer.php'; ?>
  <script src="/assets/campus_map.js"></script>
  <script>
    const campusMap = new CampusRouteWidget(document.getElementById('campusMapMount'), {
      initialX: <?= (int) $initial[0] ?>,
      initialY: <?= (int) $initial[1] ?>,
      initialWasteGroup: <?= json_encode($group, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
      initialWasteLabel: <?= json_encode($groupName, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
    });
    campusMap.updateRoute();
  </script>
</body>
</html>
