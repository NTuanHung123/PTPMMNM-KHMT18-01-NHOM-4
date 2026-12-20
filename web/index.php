<?php
declare(strict_types=1);

$samplesDir = __DIR__ . '/samples';
$sampleLabels = [
    'chai_nhua' => 'Chai nhựa (Tái chế)',
    'lon_kim_loai' => 'Lon kim loại (Tái chế)',
    'giay_carton' => 'Giấy / Carton (Tái chế)',
    'tui_nilon_bao_bi' => 'Túi nilon (Rác còn lại)',
    'hop_ly_nhua_xop' => 'Hộp xốp / Ly nhựa (Còn lại)',
    'thuy_tinh_vo' => 'Thủy tinh vỡ (Nguy hại)',
];
$availableSamples = [];
foreach ($sampleLabels as $key => $title) {
    if (is_file($samplesDir . '/' . $key . '.jpg')) {
        $availableSamples[] = [
            'url' => 'samples/' . $key . '.jpg',
            'name' => $key . '.jpg',
            'title' => $title,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Nhận diện &amp; Phân loại rác thải — ĐH Đại Nam</title>
  <link rel="stylesheet" href="/assets/inspector.css">
  <link rel="stylesheet" href="/assets/campus_map.css">
  <link rel="stylesheet" href="/assets/home.css">

</head>
<body>
  <div class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="/">♻️ <span>Phân loại rác<small>ĐẠI HỌC ĐẠI NAM</small></span></a>
      <div class="nav-links">
        <a href="/embed_demo.html">Thẻ nhúng mẫu</a>
        <a href="/admin/index.php">Quản trị quy tắc</a>
      </div>
    </div>
  </div>

  <main><section class="hero"><div class="hero-copy"><p class="eyebrow">SỐNG XANH TỪ NHỮNG ĐIỀU NHỎ</p><h1>Rác nào, bỏ đúng chỗ.</h1><p>Chụp hoặc tải ảnh để nhận diện rác, xác nhận kết quả và tìm hướng dẫn phân loại tại khuôn viên Đại học Đại Nam.</p><div class="hero-points"><span>01 · Chọn khu vực</span><span>02 · Nhận diện</span><span>03 · Xác nhận &amp; xem hướng dẫn</span></div></div><div class="hero-art" aria-hidden="true">♻<i>🌿</i></div></section><div class="inspector-full" id="homeInspectorMount"></div>

  <div class="container" id="phan-loai">
    <!-- Cột trái: Chọn địa điểm & gửi ảnh -->
    <div class="card">
      <div class="section-heading"><span class="step-number">01</span><div><p class="eyebrow">BẮT ĐẦU TẠI ĐÂY</p><h2>Chọn khu vực &amp; ảnh rác</h2></div></div>
      <div>
        <label for="locationSelect">Khu vực đang đứng (hoặc nhập tọa độ X, Y bên dưới)</label>
        <select id="locationSelect">
          <option value="">Đang tải danh sách địa điểm...</option>
        </select>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;margin-top:10px;align-items:end;">
        <div>
          <label for="homeCoordX">Tọa độ X (0–1152 / 0–1)</label>
          <input type="text" id="homeCoordX" value="505" placeholder="VD: 505">
        </div>
        <div>
          <label for="homeCoordY">Tọa độ Y (0–864 / 0–1)</label>
          <input type="text" id="homeCoordY" value="175" placeholder="VD: 175">
        </div>
        <button type="button" class="btn" id="homeCoordApplyBtn" style="margin-top:0;width:auto;padding:10px 14px;">🧭 Định vị</button>
      </div>

      <div class="upload-box" id="uploadBox" role="button" tabindex="0" aria-label="Chọn hoặc kéo thả ảnh rác"><input type="file" id="imageInput" accept="image/jpeg,image/png,image/webp" hidden><input type="file" id="cameraInput" accept="image/*" capture="environment" hidden><span class="upload-icon" aria-hidden="true">↑</span><div class="upload-title">Thêm ảnh rác để nhận diện</div><div class="muted">Kéo thả hoặc chọn ảnh · JPG, PNG, WEBP · tối đa 5 MB</div><div class="upload-actions"><button class="btn btn-secondary" id="chooseImageBtn" type="button">Chọn ảnh</button><button class="btn btn-secondary" id="takePhotoBtn" type="button">Chụp ảnh</button></div></div><p id="uploadStatus" class="muted" role="status" aria-live="polite"></p>

      <div class="preview-wrap" id="previewWrap">
        <img id="previewImg" alt="Ảnh xem trước">
        <div class="muted" id="previewName" style="margin-top:4px;"></div>
      </div>

      <button class="btn" id="recognizeBtn" disabled>🔍 Nhận diện bằng AI</button>

      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;">
        <button class="btn btn-secondary" id="autoOnceBtn" type="button" style="flex:1 1 180px;margin-top:0;">
          🎲 Tự động thêm 1 ảnh &amp; Phân loại
        </button>
        <button class="btn btn-secondary" id="autoLoopBtn" type="button" style="flex:1 1 180px;margin-top:0;">
          ▶️ Tự động liên tục (5s)
        </button>
      </div>

      <?php if (!empty($availableSamples)): ?>
        <div class="samples-title">Hoặc chọn nhanh ảnh mẫu từ bộ dữ liệu TACO:</div>
        <div class="samples-grid">
          <?php foreach ($availableSamples as $sample): ?>
            <div class="sample-item"
                 onclick="pickTacoSample('<?= htmlspecialchars($sample['url'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($sample['name'], ENT_QUOTES, 'UTF-8') ?>')">
              <img src="<?= htmlspecialchars($sample['url'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($sample['title'], ENT_QUOTES, 'UTF-8') ?>">
              <span><?= htmlspecialchars($sample['title'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Cột phải: Kết quả AI & Hướng dẫn thùng rác -->
    <div class="card">
      <div class="section-heading"><span class="step-number step-number-2">02</span><div><p class="eyebrow">KẾT QUẢ CỦA BẠN</p><h2>Kiểm tra &amp; xác nhận</h2></div></div>

      <div id="emptyState" class="empty-state"><span aria-hidden="true">✳</span><strong>Kết quả sẽ xuất hiện ở đây</strong><p>Chọn ảnh, nhận diện và kiểm tra nhóm rác trước khi xem hướng dẫn.</p></div>

      <div id="errorBox" class="alert alert-err" style="display:none;"></div>
      <div id="retryWrap" style="display:none; gap:8px;">
        <button class="btn btn-secondary" id="retryBtn" type="button">🔄 Thử lại với cùng mã yêu cầu</button>
      </div>

      <div id="aiResultWrap" style="display:none;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
          <div>
            <div class="muted">AI nhận diện vật thể:</div>
            <div style="font-size:18px;font-weight:700;" id="aiLabelText">—</div>
          </div>
          <span class="badge" id="aiGroupBadge">—</span>
        </div>

        <div style="margin-top:10px;">
          <div style="display:flex;justify-content:space-between;font-size:13px;">
            <span>Độ tin cậy nhóm rác</span>
            <strong id="aiConfText">0%</strong>
          </div>
          <div class="conf-bar"><div class="conf-fill" id="aiConfFill" style="width:0%"></div></div>
        </div>

        <div id="uncertainNotice" class="alert alert-warn" style="display:none;">
          AI chưa thật sự chắc chắn về ảnh này. Vui lòng kiểm tra hoặc chọn lại nhóm rác bên dưới để xem đúng thùng quy định.
        </div>

        <div style="margin-top:14px;display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div>
            <label for="manualGroupSelect">Nhóm rác (có thể chỉnh lại)</label>
            <select id="manualGroupSelect"></select>
          </div>
          <div>
            <label for="resultLocationSelect">Đổi địa điểm tra cứu</label>
            <select id="resultLocationSelect"></select>
          </div>
        </div>
        <button class="btn confirm-btn" id="confirmGroupBtn" type="button">Xác nhận nhóm rác để xem hướng dẫn</button><p id="confirmStatus" class="muted" role="status" aria-live="polite">Hãy kiểm tra nhóm rác do AI đề xuất. Bạn có thể sửa trước khi xác nhận.</p>
      </div>

      <div id="ruleWrap" style="display:none;">
        <div class="rule-box">
          <div class="rule-row"><strong>📍 Địa điểm:</strong> <span id="ruleLocation">—</span></div>
          <div class="rule-row"><strong>🗑️ Thùng cần bỏ:</strong> <span id="ruleBinName">—</span> <span class="badge" id="ruleBinStatus"></span></div>
          <div class="rule-row"><strong>📋 Hướng dẫn xử lý:</strong> <span id="ruleInstruction">—</span></div>
          <div class="rule-row" id="ruleNotesRow" style="display:none;"><strong>💡 Ghi chú:</strong> <span id="ruleNotes"></span></div>
          <div id="ruleWarning" class="alert alert-warn" style="display:none;"></div>
        </div>

        <details>
          <summary>🚩 Báo hướng dẫn chưa đúng / Thùng rác đã đầy</summary>
          <div style="margin-top:10px;">
            <label for="feedbackMsg">Nội dung phản ánh</label>
            <textarea id="feedbackMsg" rows="2" placeholder="VD: Thùng tái chế tại sảnh A hiện đã đầy..."></textarea>
            <button class="btn btn-secondary" id="sendFeedbackBtn" type="button" style="margin-top:8px;">Gửi góp ý</button>
            <div id="feedbackAlert" style="display:none;" class="alert"></div>
          </div>
        </details>
      </div>
    </div>
  </div>

  <section class="map-section"><div class="map-intro"><p class="eyebrow">TÌM ĐƯỜNG ĐẾN THÙNG</p><h2>Bản đồ khuôn viên</h2><p>Chọn khu vực và nhóm rác đã xác nhận để xem điểm đến phù hợp.</p></div><div class="inspector-full" id="homeCampusMapMount"></div></section></main><footer class="site-footer">Phân loại đúng hôm nay, giữ khuôn viên xanh ngày mai. <span>Đại học Đại Nam · Dự án sinh viên</span></footer>

  <script src="/assets/inspector.js"></script>
  <script src="/assets/campus_map.js"></script>
  <script>
    let selectedFile = null;
    let selectedSource = 'upload';
    let currentRequestId = null;
    let currentWasteLabel = null;
    let wasteGroups = [];
    let locationsList = [];
    let classificationConfirmed = false;
    const confirmStatus = document.getElementById('confirmStatus');
    const confirmGroupBtn = document.getElementById('confirmGroupBtn');

    const locationSelect = document.getElementById('locationSelect');
    const resultLocationSelect = document.getElementById('resultLocationSelect');
    const manualGroupSelect = document.getElementById('manualGroupSelect');
    const imageInput = document.getElementById('imageInput');
    const recognizeBtn = document.getElementById('recognizeBtn');
    const previewWrap = document.getElementById('previewWrap');
    const previewImg = document.getElementById('previewImg');
    const previewName = document.getElementById('previewName');
    const emptyState = document.getElementById('emptyState');
    const errorBox = document.getElementById('errorBox');
    const retryWrap = document.getElementById('retryWrap');
    const retryBtn = document.getElementById('retryBtn');
    const aiResultWrap = document.getElementById('aiResultWrap');
    const ruleWrap = document.getElementById('ruleWrap');

    function makeRequestId() {
      return 'req_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
    }

    async function initMetadata() {
      try {
        const res = await fetch('/api/locations.php');
        const json = await res.json();
        if (!json.ok) throw new Error(json.error?.message || 'Không tải được cấu hình.');
        locationsList = json.data.locations || [];
        wasteGroups = json.data.waste_groups || [];

        for (const select of [locationSelect,resultLocationSelect]) select.replaceChildren(...locationsList.map(l=>new Option(l.name,String(l.id))));
        manualGroupSelect.replaceChildren(...wasteGroups.map(g=>new Option(g.name,g.code)));
      } catch (err) {
        errorBox.textContent = 'Lỗi khởi tạo dữ liệu: ' + err.message;
        errorBox.style.display = 'block';
      }
    }

    function setPreviewFile(file, source) {
      if (!file || !['image/jpeg','image/png','image/webp'].includes(file.type)) { document.getElementById('uploadStatus').textContent = 'Hãy chọn ảnh JPG, PNG hoặc WEBP.'; return; }
      if (file.size > 5*1024*1024) { document.getElementById('uploadStatus').textContent = 'Ảnh vượt quá 5 MB. Hãy chọn ảnh nhỏ hơn.'; return; }
      document.getElementById('uploadStatus').textContent = 'Ảnh đã sẵn sàng. Bấm “Nhận diện bằng AI” để tiếp tục.';
      if (previewImg.dataset.objectUrl) URL.revokeObjectURL(previewImg.dataset.objectUrl);
      selectedFile=file; selectedSource=source; currentRequestId=makeRequestId();
      previewImg.dataset.objectUrl=URL.createObjectURL(file); previewImg.src=previewImg.dataset.objectUrl;
      previewName.textContent=file.name+' ('+Math.round(file.size/1024)+' KB)'; previewWrap.style.display='block'; recognizeBtn.disabled=false;
    }
    imageInput.addEventListener('change',()=>{ if(imageInput.files?.[0]){ stopAutoLoop(); setPreviewFile(imageInput.files[0],'upload'); } });
    const uploadBox=document.getElementById('uploadBox'), cameraInput=document.getElementById('cameraInput');
    document.getElementById('chooseImageBtn').addEventListener('click',()=>imageInput.click());
    document.getElementById('takePhotoBtn').addEventListener('click',()=>cameraInput.click());
    uploadBox.addEventListener('click',e=>{if(e.target===uploadBox||e.target.classList.contains('upload-icon')||e.target.classList.contains('upload-title'))imageInput.click()});
    uploadBox.addEventListener('keydown',e=>{if(e.target===uploadBox&&['Enter',' '].includes(e.key)){e.preventDefault();imageInput.click()}});
    cameraInput.addEventListener('change',()=>{if(cameraInput.files?.[0])setPreviewFile(cameraInput.files[0],'upload')});
    uploadBox.addEventListener('dragover',e=>{e.preventDefault();uploadBox.style.borderColor='#176b50'});
    uploadBox.addEventListener('dragleave',()=>uploadBox.style.borderColor='');
    uploadBox.addEventListener('drop',e=>{e.preventDefault();uploadBox.style.borderColor='';if(e.dataTransfer.files?.[0]){stopAutoLoop();setPreviewFile(e.dataTransfer.files[0],'upload')}});

    let autoLoopTimer = null;
    const autoOnceBtn = document.getElementById('autoOnceBtn');
    const autoLoopBtn = document.getElementById('autoLoopBtn');

    function stopAutoLoop() {
      if (autoLoopTimer !== null) {
        clearInterval(autoLoopTimer);
        autoLoopTimer = null;
        autoLoopBtn.textContent = '▶️ Tự động liên tục (5s)';
        autoLoopBtn.style.background = '';
        autoLoopBtn.style.color = '';
      }
    }

    const homeCampusRouter = new CampusRouteWidget(document.getElementById('homeCampusMapMount'), {
      initialX: 505,
      initialY: 175,
      initialWasteGroup: 'tai_che',
      initialWasteLabel: 'Chai nhựa',
    });
    homeCampusRouter.updateRoute();

    const homeCoordX = document.getElementById('homeCoordX');
    const homeCoordY = document.getElementById('homeCoordY');
    const origHomeSetCoords = homeCampusRouter.setCoordinates.bind(homeCampusRouter);
    homeCampusRouter.setCoordinates = (x, y, autoFetch = true) => {
      homeCoordX.value = String(x);
      homeCoordY.value = String(y);
      origHomeSetCoords(x, y, autoFetch);
    };
    document.getElementById('homeCoordApplyBtn').addEventListener('click', () => {
      const x = parseFloat(homeCoordX.value);
      const y = parseFloat(homeCoordY.value);
      if (!Number.isNaN(x) && !Number.isNaN(y)) {
        homeCampusRouter.setCoordinates(x, y, true);
      }
    });

    const LOC_ID_TO_COORDS = {
      1: [505, 175], // Tòa nhà A
      2: [736, 175], // Căng tin Đại Nam
      3: [730, 790], // Khu vực Sân thể thao
    };

    const homeInspector = new TacoInspectorWidget(document.getElementById('homeInspectorMount'), {
      onSelectWasteGroup: (wg, label) => {
        if (wg) {
          currentWasteLabel = label || currentWasteLabel;
          manualGroupSelect.value = wg;
          aiResultWrap.style.display = 'block';
          emptyState.style.display = 'none';
          document.getElementById('aiLabelText').textContent = label || wg;
          const badge = document.getElementById('aiGroupBadge');
          const foundGroup = wasteGroups.find(g => g.code === wg);
          badge.textContent = foundGroup ? foundGroup.name : wg;
          badge.className = 'badge badge-' + wg;
          classificationConfirmed = false; ruleWrap.style.display = 'none'; confirmStatus.textContent = 'Nhóm rác đã được chọn. Xác nhận để xem hướng dẫn.';
        }
      }
    });

    async function autoAddAndClassify() {
      if (recognizeBtn.disabled && recognizeBtn.textContent.includes('Đang')) {
        return;
      }
      try {
        emptyState.style.display = 'none';
        errorBox.style.display = 'none';
        recognizeBtn.disabled = true;
        recognizeBtn.textContent = '⏳ Đang tự động thêm ảnh & khoanh vùng rác...';

        const metaRes = await fetch('/api/random_taco.php');
        const metaJson = await metaRes.json();
        if (!metaJson.ok) throw new Error(metaJson.error?.message || 'Không lấy được ảnh tự động.');

        const d = metaJson.data;
        previewImg.src = d.image_url;
        previewName.textContent = `${d.analysis.title} (${d.analysis.object_count} vật thể)`;
        previewWrap.style.display = 'block';

        homeInspector.render(d.image_url, d.analysis);

        currentRequestId = makeRequestId();
        currentWasteLabel = d.analysis.dominant_waste_label;
        document.getElementById('aiLabelText').textContent = `${d.analysis.dominant_waste_label} (${d.analysis.object_count} vật thể)`;
        const badge = document.getElementById('aiGroupBadge');
        badge.textContent = d.analysis.dominant_waste_group_name;
        badge.className = 'badge badge-' + d.analysis.dominant_waste_group;
        document.getElementById('aiConfText').textContent = '100%';
        document.getElementById('aiConfFill').style.width = '100%';
        document.getElementById('uncertainNotice').style.display = 'none';
        manualGroupSelect.value = d.analysis.dominant_waste_group;
        resultLocationSelect.value = locationSelect.value;
        aiResultWrap.style.display = 'block';

        classificationConfirmed = false; ruleWrap.style.display = 'none'; confirmStatus.textContent = 'Hãy kiểm tra nhóm rác do AI đề xuất. Bạn có thể sửa trước khi xác nhận.';
      } catch (err) {
        errorBox.textContent = 'Lỗi tự động thêm ảnh: ' + err.message;
        errorBox.style.display = 'block';
      } finally {
        recognizeBtn.disabled = false;
        recognizeBtn.textContent = '🔍 Nhận diện bằng AI';
      }
    }

    autoOnceBtn.addEventListener('click', () => {
      stopAutoLoop();
      autoAddAndClassify();
    });

    autoLoopBtn.addEventListener('click', () => {
      if (autoLoopTimer !== null) {
        stopAutoLoop();
      } else {
        autoLoopBtn.textContent = '⏹️ Dừng tự động';
        autoLoopBtn.style.background = '#b91c1c';
        autoLoopBtn.style.color = '#fff';
        autoAddAndClassify();
        autoLoopTimer = setInterval(autoAddAndClassify, 5000);
      }
    });

    async function pickTacoSample(url, filename) {
      stopAutoLoop();
      try {
        const resp = await fetch(url);
        const blob = await resp.blob();
        const file = new File([blob], filename, { type: blob.type || 'image/jpeg' });
        setPreviewFile(file, 'taco_sample');
        await runRecognition(false);
      } catch (err) {
        errorBox.textContent = 'Không tải được ảnh mẫu: ' + err.message;
        errorBox.style.display = 'block';
      }
    }

    locationSelect.addEventListener('change',()=>{
      resultLocationSelect.value=locationSelect.value;
      const pt=LOC_ID_TO_COORDS[Number(locationSelect.value)]; if(pt)homeCampusRouter.setCoordinates(pt[0],pt[1],true);
      if(classificationConfirmed&&aiResultWrap.style.display!=='none')resolveSortingRule();
    });
    resultLocationSelect.addEventListener('change',()=>{
      locationSelect.value=resultLocationSelect.value;
      const pt=LOC_ID_TO_COORDS[Number(resultLocationSelect.value)];if(pt)homeCampusRouter.setCoordinates(pt[0],pt[1],true);
      if(classificationConfirmed)resolveSortingRule();
    });
    manualGroupSelect.addEventListener('change',()=>{
      classificationConfirmed=false;ruleWrap.style.display='none';confirmStatus.textContent='Bạn vừa đổi nhóm rác. Xác nhận lại để xem hướng dẫn.';
      homeCampusRouter.setWasteTarget(manualGroupSelect.value,currentWasteLabel);
    });
    confirmGroupBtn.addEventListener('click',async()=>{classificationConfirmed=true;confirmGroupBtn.disabled=true;confirmStatus.textContent='Đang tra cứu hướng dẫn…';await resolveSortingRule();confirmGroupBtn.disabled=false});
    recognizeBtn.addEventListener('click', () => runRecognition(false));
    retryBtn.addEventListener('click', () => runRecognition(true));

    async function runRecognition(isRetry) {
      if (!selectedFile) return;
      if (!isRetry || !currentRequestId) {
        currentRequestId = makeRequestId();
      }

      emptyState.style.display = 'none';
      errorBox.style.display = 'none';
      retryWrap.style.display = 'none';
      recognizeBtn.disabled = true;
      recognizeBtn.textContent = '⏳ Đang phân tích ảnh bằng TACO AI...';

      const fd = new FormData();
      fd.append('location_id', locationSelect.value);
      fd.append('image', selectedFile);
      fd.append('request_id', currentRequestId);
      fd.append('image_source', selectedSource);

      try {
        const [res, anaRes] = await Promise.all([
          fetch('/api/recognize.php', { method: 'POST', body: fd }),
          (() => {
            const fd2 = new FormData();
            fd2.append('location_id', locationSelect.value);
            fd2.append('image', selectedFile);
            return fetch('/api/analyze.php', { method: 'POST', body: fd2 });
          })()
        ]);
        const json = await res.json();
        try {
          const anaJson = await anaRes.json();
          if (anaJson.ok && anaJson.data?.analysis) {
            homeInspector.render(URL.createObjectURL(selectedFile), anaJson.data.analysis);
          }
        } catch (_ignore) {}

        if (!json.ok) {
          if (json.error?.request_id) {
            currentRequestId = json.error.request_id;
          }
          errorBox.textContent = json.error?.message || 'Nhận diện thất bại.';
          errorBox.style.display = 'block';
          retryWrap.style.display = 'flex';
          // Cho phép chọn loại rác thủ công ngay cả khi AI lỗi
          aiResultWrap.style.display = 'block';
          document.getElementById('aiLabelText').textContent = 'Chọn thủ công';
          return;
        }

        const d = json.data;
        currentRequestId = d.request_id;
        currentWasteLabel = d.ai.waste_label;

        document.getElementById('aiLabelText').textContent = d.ai.waste_label;
        const badge = document.getElementById('aiGroupBadge');
        badge.textContent = d.ai.waste_group_name || d.ai.waste_group;
        badge.className = 'badge badge-' + d.ai.waste_group;

        const pct = Math.round((d.ai.confidence || 0) * 100);
        document.getElementById('aiConfText').textContent = pct + '%';
        document.getElementById('aiConfFill').style.width = pct + '%';

        document.getElementById('uncertainNotice').style.display = d.ai.needs_confirmation ? 'block' : 'none';
        manualGroupSelect.value = d.ai.waste_group;
        resultLocationSelect.value = String(d.location.id);
        aiResultWrap.style.display = 'block';

        classificationConfirmed = false; ruleWrap.style.display = 'none'; confirmStatus.textContent = 'Hãy kiểm tra nhóm rác do AI đề xuất. Bạn có thể sửa trước khi xác nhận.';
      } catch (err) {
        errorBox.textContent = 'Lỗi kết nối máy chủ: ' + err.message;
        errorBox.style.display = 'block';
        retryWrap.style.display = 'flex';
      } finally {
        recognizeBtn.disabled = false;
        recognizeBtn.textContent = '🔍 Nhận diện bằng AI';
      }
    }

    async function resolveSortingRule() {
      const locId = Number(resultLocationSelect.value || locationSelect.value);
      const wg = manualGroupSelect.value;
      if (!locId || !wg) return;

      try {
        const res = await fetch('/api/confirm.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            request_id: currentRequestId,
            location_id: locId,
            waste_group: wg,
            waste_label: currentWasteLabel
          })
        });
        const json = await res.json();
        if (!json.ok) {
          errorBox.textContent = json.error?.message || 'Không tra cứu được quy tắc.';
          errorBox.style.display = 'block';
          return;
        }

        const d = json.data;
        document.getElementById('ruleLocation').textContent = d.location.name;
        const binStatusEl = document.getElementById('ruleBinStatus');
        const warnEl = document.getElementById('ruleWarning');
        const notesRow = document.getElementById('ruleNotesRow');

        if (d.has_rule && d.bin) {
          document.getElementById('ruleBinName').textContent = `${d.bin.name} (${d.bin.code})`;
          binStatusEl.textContent = d.bin.status_label;
          binStatusEl.className = 'badge status-' + d.bin.status;
          binStatusEl.style.display = 'inline-block';
          document.getElementById('ruleInstruction').textContent = d.instruction;

          if (d.notes) {
            document.getElementById('ruleNotes').textContent = d.notes;
            notesRow.style.display = 'block';
          } else {
            notesRow.style.display = 'none';
          }

          if (d.message) {
            warnEl.textContent = d.message;
            warnEl.style.display = 'block';
          } else {
            warnEl.style.display = 'none';
          }
        } else {
          document.getElementById('ruleBinName').textContent = 'Chưa có thùng quy định tại địa điểm này';
          binStatusEl.style.display = 'none';
          document.getElementById('ruleInstruction').textContent = d.message || 'Chưa có hướng dẫn.';
          notesRow.style.display = 'none';
          warnEl.style.display = 'none';
        }

        ruleWrap.style.display = 'block';
        confirmStatus.textContent = 'Đã xác nhận nhóm rác. Hướng dẫn bên dưới phù hợp với khu vực đã chọn.';
        homeCampusRouter.setWasteTarget(wg, currentWasteLabel || wg);
      } catch (err) {
        errorBox.textContent = 'Lỗi tra cứu quy tắc: ' + err.message;
        errorBox.style.display = 'block';
      }
    }

    document.getElementById('sendFeedbackBtn').addEventListener('click', async () => {
      const msg = document.getElementById('feedbackMsg').value.trim();
      const alertEl = document.getElementById('feedbackAlert');
      if (!msg) {
        alertEl.className = 'alert alert-err';
        alertEl.textContent = 'Vui lòng nhập nội dung phản ánh.';
        alertEl.style.display = 'block';
        return;
      }

      try {
        const res = await fetch('/api/feedback.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            request_id: currentRequestId,
            location_id: Number(resultLocationSelect.value || locationSelect.value),
            waste_group: manualGroupSelect.value,
            message: msg
          })
        });
        const json = await res.json();
        if (json.ok) {
          alertEl.className = 'alert alert-ok';
          alertEl.textContent = json.data.message;
          document.getElementById('feedbackMsg').value = '';
        } else {
          alertEl.className = 'alert alert-err';
          alertEl.textContent = json.error?.message || 'Gửi góp ý thất bại.';
        }
        alertEl.style.display = 'block';
      } catch (err) {
        alertEl.className = 'alert alert-err';
        alertEl.textContent = 'Lỗi kết nối: ' + err.message;
        alertEl.style.display = 'block';
      }
    });

    initMetadata();
  </script>
</body>
</html>
