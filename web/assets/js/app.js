(() => {
  let map;
  let state = {
    locations: [],
    wasteTypes: [],
    bins: [],
    roadNodes: [],
    roadEdges: [],
    lastLogId: null,
    lastWasteCode: null,
  };

  const layers = {
    locations: L.layerGroup(),
    bins: L.layerGroup(),
    roads: L.layerGroup(),
    route: L.layerGroup(),
  };

  const BIN_HEX = {
    tai_che: '#0d6efd',
    huu_co: '#198754',
    nguy_hai: '#dc3545',
    rac_con_lai: '#6c757d',
  };

  const $ = (id) => document.getElementById(id);

  async function init() {
    const res = await fetch('api/bootstrap.php');
    const data = await res.json();
    if (!res.ok) {
      alert(data.error || 'Không thể tải dữ liệu.');
      return;
    }

    state.locations = data.locations || [];
    state.wasteTypes = data.waste_types || [];
    state.bins = data.trash_bins || [];
    state.roadNodes = data.road_nodes || [];
    state.roadEdges = data.road_edges || [];

    initMap(data.map);
    populateLocations();
    populateWasteButtons();
    renderMapLayers();
    bindEvents();
  }

  function initMap(mapCfg) {
    const bounds = [[0, 0], [mapCfg.height, mapCfg.width]];
    map = L.map('campusMap', {
      crs: L.CRS.Simple,
      minZoom: -0.5,
      maxZoom: 2.5,
      zoomSnap: 0.25,
    });
    L.imageOverlay(mapCfg.image_url, bounds).addTo(map);
    map.fitBounds(bounds);

    layers.roads.addTo(map);
    layers.locations.addTo(map);
    layers.bins.addTo(map);
    layers.route.addTo(map);
    map.removeLayer(layers.roads);
  }

  function populateLocations() {
    const sel = $('locationSelect');
    sel.innerHTML = '<option value="">-- Chọn khu vực bạn đang đứng --</option>';
    state.locations.forEach((loc) => {
      const opt = document.createElement('option');
      opt.value = loc.id;
      opt.textContent = loc.name;
      sel.appendChild(opt);
    });
    if (state.locations.length > 0) {
      sel.value = String(state.locations[0].id);
    }
  }

  function populateWasteButtons() {
    const quick = $('quickWasteButtons');
    const override = $('overrideButtons');
    quick.innerHTML = '';
    override.innerHTML = '';

    state.wasteTypes.forEach((wt) => {
      const makeBtn = (handler) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'chip-btn';
        b.style.borderColor = wt.badge_color;
        b.textContent = wt.name_vi;
        b.addEventListener('click', () => handler(wt.code));
        return b;
      };
      quick.appendChild(makeBtn(handleQuickWaste));
      override.appendChild(makeBtn(handleOverrideWaste));
    });
  }

  function renderMapLayers() {
    layers.locations.clearLayers();
    layers.bins.clearLayers();
    layers.roads.clearLayers();

    const nodeByCode = {};
    state.roadNodes.forEach((n) => { nodeByCode[n.code] = n; });

    state.roadEdges.forEach((edge) => {
      const u = nodeByCode[edge.from_node_code];
      const v = nodeByCode[edge.to_node_code];
      if (!u || !v) return;
      const blocked = Number(edge.is_blocked) === 1;
      L.polyline([[u.leaflet_lat, u.leaflet_lng], [v.leaflet_lat, v.leaflet_lng]], {
        color: blocked ? '#ef4444' : '#f59e0b',
        weight: 3,
        dashArray: blocked ? '4,6' : null,
        opacity: 0.85,
      }).bindTooltip(`${edge.street_name || 'Lối đi'} (${edge.distance_meters} m)`).addTo(layers.roads);
    });

    state.locations.forEach((loc) => {
      const marker = L.circleMarker([loc.leaflet_lat, loc.leaflet_lng], {
        radius: 7,
        color: '#0f172a',
        weight: 2,
        fillColor: '#38bdf8',
        fillOpacity: 0.9,
      });
      marker.bindTooltip(loc.name, { direction: 'top' });
      marker.on('click', () => {
        $('locationSelect').value = String(loc.id);
        highlightCurrentLocation();
      });
      marker.addTo(layers.locations);
    });

    state.bins.forEach((bin) => {
      const color = BIN_HEX[bin.waste_code] || '#6c757d';
      const isInactive = bin.status !== 'active';
      const marker = L.circleMarker([bin.leaflet_lat, bin.leaflet_lng], {
        radius: 5,
        color: isInactive ? '#000' : '#fff',
        weight: 1.5,
        fillColor: isInactive ? '#94a3b8' : color,
        fillOpacity: 0.95,
      });
      marker.bindPopup(
        `<strong>${escapeHtml(bin.bin_name)}</strong><br>` +
        `Nhóm: ${escapeHtml(bin.waste_name_vi)}<br>` +
        `Trạng thái: <b>${escapeHtml(bin.status)}</b>`
      );
      marker.addTo(layers.bins);
    });
  }

  function highlightCurrentLocation() {
    const locId = Number($('locationSelect').value);
    const loc = state.locations.find((l) => Number(l.id) === locId);
    if (!loc) return;
    layers.route.clearLayers();
    L.circleMarker([loc.leaflet_lat, loc.leaflet_lng], {
      radius: 10,
      color: '#ea580c',
      weight: 3,
      fillColor: '#fed7aa',
      fillOpacity: 0.8,
    }).bindTooltip('Vị trí của bạn: ' + loc.name).addTo(layers.route);
  }

  function bindEvents() {
    $('uploadBox').addEventListener('click', () => $('imageInput').click());
    $('btnChooseFile').addEventListener('click', () => $('imageInput').click());
    $('imageInput').addEventListener('change', (e) => {
      const file = e.target.files[0];
      if (!file) return;
      const url = URL.createObjectURL(file);
      $('imagePreview').src = url;
      $('imagePreview').classList.remove('hidden');
      $('previewPlaceholder').classList.add('hidden');
    });

    $('locationSelect').addEventListener('change', highlightCurrentLocation);
    $('recognizeForm').addEventListener('submit', handleFormSubmit);

    $('toggleLocations').addEventListener('change', (e) => {
      e.target.checked ? map.addLayer(layers.locations) : map.removeLayer(layers.locations);
    });
    $('toggleBins').addEventListener('change', (e) => {
      e.target.checked ? map.addLayer(layers.bins) : map.removeLayer(layers.bins);
    });
    $('toggleRoads').addEventListener('change', (e) => {
      e.target.checked ? map.addLayer(layers.roads) : map.removeLayer(layers.roads);
    });

    $('btnShow3DMap').addEventListener('click', () => $('modal3D').classList.remove('hidden'));
    $('btnOpenFeedback').addEventListener('click', () => $('feedbackModal').classList.remove('hidden'));
    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
      btn.addEventListener('click', () => $(btn.dataset.closeModal).classList.add('hidden'));
    });

    $('feedbackForm').addEventListener('submit', handleFeedbackSubmit);
  }

  async function handleFormSubmit(e) {
    e.preventDefault();
    const locId = $('locationSelect').value;
    const file = $('imageInput').files[0];
    if (!locId) {
      alert('Vui lòng chọn khu vực bạn đang đứng.');
      return;
    }
    if (!file) {
      alert('Vui lòng chọn hoặc chụp một ảnh rác, hoặc dùng nút chọn nhanh bên dưới.');
      return;
    }

    const fd = new FormData();
    fd.append('location_id', locId);
    fd.append('image', file);

    $('btnSubmit').disabled = true;
    $('btnSubmit').textContent = 'Đang nhận diện...';
    try {
      const res = await fetch('api/recognize.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (!res.ok) {
        state.lastLogId = data.log_id || null;
        showErrorResult(data.error || 'Có lỗi xảy ra khi nhận diện.');
        return;
      }
      renderResult(data);
    } catch (err) {
      showErrorResult('Không kết nối được tới máy chủ.');
    } finally {
      $('btnSubmit').disabled = false;
      $('btnSubmit').textContent = 'Nhận diện & Chỉ đường';
    }
  }

  async function handleQuickWaste(wasteCode) {
    state.lastLogId = null;
    await callConfirmWaste(wasteCode);
  }

  async function handleOverrideWaste(wasteCode) {
    await callConfirmWaste(wasteCode);
  }

  async function callConfirmWaste(wasteCode) {
    const locId = Number($('locationSelect').value);
    if (!locId) {
      alert('Vui lòng chọn khu vực bạn đang đứng.');
      return;
    }
    const res = await fetch('api/confirm_waste.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        location_id: locId,
        waste_code: wasteCode,
        log_id: state.lastLogId || 0,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      showErrorResult(data.error || 'Không thể tìm đường.');
      return;
    }
    renderResult(data);
  }

  function showErrorResult(msg) {
    $('resultCard').classList.remove('hidden');
    $('errorAlert').textContent = msg;
    $('errorAlert').classList.remove('hidden');
    $('uncertainAlert').classList.add('hidden');
  }

  function renderResult(data) {
    $('resultCard').classList.remove('hidden');
    $('errorAlert').classList.add('hidden');
    state.lastLogId = data.log_id || state.lastLogId;

    const wt = data.waste_type;
    state.lastWasteCode = wt.code;

    $('wasteNameText').textContent = wt.name_vi;
    const badge = $('parentGroupBadge');
    badge.textContent = wt.parent_group === 'huu_co' ? 'Hữu cơ' : 'Vô cơ';
    badge.style.background = wt.badge_color || '#0d6efd';

    if (data.ai && typeof data.ai.confidence === 'number') {
      const pct = Math.round(data.ai.confidence * 100);
      $('confidenceText').textContent = `Độ tin cậy: ${pct}%`;
      $('confidenceBar').style.width = `${pct}%`;
      $('confidenceBar').style.background = data.ai.uncertain ? '#f59e0b' : '#198754';
      if (data.ai.uncertain) {
        $('uncertainAlert').textContent = data.ai.message || 'Độ tin cậy chưa cao, hãy kiểm tra hoặc chọn lại nhóm rác.';
        $('uncertainAlert').classList.remove('hidden');
      } else {
        $('uncertainAlert').classList.add('hidden');
      }
    } else {
      $('confidenceText').textContent = 'Chọn thủ công';
      $('confidenceBar').style.width = '100%';
      $('confidenceBar').style.background = wt.badge_color || '#0d6efd';
      $('uncertainAlert').classList.add('hidden');
    }

    $('instructionText').textContent = data.instruction || wt.default_instruction;

    const routeBox = $('routeResultBox');
    layers.route.clearLayers();

    if (!data.route) {
      routeBox.className = 'route-box route-warn';
      routeBox.innerHTML = '<strong>Không tìm thấy thùng rác khả dụng!</strong><br>Các thùng phù hợp hiện đang bảo trì, đầy hoặc lối đi đang bị chặn.';
      highlightCurrentLocation();
      return;
    }

    const r = data.route;
    const bin = r.target_bin;
    routeBox.className = 'route-box';
    const sameZoneNote = r.is_same_location
      ? '<span style="color:#15803d;font-weight:700;">Ngay tại khu vực bạn đang đứng</span>'
      : `<span>Đi tới khu vực: <b>${escapeHtml(bin.location_name)}</b></span>`;

    routeBox.innerHTML =
      `<div><strong>Thùng đích:</strong> ${escapeHtml(bin.bin_name)}</div>` +
      `<div>${sameZoneNote}</div>` +
      `<div><strong>Khoảng cách:</strong> ~${r.total_distance_meters} m (khoảng ${r.estimated_walk_seconds} giây đi bộ)</div>` +
      `<div><strong>Lộ trình:</strong> ${r.streets.map(escapeHtml).join(' → ')}</div>`;

    drawRouteOnMap(r);
  }

  function drawRouteOnMap(route) {
    const latlngs = route.path_points.map((p) => [p.lat, p.lng]);
    const poly = L.polyline(latlngs, {
      color: '#ea580c',
      weight: 5,
      opacity: 0.92,
      dashArray: route.is_same_location ? '4,6' : null,
    }).addTo(layers.route);

    const startPt = route.path_points[0];
    const endPt = route.path_points[route.path_points.length - 1];

    L.circleMarker([startPt.lat, startPt.lng], {
      radius: 9,
      color: '#fff',
      weight: 2,
      fillColor: '#0284c7',
      fillOpacity: 1,
    }).bindTooltip('Bạn đang ở đây: ' + startPt.label, { permanent: false }).addTo(layers.route);

    L.circleMarker([endPt.lat, endPt.lng], {
      radius: 10,
      color: '#fff',
      weight: 2.5,
      fillColor: '#16a34a',
      fillOpacity: 1,
    }).bindPopup(`<strong>${escapeHtml(endPt.label)}</strong><br>Khoảng cách: ~${route.total_distance_meters} m`).addTo(layers.route).openPopup();

    map.fitBounds(poly.getBounds().pad(0.35));
  }

  async function handleFeedbackSubmit(e) {
    e.preventDefault();
    const locId = Number($('locationSelect').value);
    const comment = $('fbComment').value.trim();
    if (!locId || !state.lastWasteCode || !comment) {
      alert('Vui lòng nhập đầy đủ nội dung phản hồi.');
      return;
    }

    const res = await fetch('api/feedback.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        recognition_log_id: state.lastLogId,
        location_id: locId,
        waste_type_code: state.lastWasteCode,
        suggested_bin_name: $('fbSuggestedBin').value.trim(),
        comment,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      alert(data.error || 'Gửi phản hồi thất bại.');
      return;
    }
    $('fbComment').value = '';
    $('fbSuggestedBin').value = '';
    $('feedbackModal').classList.add('hidden');
    alert('Cảm ơn bạn! Phản hồi đã được ghi nhận.');
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  document.addEventListener('DOMContentLoaded', init);
})();
