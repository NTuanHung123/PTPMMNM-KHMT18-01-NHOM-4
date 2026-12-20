<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Auth.php';

use App\Auth;

$config = require __DIR__ . '/config/config.php';
$store = Auth::store($config);
Auth::startSession();
$currentUser = Auth::user($store);
if ($currentUser !== null) {
    header('Location: /account.php');
    exit;
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    if (!Auth::validToken($_POST['csrf_token'] ?? null)) {
        $error = 'Phiên đăng ký đã hết hạn. Vui lòng thử lại.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $error = 'Tên hiển thị cần có từ 2 đến 120 ký tự.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Vui lòng nhập email hợp lệ.';
    } elseif (strlen($password) < 8) {
        $error = 'Mật khẩu cần có ít nhất 8 ký tự.';
    } elseif ($password !== $passwordConfirm) {
        $error = 'Hai lần nhập mật khẩu chưa trùng nhau.';
    } else {
        try {
            $store->register($name, $email, $password);
            $user = Auth::login($store, $email, $password);
            header('Location: /account.php?welcome=1');
            exit;
        } catch (\RuntimeException $exception) {
            $error = $exception->getMessage() === 'EMAIL_EXISTS'
                ? 'Tài khoản này đã được đăng ký. Hãy đăng nhập hoặc dùng email khác.'
                : 'Chưa tạo được tài khoản. Vui lòng thử lại.';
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
  <title>Tạo tài khoản · Đúng chỗ</title>
  <link rel="stylesheet" href="/assets/home.css">
</head>
<body class="subpage-body">
  <?php require __DIR__ . '/partials/site_header.php'; ?>
  <main class="auth-page">
    <section class="auth-intro">
      <p class="eyebrow">CÙNG GIỮ TRƯỜNG MÌNH SẠCH ĐẸP</p>
      <h1>Tạo tài khoản</h1>
      <p>Tài khoản giúp bạn đăng nhập; vai trò người dùng được gán tự động. Chỉ quản trị viên mới có quyền sửa hướng dẫn.</p>
    </section>
    <form class="auth-card" method="post" action="/register.php">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
      <?php if ($error !== ''): ?><div class="form-alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
      <label for="name">Tên hiển thị</label>
      <input id="name" name="name" type="text" autocomplete="name" maxlength="120" required value="<?= htmlspecialchars((string) ($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <label for="email">Email</label>
      <input id="email" name="email" type="email" autocomplete="email" maxlength="190" required value="<?= htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <label for="password">Mật khẩu</label>
      <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
      <label for="password_confirm">Nhập lại mật khẩu</label>
      <input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" minlength="8" required>
      <button class="primary-button" type="submit">Tạo tài khoản</button>
      <p class="auth-switch">Đã có tài khoản? <a href="/login.php">Đăng nhập</a></p>
    </form>
  </main>
  <?php require __DIR__ . '/partials/site_footer.php'; ?>
</body>
</html>
