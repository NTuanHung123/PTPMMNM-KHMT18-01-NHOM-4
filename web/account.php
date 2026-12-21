<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Auth.php';

use App\Auth;

$config = require __DIR__ . '/config/config.php';
$store = Auth::store($config);
Auth::startSession();
$currentUser = Auth::user($store);
if ($currentUser === null) {
    header('Location: /login.php?next=%2Faccount.php');
    exit;
}

$csrfToken = Auth::token();
$activePage = '';
$roleName = $currentUser['role'] === 'admin' ? 'Quản trị viên' : 'Người dùng';
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tài khoản · Đúng chỗ</title>
  <link rel="stylesheet" href="/assets/home.css">
</head>
<body class="subpage-body">
  <?php require __DIR__ . '/partials/site_header.php'; ?>
  <main class="subpage-shell">
    <section class="page-heading">
      <p class="eyebrow">TÀI KHOẢN CỦA BẠN</p>
      <h1>Xin chào, <?= htmlspecialchars($currentUser['name'], ENT_QUOTES, 'UTF-8') ?></h1>
      <p>Thông tin đăng nhập và quyền sử dụng của bạn.</p>
    </section>
    <?php if (isset($_GET['welcome'])): ?><p class="notice notice-success">Tài khoản đã sẵn sàng. Chúc bạn sử dụng vui vẻ!</p><?php endif; ?>
    <section class="account-panel">
      <div class="account-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($currentUser['name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></div>
      <div><p class="eyebrow">HỌ TÊN</p><strong><?= htmlspecialchars($currentUser['name'], ENT_QUOTES, 'UTF-8') ?></strong></div>
      <div><p class="eyebrow">EMAIL</p><strong><?= htmlspecialchars($currentUser['email'], ENT_QUOTES, 'UTF-8') ?></strong></div>
      <div><p class="eyebrow">VAI TRÒ</p><strong><?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?></strong></div>
    </section>
    <div class="account-actions">
      <a class="primary-button" href="/">Phân loại một món đồ</a>
      <a class="text-link" href="/guide.php">Xem cẩm nang phân loại</a>
      <?php if ($currentUser['role'] === 'admin'): ?><a class="text-link" href="/admin/index.php">Mở trang quản trị</a><?php endif; ?>
    </div>
  </main>
  <?php require __DIR__ . '/partials/site_footer.php'; ?>
</body>
</html>
