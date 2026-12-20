<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Auth.php';

use App\Auth;

$config = require __DIR__ . '/config/config.php';
$store = Auth::store($config);
Auth::startSession();
$currentUser = Auth::user($store);

$next = isset($_GET['next']) && is_string($_GET['next']) ? $_GET['next'] : '/account.php';
if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//')) {
    $next = '/account.php';
}
if ($currentUser !== null) {
    header('Location: ' . (($next === '/admin/index.php' && $currentUser['role'] !== 'admin') ? '/account.php' : $next));
    exit;
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Auth::validToken($_POST['csrf_token'] ?? null)) {
        $error = 'Phiên đăng nhập đã hết hạn. Vui lòng thử lại.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $user = Auth::login($store, $email, $password);
        if ($user === null) {
            $error = 'Email hoặc mật khẩu chưa đúng.';
        } else {
            header('Location: ' . (($next === '/admin/index.php' && $user['role'] !== 'admin') ? '/account.php' : $next));
            exit;
        }
    }
}

$csrfToken = Auth::token();
$activePage = '';
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Đăng nhập · Đúng chỗ</title>
  <link rel="stylesheet" href="/assets/home.css">
</head>
<body class="subpage-body">
  <?php require __DIR__ . '/partials/site_header.php'; ?>
  <main class="auth-page">
    <section class="auth-intro">
      <p class="eyebrow">CHÀO MỪNG BẠN TRỞ LẠI</p>
      <h1>Đăng nhập</h1>
      <p>Tiếp tục đồng hành cùng khuôn viên Đại Nam xanh và gọn gàng hơn.</p>
    </section>
    <form class="auth-card" method="post" action="/login.php?next=<?= rawurlencode($next) ?>">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
      <?php if ($error !== ''): ?><div class="form-alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
      <label for="email">Email</label>
      <input id="email" name="email" type="email" autocomplete="email" required value="<?= htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <label for="password">Mật khẩu</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
      <button class="primary-button" type="submit">Đăng nhập</button>
      <p class="auth-switch">Chưa có tài khoản? <a href="/register.php">Tạo tài khoản miễn phí</a></p>
    </form>
  </main>
  <?php require __DIR__ . '/partials/site_footer.php'; ?>
</body>
</html>
