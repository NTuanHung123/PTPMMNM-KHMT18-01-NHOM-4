<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Auth.php';

use App\Auth;

$config = require __DIR__ . '/config/config.php';
$store = Auth::store($config);
Auth::startSession();
$currentUser = Auth::user($store);
$csrfToken = Auth::token();
$activePage = 'guide';
$guides = [
    ['code' => 'tai_che', 'image' => '/assets/guide_tai_che.svg', 'name' => 'Tái chế', 'examples' => 'Chai nhựa, lon kim loại, giấy sạch, bìa carton.', 'tip' => 'Đổ hết nước; giữ giấy khô và sạch trước khi bỏ.'],
    ['code' => 'huu_co', 'image' => '/assets/guide_huu_co.svg', 'name' => 'Hữu cơ', 'examples' => 'Thức ăn thừa, vỏ trái cây, bã trà hoặc cà phê.', 'tip' => 'Gạt thức ăn khỏi khay; hạn chế để lẫn túi nilon.'],
    ['code' => 'nguy_hai', 'image' => '/assets/guide_nguy_hai.svg', 'name' => 'Nguy hại', 'examples' => 'Pin, bóng đèn, bình xịt, thiết bị điện tử nhỏ.', 'tip' => 'Không bỏ chung với rác thường; làm theo biển chỉ dẫn tại khu vực.'],
    ['code' => 'rac_con_lai', 'image' => '/assets/guide_con_lai.svg', 'name' => 'Rác còn lại', 'examples' => 'Giấy ăn đã dùng, túi bẩn, hộp xốp.', 'tip' => 'Nếu vật liệu bẩn hoặc khó phân loại, xem quy định ở địa điểm đang đứng.'],
];
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Cẩm nang phân loại · Đúng chỗ</title>
  <link rel="stylesheet" href="/assets/home.css">
</head>
<body class="subpage-body">
  <?php require __DIR__ . '/partials/site_header.php'; ?>
  <main class="subpage-shell">
    <section class="page-heading page-heading-split">
      <div><p class="eyebrow">CẨM NANG NHANH</p><h1>Nhìn món đồ,<br><em>chọn đúng nhóm.</em></h1></div>
      <p>Đây là hướng dẫn tham khảo. Tên thùng và cách bỏ cụ thể có thể khác theo từng khu vực trong trường.</p>
    </section>
    <section class="guide-list" aria-label="Bốn nhóm rác">
      <?php foreach ($guides as $index => $guide): ?>
        <article class="guide-row">
          <span class="guide-number">0<?= $index + 1 ?></span>
          <span class="guide-dot guide-dot-<?= htmlspecialchars($guide['code'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></span>
          <img class="guide-illustration" src="<?= htmlspecialchars($guide['image'], ENT_QUOTES, 'UTF-8') ?>" alt="" width="80" height="64" loading="lazy">
          <div class="guide-main"><h2><?= htmlspecialchars($guide['name'], ENT_QUOTES, 'UTF-8') ?></h2><p><?= htmlspecialchars($guide['examples'], ENT_QUOTES, 'UTF-8') ?></p></div>
          <p class="guide-tip"><?= htmlspecialchars($guide['tip'], ENT_QUOTES, 'UTF-8') ?></p>
        </article>
      <?php endforeach; ?>
    </section>
    <section class="guide-callout">
      <div><p class="eyebrow">CÙNG MỘT MÓN ĐỒ, QUY ƯỚC CÓ THỂ KHÁC</p><h2>Luôn chọn nơi bạn đang đứng.</h2><p>Hệ thống tra hướng dẫn theo khu vực đã chọn, rồi mới chỉ đến thùng phù hợp.</p></div>
      <a class="primary-button" href="/">Thử phân loại <span aria-hidden="true">→</span></a>
    </section>
  </main>
  <?php require __DIR__ . '/partials/site_footer.php'; ?>
</body>
</html>
