<?php
declare(strict_types=1);
?><!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Nhận diện rác & Chỉ đường thùng rác - Đại học Đại Nam</title>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <span class="brand-badge">DNU</span>
        <div>
          <h1>Nhận diện rác &amp; Chỉ đường thông minh</h1>
          <p>Phân loại 4 nhóm rác chuẩn (Tái chế · Hữu cơ · Nguy hại · Còn lại) — Trường Đại học Đại Nam</p>
        </div>
      </div>
      <nav class="topbar-actions">
        <button type="button" id="btnShow3DMap" class="btn btn-outline">Xem sơ đồ 3D</button>
        <a href="admin/index.php" class="btn btn-outline">Quản trị</a>
      </nav>
    </div>
  </header>

  <main class="layout">
    <section class="panel controls-panel">
      <div class="card">
        <h2>1. Chọn vị trí hiện tại</h2>
        <p class="muted">Chọn từ danh sách hoặc bấm trực tiếp vào một khu vực trên sơ đồ bên cạnh.</p>
        <label for="locationSelect" class="field-label">Khu vực đang đứng</label>
        <select id="locationSelect" class="select-input">
          <option value="">-- Đang tải danh sách khu vực... --</option>
        </select>
      </div>

      <div class="card">
        <h2>2. Chụp hoặc tải ảnh rác</h2>
        <form id="recognizeForm">
          <div class="upload-box" id="uploadBox">
            <input type="file" id="imageInput" name="image" accept="image/jpeg,image/png,image/webp" capture="environment" hidden>
            <div id="previewPlaceholder" class="preview-placeholder">
              <span>Chạm để chụp ảnh hoặc chọn ảnh từ máy</span>
              <small>Hỗ trợ JPG, PNG, WEBP (tối đa 10 MB)</small>
            </div>
            <img id="imagePreview" class="image-preview hidden" alt="Xem trước ảnh rác">
          </div>

          <div class="btn-row">
            <button type="button" id="btnChooseFile" class="btn btn-secondary">Chọn / Chụp ảnh</button>
            <button type="submit" id="btnSubmit" class="btn btn-primary">Nhận diện &amp; Chỉ đường</button>
          </div>
        </form>

        <div class="quick-pick">
          <span class="field-label">Hoặc chọn nhanh nhóm rác (không cần ảnh):</span>
          <div class="quick-buttons" id="quickWasteButtons"></div>
        </div>
      </div>

      <div class="card hidden" id="resultCard">
        <div class="result-header">
          <h2>3. Kết quả &amp; Hướng dẫn</h2>
          <span id="parentGroupBadge" class="pill"></span>
        </div>

        <div id="uncertainAlert" class="alert alert-warning hidden"></div>
        <div id="errorAlert" class="alert alert-danger hidden"></div>

        <div class="result-main">
          <div class="waste-title-row">
            <strong id="wasteNameText">-</strong>
            <span id="confidenceText" class="confidence-badge"></span>
          </div>
          <div class="confidence-bar-wrap">
            <div id="confidenceBar" class="confidence-bar"></div>
          </div>

          <div class="instruction-box">
            <div class="instruction-label">Hướng dẫn xử lý &amp; phân loại</div>
            <p id="instructionText"></p>
          </div>
        </div>

        <div id="routeResultBox" class="route-box"></div>

        <div class="manual-override">
          <span class="field-label">AI đoán chưa đúng? Chọn lại nhóm rác:</span>
          <div id="overrideButtons" class="quick-buttons"></div>
        </div>

        <div class="feedback-row">
          <button type="button" id="btnOpenFeedback" class="btn btn-link">Báo lỗi hướng dẫn / Thùng đầy</button>
        </div>
      </div>
    </section>

    <section class="panel map-panel">
      <div class="map-toolbar">
        <div class="map-toggles">
          <label><input type="checkbox" id="toggleLocations" checked> Khu vực (19)</label>
          <label><input type="checkbox" id="toggleBins" checked> Thùng rác</label>
          <label><input type="checkbox" id="toggleRoads"> Mạng lưới đường đi</label>
        </div>
        <div class="legend" id="binLegend">
          <span><i class="dot dot-tai-che"></i> Tái chế</span>
          <span><i class="dot dot-huu-co"></i> Hữu cơ</span>
          <span><i class="dot dot-nguy-hai"></i> Nguy hại/Y tế</span>
          <span><i class="dot dot-con-lai"></i> Rác còn lại</span>
        </div>
      </div>
      <div id="campusMap" class="campus-map"></div>
    </section>
  </main>

  <div id="modal3D" class="modal hidden" role="dialog" aria-modal="true">
    <div class="modal-card modal-wide">
      <div class="modal-head">
        <h3>Toàn cảnh 3D Trường Đại học Đại Nam</h3>
        <button type="button" class="btn-close" data-close-modal="modal3D">&times;</button>
      </div>
      <img src="assets/img/so_do_3d_dai_nam.jpg" alt="Sơ đồ 3D Trường Đại học Đại Nam" class="map-3d-img">
    </div>
  </div>

  <div id="feedbackModal" class="modal hidden" role="dialog" aria-modal="true">
    <div class="modal-card">
      <div class="modal-head">
        <h3>Gửi phản hồi / Báo lỗi thùng rác</h3>
        <button type="button" class="btn-close" data-close-modal="feedbackModal">&times;</button>
      </div>
      <form id="feedbackForm">
        <label class="field-label" for="fbSuggestedBin">Thùng rác đề xuất (tùy chọn)</label>
        <input type="text" id="fbSuggestedBin" class="text-input" placeholder="Ví dụ: Thùng Đỏ tại Hiệu bộ hoặc báo thùng đã đầy">
        <label class="field-label" for="fbComment">Nội dung chi tiết *</label>
        <textarea id="fbComment" class="text-input" rows="3" required placeholder="Mô tả vấn đề bạn gặp phải..."></textarea>
        <div class="btn-row">
          <button type="button" class="btn btn-secondary" data-close-modal="feedbackModal">Hủy</button>
          <button type="submit" class="btn btn-primary">Gửi phản hồi</button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
  <script src="assets/js/app.js"></script>
</body>
</html>
