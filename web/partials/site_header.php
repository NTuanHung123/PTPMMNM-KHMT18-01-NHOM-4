<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
$activePage = $activePage ?? '';
$csrfToken = $csrfToken ?? '';
?>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="/" aria-label="Phân loại rác Đại học Đại Nam, trang chủ">
      <span class="brand-mark" aria-hidden="true">♻</span>
      <span>Đúng chỗ<small>ĐẠI HỌC ĐẠI NAM</small></span>
    </a>
    <nav class="nav-links" aria-label="Điều hướng chính">
      <a class="<?= $activePage === 'guide' ? 'is-active' : '' ?>" href="/guide.php">Cẩm nang</a>
      <a class="<?= $activePage === 'map' ? 'is-active' : '' ?>" href="/map.php">Bản đồ</a>
      <a class="<?= $activePage === 'about' ? 'is-active' : '' ?>" href="/about.php">Về dự án</a>
      <?php if (is_array($currentUser ?? null)): ?>
        <a class="nav-account" href="/account.php"><?= h($currentUser['name']) ?></a>
        <?php if (($currentUser['role'] ?? '') === 'admin'): ?>
          <a href="/admin/index.php">Quản trị</a>
        <?php endif; ?>
        <form class="nav-logout" action="/logout.php" method="post">
          <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
          <button type="submit">Đăng xuất</button>
        </form>
      <?php else: ?>
        <a class="nav-login" href="/login.php">Đăng nhập</a>
        <a class="nav-cta" href="/register.php">Tạo tài khoản</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
