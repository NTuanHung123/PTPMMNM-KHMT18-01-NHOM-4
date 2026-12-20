<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Auth.php';

use App\Auth;

$config = require __DIR__ . '/config/config.php';
$store = Auth::store($config);
Auth::startSession();
$currentUser = Auth::user($store);
$csrfToken = Auth::token();
$activePage = 'home';

$sampleLabels = [
    'chai_nhua.jpg' => 'Chai nhựa',
    'lon_kim_loai.jpg' => 'Lon nước',
    'giay_carton.jpg' => 'Giấy carton',
    'tui_nilon_bao_bi.jpg' => 'Túi nilon',
    'hop_ly_nhua_xop.jpg' => 'Hộp xốp',
    'thuy_tinh_vo.jpg' => 'Thủy tinh vỡ',
];
$availableSamples = [];
foreach ($sampleLabels as $filename => $label) {
    if (is_file(__DIR__ . '/samples/' . $filename)) {
        $availableSamples[] = ['url' => '/samples/' . $filename, 'name' => $filename, 'label' => $label];
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Chọn địa điểm, nhận gợi ý phân loại rác và xem hướng dẫn phù hợp tại Đại học Đại Nam.">
  <title>Đúng chỗ · Phân loại rác tại Đại học Đại Nam</title>
  <link rel="stylesheet" href="/assets/home.css">
</head>
<body>
  <?php require __DIR__ . '/partials/site_header.php'; ?>
  <main>
    <section class="hero">
      <div class="hero-copy">
        <p class="eyebrow">MỘT THÓI QUEN XANH, BẮT ĐẦU TỪ ĐÂY</p>
        <h1>Rác nào,<br><em>bỏ đúng chỗ.</em></h1>
        <p>Chọn khu vực và gửi một tấm ảnh. Bạn sẽ nhận được gợi ý dễ hiểu cùng hướng dẫn phân loại đúng quy ước ở nơi mình đang đứng.</p>
        <div class="hero-actions">
          <a class="hero-link" href="#phan-loai">Thử phân loại ngay <span aria-hidden="true">↓</span></a>
          <span class="hero-meta">Đại học Đại Nam <i aria-hidden="true">·</i> Hướng dẫn tại chỗ</span>
        </div>
      </div>
      <div class="hero-art" id="heroTips" aria-roledescription="carousel" aria-label="Ba mẹo phân loại rác">
        <img class="hero-image" id="heroTipImage" src="/samples/giay_carton.jpg" alt="Thùng carton được thu gom để tái chế">
        <div class="hero-caption shape-circle" id="heroTipCard" role="group" aria-roledescription="slide" aria-label="Mẹo 1 trong 3">
          <span class="hero-caption-kicker" id="heroTipKicker">MẸO NHỎ · 01</span>
          <strong id="heroTipTitle">Giấy sạch, để riêng.</strong>
          <span id="heroTipText">Gấp gọn carton trước khi bỏ vào thùng tái chế.</span>
        </div>
        <div class="tip-controls" role="group" aria-label="Điều khiển mẹo phân loại">
          <button type="button" id="heroTipPrevious" aria-label="Mẹo trước">‹</button>
          <span class="tip-count" id="heroTipCount" aria-hidden="true">01 / 03</span>
          <button class="tip-pause" type="button" id="heroTipPause" aria-label="Tạm dừng vòng mẹo" aria-pressed="false">Ⅱ</button>
          <button type="button" id="heroTipNext" aria-label="Mẹo tiếp theo">›</button>
        </div>
        <span class="visually-hidden-status" id="heroTipStatus" role="status" aria-live="polite"></span>
      </div>
    </section>

    <section class="workbench-wrap" id="phan-loai" aria-labelledby="workbench-title">
      <div class="workbench-heading">
        <div>
          <p class="eyebrow">PHÂN LOẠI TẠI CHỖ</p>
          <h2 id="workbench-title">Một món đồ, một hướng dẫn rõ ràng.</h2>
        </div>
        <p>Gợi ý từ ảnh có thể cần bạn kiểm tra lại. Bạn luôn có thể tự chọn nhóm rác trước khi xem hướng dẫn.</p>
      </div>

      <div class="workbench">
        <section class="upload-panel" aria-labelledby="upload-title">
          <div class="step-heading"><span>01</span><div><p class="eyebrow">BẮT ĐẦU</p><h3 id="upload-title">Bạn đang ở đâu?</h3></div></div>
          <label for="locationSelect">Chọn khu vực trong trường</label>
          <select id="locationSelect" required>
            <option value="">Đang tải danh sách khu vực…</option>
          </select>
          <p class="field-help">Tên thùng và cách bỏ rác có thể khác nhau giữa các khu vực.</p>

          <div class="step-heading step-heading-photo"><span>02</span><div><p class="eyebrow">THÊM MÓN ĐỒ</p><h3>Chụp hoặc chọn ảnh</h3></div></div>
          <input id="imageInput" class="visually-hidden" type="file" accept="image/jpeg,image/png,image/webp">
          <input id="cameraInput" class="visually-hidden" type="file" accept="image/*" capture="environment">
          <div class="upload-drop" id="uploadBox" tabindex="0" role="button" aria-label="Chọn hoặc kéo thả ảnh rác">
            <span class="upload-icon" aria-hidden="true">＋</span>
            <strong>Thả ảnh vào đây</strong>
            <span>hoặc chọn từ thiết bị · JPG, PNG, WEBP · tối đa 5 MB</span>
            <div class="upload-actions">
              <button class="button button-light" id="chooseImageBtn" type="button">Chọn ảnh</button>
              <button class="button button-light" id="takePhotoBtn" type="button">Chụp ảnh</button>
            </div>
          </div>
          <p class="form-status" id="uploadStatus" role="status" aria-live="polite"></p>
          <div class="preview-row" id="previewWrap" hidden>
            <img id="previewImg" alt="Ảnh rác đã chọn">
            <div><strong id="previewName"></strong><button type="button" class="text-button" id="removeImageBtn">Đổi ảnh</button></div>
          </div>
          <?php if (!empty($availableSamples)): ?>
            <details class="sample-details">
              <summary>Dùng ảnh mẫu để xem thử</summary>
              <div class="sample-list">
                <?php foreach ($availableSamples as $sample): ?>
                  <button type="button" class="sample-choice" data-url="<?= htmlspecialchars($sample['url'], ENT_QUOTES, 'UTF-8') ?>" data-name="<?= htmlspecialchars($sample['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sample['label'], ENT_QUOTES, 'UTF-8') ?></button>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endif; ?>
          <button class="primary-button recognize-button" id="recognizeBtn" type="button" disabled>Gợi ý cách phân loại <span aria-hidden="true">→</span></button>
          <button class="text-button retry-button" id="retryBtn" type="button" hidden>Thử lại với ảnh này</button>
        </section>

        <section class="result-panel" aria-labelledby="result-title" aria-live="polite">
          <div class="step-heading"><span>03</span><div><p class="eyebrow">KẾT QUẢ</p><h3 id="result-title">Xem và xác nhận</h3></div></div>
          <div id="emptyState" class="empty-result">
            <span class="empty-mark" aria-hidden="true">✳</span>
            <strong>Hướng dẫn sẽ hiện ở đây</strong>
            <p>Sau khi chọn ảnh, hãy kiểm tra gợi ý rồi xác nhận loại rác.</p>
          </div>
          <div id="errorBox" class="notice notice-error" role="alert" hidden></div>

          <div id="classificationPanel" hidden>
            <p class="result-kicker">GỢI Ý TỪ ẢNH</p>
            <h4 id="aiLabelText">—</h4>
            <p class="result-note" id="aiNote">Hãy xem lại gợi ý. Bạn có thể sửa nhóm rác nếu cần.</p>
            <div id="uncertainNotice" class="notice notice-warn" hidden>Ảnh chưa cho kết quả rõ. Bạn có thể chọn nhóm rác thủ công.</div>
            <div class="result-fields">
              <div><label for="manualGroupSelect">Loại rác</label><select id="manualGroupSelect"></select></div>
              <div><label for="resultLocationSelect">Địa điểm tra cứu</label><select id="resultLocationSelect"></select></div>
            </div>
            <button class="button button-confirm" id="confirmGroupBtn" type="button">Xem thùng và hướng dẫn <span aria-hidden="true">→</span></button>
            <p class="form-status" id="confirmStatus" role="status" aria-live="polite"></p>
          </div>

          <div id="ruleWrap" class="guidance-panel" hidden>
            <div class="guidance-topline"><span class="eyebrow">HƯỚNG DẪN TẠI KHU VỰC</span><span class="badge" id="ruleBinStatus"></span></div>
            <p class="guidance-location" id="ruleLocation">—</p>
            <h4 id="ruleBinName">—</h4>
            <p id="ruleInstruction">—</p>
            <p class="guidance-note" id="ruleNotes" hidden></p>
            <div id="ruleWarning" class="notice notice-warn" hidden></div>
            <a class="map-link" id="mapLink" href="/map.php">Xem đường đến thùng <span aria-hidden="true">↗</span></a>
            <details class="feedback-details">
              <summary>Thông tin này chưa đúng?</summary>
              <label for="feedbackMsg">Gửi góp ý ngắn</label>
              <textarea id="feedbackMsg" rows="3" maxlength="800" placeholder="Ví dụ: Thùng ở khu vực này đang đầy…"></textarea>
              <button class="button button-light" id="sendFeedbackBtn" type="button">Gửi góp ý</button>
              <div id="feedbackAlert" class="notice" role="status" hidden></div>
            </details>
          </div>
        </section>
      </div>
    </section>

    <section class="next-steps" aria-label="Khám phá thêm">
      <a href="/guide.php"><span>01</span><strong>Cẩm nang phân loại</strong><small>Biết nhanh từng nhóm rác</small></a>
      <a href="/map.php"><span>02</span><strong>Bản đồ khuôn viên</strong><small>Tìm thùng phù hợp gần bạn</small></a>
      <a href="/about.php"><span>03</span><strong>Về dự án</strong><small>Cách hệ thống đưa ra gợi ý</small></a>
    </section>
  </main>
  <?php require __DIR__ . '/partials/site_footer.php'; ?>
  <script>
    const sampleChoices = document.querySelectorAll('.sample-choice');
    const locationSelect = document.getElementById('locationSelect');
    const resultLocationSelect = document.getElementById('resultLocationSelect');
    const manualGroupSelect = document.getElementById('manualGroupSelect');
    const imageInput = document.getElementById('imageInput');
    const cameraInput = document.getElementById('cameraInput');
    const uploadBox = document.getElementById('uploadBox');
    const recognizeBtn = document.getElementById('recognizeBtn');
    const retryBtn = document.getElementById('retryBtn');
    const previewWrap = document.getElementById('previewWrap');
    const previewImg = document.getElementById('previewImg');
    const previewName = document.getElementById('previewName');
    const uploadStatus = document.getElementById('uploadStatus');
    const emptyState = document.getElementById('emptyState');
    const errorBox = document.getElementById('errorBox');
    const classificationPanel = document.getElementById('classificationPanel');
    const ruleWrap = document.getElementById('ruleWrap');
    const confirmStatus = document.getElementById('confirmStatus');
    let selectedFile = null;
    let selectedSource = 'upload';
    let currentRequestId = null;
    let currentWasteLabel = '';
    let confirmed = false;

    function requestId() {
      return 'req_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
    }
    function hideResult() {
      emptyState.hidden = false;
      errorBox.hidden = true;
      classificationPanel.hidden = true;
      ruleWrap.hidden = true;
      retryBtn.hidden = true;
      confirmed = false;
    }
    function setFile(file, source) {
      if (!file) return;
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        uploadStatus.textContent = 'Hãy chọn ảnh JPG, PNG hoặc WEBP.';
        return;
      }
      if (file.size > 5 * 1024 * 1024) {
        uploadStatus.textContent = 'Ảnh vượt quá 5 MB. Hãy chọn ảnh nhỏ hơn.';
        return;
      }
      if (previewImg.dataset.objectUrl) URL.revokeObjectURL(previewImg.dataset.objectUrl);
      selectedFile = file;
      selectedSource = source;
      currentRequestId = requestId();
      previewImg.dataset.objectUrl = URL.createObjectURL(file);
      previewImg.src = previewImg.dataset.objectUrl;
      previewName.textContent = file.name;
      previewWrap.hidden = false;
      recognizeBtn.disabled = false;
      uploadStatus.textContent = 'Ảnh đã sẵn sàng. Bạn có thể tiếp tục.';
      hideResult();
    }
    async function loadMetadata() {
      try {
        const response = await fetch('/api/locations.php', {headers: {'Accept': 'application/json'}});
        const payload = await response.json();
        if (!response.ok || !payload.ok) throw new Error(payload.error?.message || 'Không tải được danh sách.');
        const locations = payload.data.locations || [];
        const groups = (payload.data.waste_groups || []).filter(group => group.code !== 'khong_ro');
        const locationOptions = locations.map(location => new Option(location.name, String(location.id)));
        locationSelect.replaceChildren(...locationOptions.map(option => option.cloneNode(true)));
        resultLocationSelect.replaceChildren(...locationOptions.map(option => option.cloneNode(true)));
        manualGroupSelect.replaceChildren(...groups.map(group => new Option(group.name, group.code)));
        if (!locations.length) {
          uploadStatus.textContent = 'Chưa có khu vực. Vui lòng báo quản trị viên cập nhật dữ liệu.';
          recognizeBtn.disabled = true;
        }
      } catch (error) {
        locationSelect.replaceChildren(new Option('Chưa kết nối được danh sách khu vực', ''));
        uploadStatus.textContent = error.message;
      }
    }
    document.getElementById('chooseImageBtn').addEventListener('click', () => imageInput.click());
    document.getElementById('takePhotoBtn').addEventListener('click', () => cameraInput.click());
    document.getElementById('removeImageBtn').addEventListener('click', () => {
      selectedFile = null;
      imageInput.value = '';
      cameraInput.value = '';
      previewWrap.hidden = true;
      recognizeBtn.disabled = true;
      uploadStatus.textContent = 'Bạn có thể chọn một ảnh khác.';
      hideResult();
    });
    imageInput.addEventListener('change', () => setFile(imageInput.files?.[0], 'upload'));
    cameraInput.addEventListener('change', () => setFile(cameraInput.files?.[0], 'camera'));
    uploadBox.addEventListener('click', event => {
      if (event.target === uploadBox || event.target.closest('.upload-icon') || event.target.closest('strong')) imageInput.click();
    });
    uploadBox.addEventListener('keydown', event => {
      if (event.target === uploadBox && ['Enter', ' '].includes(event.key)) {
        event.preventDefault();
        imageInput.click();
      }
    });
    uploadBox.addEventListener('dragover', event => { event.preventDefault(); uploadBox.classList.add('is-dragging'); });
    uploadBox.addEventListener('dragleave', () => uploadBox.classList.remove('is-dragging'));
    uploadBox.addEventListener('drop', event => {
      event.preventDefault();
      uploadBox.classList.remove('is-dragging');
      setFile(event.dataTransfer.files?.[0], 'upload');
    });
    sampleChoices.forEach(button => button.addEventListener('click', async () => {
      try {
        const response = await fetch(button.dataset.url);
        if (!response.ok) throw new Error('Không tải được ảnh mẫu.');
        const blob = await response.blob();
        setFile(new File([blob], button.dataset.name, {type: blob.type || 'image/jpeg'}), 'taco_sample');
      } catch (error) {
        uploadStatus.textContent = error.message;
      }
    }));

    async function recognize(retry = false) {
      if (!selectedFile) {
        uploadStatus.textContent = 'Hãy chọn ảnh trước.';
        return;
      }
      if (!locationSelect.value) {
        uploadStatus.textContent = 'Hãy chọn khu vực trước khi gửi ảnh.';
        locationSelect.focus();
        return;
      }
      if (!retry || !currentRequestId) currentRequestId = requestId();
      emptyState.hidden = true;
      errorBox.hidden = true;
      classificationPanel.hidden = true;
      ruleWrap.hidden = true;
      recognizeBtn.disabled = true;
      retryBtn.hidden = true;
      recognizeBtn.innerHTML = 'Đang xem ảnh… <span aria-hidden="true">·</span>';
      const form = new FormData();
      form.append('location_id', locationSelect.value);
      form.append('image', selectedFile);
      form.append('request_id', currentRequestId);
      form.append('image_source', selectedSource);
      try {
        const response = await fetch('/api/recognize.php', {method: 'POST', body: form});
        const payload = await response.json();
        if (!response.ok || !payload.ok) {
          currentRequestId = payload.error?.request_id || currentRequestId;
          throw new Error(payload.error?.message || 'Chưa nhận được gợi ý.');
        }
        const data = payload.data;
        currentRequestId = data.request_id;
        currentWasteLabel = data.ai.waste_label || '';
        document.getElementById('aiLabelText').textContent = currentWasteLabel || 'Chưa xác định tên vật';
        manualGroupSelect.value = data.ai.waste_group === 'khong_ro' ? (data.ai.suggested_waste_group || 'rac_con_lai') : data.ai.waste_group;
        resultLocationSelect.value = String(data.location.id);
        document.getElementById('uncertainNotice').hidden = !data.ai.needs_confirmation;
        document.getElementById('aiNote').textContent = data.ai.needs_confirmation
          ? 'Gợi ý chưa rõ; hãy chọn nhóm phù hợp hoặc thử một ảnh sáng và gần hơn.'
          : 'Đây là gợi ý từ ảnh. Hãy xác nhận hoặc chọn lại nhóm rác.';
        classificationPanel.hidden = false;
        emptyState.hidden = true;
        confirmStatus.textContent = 'Chưa xác nhận. Bạn có thể đổi nhóm rác hoặc địa điểm.';
      } catch (error) {
        errorBox.textContent = error.message + ' Bạn vẫn có thể chọn loại rác thủ công.';
        errorBox.hidden = false;
        classificationPanel.hidden = false;
        emptyState.hidden = true;
        retryBtn.hidden = false;
        document.getElementById('aiLabelText').textContent = 'Chưa có gợi ý';
        document.getElementById('aiNote').textContent = 'Chọn nhóm rác phù hợp rồi xem hướng dẫn tại địa điểm.';
        document.getElementById('uncertainNotice').hidden = false;
        resultLocationSelect.value = locationSelect.value;
        confirmStatus.textContent = '';
      } finally {
        recognizeBtn.disabled = !selectedFile;
        recognizeBtn.innerHTML = 'Gợi ý cách phân loại <span aria-hidden="true">→</span>';
      }
    }
    recognizeBtn.addEventListener('click', () => recognize(false));
    retryBtn.addEventListener('click', () => recognize(true));
    resultLocationSelect.addEventListener('change', () => {
      locationSelect.value = resultLocationSelect.value;
      if (confirmed) resolveRule();
    });
    locationSelect.addEventListener('change', () => {
      resultLocationSelect.value = locationSelect.value;
      if (confirmed) resolveRule();
    });
    document.getElementById('confirmGroupBtn').addEventListener('click', async () => {
      confirmed = true;
      document.getElementById('confirmGroupBtn').disabled = true;
      confirmStatus.textContent = 'Đang tìm hướng dẫn tại khu vực…';
      await resolveRule();
      document.getElementById('confirmGroupBtn').disabled = false;
    });
    manualGroupSelect.addEventListener('change', () => {
      confirmed = false;
      ruleWrap.hidden = true;
      confirmStatus.textContent = 'Nhóm đã thay đổi. Xác nhận lại để xem hướng dẫn.';
    });
    async function resolveRule() {
      const locationId = Number(resultLocationSelect.value || locationSelect.value);
      const group = manualGroupSelect.value;
      if (!locationId || !group) return;
      try {
        const response = await fetch('/api/confirm.php', {
          method: 'POST',
          headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({request_id: currentRequestId, location_id: locationId, waste_group: group, waste_label: currentWasteLabel})
        });
        const payload = await response.json();
        if (!response.ok || !payload.ok) throw new Error(payload.error?.message || 'Chưa tra được hướng dẫn.');
        const data = payload.data;
        document.getElementById('ruleLocation').textContent = data.location.name;
        document.getElementById('ruleBinName').textContent = data.has_rule && data.bin ? data.bin.name : 'Chưa có thùng quy định tại địa điểm này';
        document.getElementById('ruleInstruction').textContent = data.has_rule && data.bin ? data.instruction : (data.message || 'Quản trị viên chưa cập nhật hướng dẫn.');
        const status = document.getElementById('ruleBinStatus');
        if (data.has_rule && data.bin) {
          status.textContent = data.bin.status_label;
          status.className = 'badge status-' + data.bin.status;
          status.hidden = false;
        } else {
          status.hidden = true;
        }
        const notes = document.getElementById('ruleNotes');
        notes.textContent = data.notes || '';
        notes.hidden = !data.notes;
        const warning = document.getElementById('ruleWarning');
        warning.textContent = data.message || '';
        warning.hidden = !data.message;
        const mapLink = document.getElementById('mapLink');
        mapLink.href = '/map.php?location=' + encodeURIComponent(locationId) + '&waste_group=' + encodeURIComponent(group);
        mapLink.hidden = !data.has_rule || !data.bin;
        ruleWrap.hidden = false;
        confirmStatus.textContent = 'Đã xác nhận nhóm rác. Địa điểm này có hướng dẫn riêng cho món đồ.';
      } catch (error) {
        confirmed = false;
        errorBox.textContent = error.message;
        errorBox.hidden = false;
      }
    }
    document.getElementById('sendFeedbackBtn').addEventListener('click', async () => {
      const message = document.getElementById('feedbackMsg').value.trim();
      const alert = document.getElementById('feedbackAlert');
      if (!message) {
        alert.textContent = 'Hãy nhập nội dung góp ý ngắn.';
        alert.className = 'notice notice-error';
        alert.hidden = false;
        return;
      }
      try {
        const response = await fetch('/api/feedback.php', {
          method: 'POST',
          headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({request_id: currentRequestId, location_id: Number(resultLocationSelect.value || locationSelect.value), waste_group: manualGroupSelect.value, message})
        });
        const payload = await response.json();
        if (!response.ok || !payload.ok) throw new Error(payload.error?.message || 'Chưa gửi được góp ý.');
        alert.textContent = payload.data.message;
        alert.className = 'notice notice-success';
        document.getElementById('feedbackMsg').value = '';
      } catch (error) {
        alert.textContent = error.message;
        alert.className = 'notice notice-error';
      }
      alert.hidden = false;
    });
    loadMetadata();
  </script>
  <script src="/assets/hero_tips.js"></script>
</body>
</html>
