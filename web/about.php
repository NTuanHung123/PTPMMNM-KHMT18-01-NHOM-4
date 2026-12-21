<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Auth.php';

use App\Auth;

$config = require __DIR__ . '/config/config.php';
$store = Auth::store($config);
Auth::startSession();
$currentUser = Auth::user($store);
$csrfToken = Auth::token();
$activePage = 'about';
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Về dự án · Đúng chỗ</title>
  <link rel="stylesheet" href="/assets/home.css">
</head>
<body class="subpage-body">
  <?php require __DIR__ . '/partials/site_header.php'; ?>
  <main class="subpage-shell">
    <section class="page-heading page-heading-split">
      <div><p class="eyebrow">BÀI TẬP LỚN · FIT4111</p><h1>Thói quen nhỏ,<br><em>khuôn viên xanh.</em></h1></div>
      <p>Đúng chỗ giúp sinh viên tra cách phân loại rác theo địa điểm trong trường Đại học Đại Nam và tìm đường tới thùng phù hợp.</p>
    </section>
    <section class="about-visual" aria-label="Bản đồ khuôn viên và cách tìm thùng rác">
      <div class="about-visual-copy">
        <p class="eyebrow">TỪ VỊ TRÍ ĐẾN HƯỚNG ĐI</p>
        <h2>Chọn nơi mình đứng.<br><em>Tìm đúng thùng.</em></h2>
        <p>Quy tắc phân loại đi cùng từng khu vực. Bản đồ nối hướng dẫn ấy với một lộ trình đi bộ ngắn trong trường.</p>
        <a class="text-link" href="/map.php">Xem bản đồ khuôn viên <span aria-hidden="true">↗</span></a>
      </div>
      <figure class="about-map-figure">
        <img src="/assets/campus-map-base.webp" alt="Sơ đồ khuôn viên Đại học Đại Nam với các khu vực và điểm đặt thùng" width="1152" height="864" loading="lazy">
        <figcaption><span>SƠ ĐỒ KHUÔN VIÊN</span><strong>Các điểm bỏ rác được đánh dấu theo khu vực.</strong></figcaption>
      </figure>
    </section>
    <section class="about-copy">
      <article><p class="eyebrow">CÁCH HỆ THỐNG HOẠT ĐỘNG</p><h2>Ảnh gợi ý, người dùng xác nhận.</h2><p>Dịch vụ Python đưa ra loại rác dự kiến. Bạn có thể sửa nhóm, chọn địa điểm khác, rồi xem quy tắc do quản trị viên cập nhật. Bản đồ tính đường đi tới thùng đang hoạt động.</p></article>
      <article><p class="eyebrow">DỮ LIỆU &amp; GIỚI HẠN</p><h2>Gợi ý không thay cho kiểm tra.</h2><p>Mô hình thử nghiệm dựa trên dữ liệu TACO. Ảnh mới, ánh sáng, góc chụp và vật thể ngoài danh mục có thể làm kết quả chưa chính xác. Hãy xác nhận nhóm rác trước khi làm theo hướng dẫn.</p></article>
      <article><p class="eyebrow">NHÓM PHÁT TRIỂN</p><h2>Bốn phần việc, một trải nghiệm liền mạch.</h2><p>Nhóm phụ trách giao diện, dịch vụ nhận diện ảnh, API PHP và quy tắc địa điểm, cùng dữ liệu bản đồ, định tuyến và đóng gói.</p></article>
    </section>
    <section class="guide-callout">
      <div><p class="eyebrow">BẮT ĐẦU TỪ MÓN ĐỒ BÊN CẠNH BẠN</p><h2>Chọn một ảnh để xem hướng dẫn.</h2></div>
      <a class="primary-button" href="/">Mở trang chính <span aria-hidden="true">→</span></a>
    </section>
  </main>
  <?php require __DIR__ . '/partials/site_footer.php'; ?>
</body>
</html>
