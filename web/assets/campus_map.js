/**
 * Interactive Campus Coordinate Picker & Dijkstra Bin Routing Widget
 * Map dimensions: 1152 x 864 px (campus-map-base.webp)
 */
class CampusRouteWidget {
  constructor(containerEl, options = {}) {
    this.container = containerEl;
    this.state = {
      x: options.initialX ?? 736,
      y: options.initialY ?? 175,
      wasteGroup: options.initialWasteGroup ?? 'rac_con_lai',
      wasteLabel: options.initialWasteLabel ?? 'Rác thải vừa nhận diện',
      statusOverrides: {}, // { B09: 'full', ... }
      routeData: null,
    };

    this.presets = [
      { label: '— Chọn nhanh phân khu trên sơ đồ —', x: null, y: null },
      { label: 'Z2 · Tòa Giảng đường 1 / Tòa A (505, 175)', x: 505, y: 175 },
      { label: 'Z9 · Căng tin Đại Nam (736, 175)', x: 736, y: 175 },
      { label: 'Z3 · Quảng trường trung tâm (420, 285)', x: 420, y: 285 },
      { label: 'Z6 · Cổng chính (155, 263)', x: 155, y: 263 },
      { label: 'Z1 · Tòa Hiệu bộ (275, 240)', x: 275, y: 240 },
      { label: 'Z4 · Tòa Giảng đường 2 (505, 365)', x: 505, y: 365 },
      { label: 'Z8 · KTX khối A (585, 315)', x: 585, y: 315 },
      { label: 'Z10 · KTX khối B & Tòa A13 (715, 400)', x: 715, y: 400 },
      { label: 'Z14 · Thao trường (668, 625)', x: 668, y: 625 },
      { label: 'Z16 · Khu thể thao / Sân bóng (730, 790)', x: 730, y: 790 },
      { label: 'Z17 · KTX sinh viên 15 tầng (985, 505)', x: 985, y: 505 },
    ];

    this._buildDom();
  }

  _buildDom() {
    const presetOpts = this.presets
      .map((p, idx) => `<option value="${idx}">${p.label}</option>`)
      .join('');

    this.container.innerHTML = `
      <div class="campus-route-card">
        <h2 style="margin:0 0 6px;font-size:18px;">🧭 Định vị tọa độ &amp; Chỉ đường tới thùng rác phù hợp gần nhất</h2>
        <p style="margin:0 0 12px;font-size:13.5px;color:#64748b;">
          Nhập trực tiếp tọa độ <code>(X, Y)</code> hoặc <strong>bấm chuột vào bất kỳ vị trí nào trên sơ đồ trường</strong> để tìm thùng rác khả dụng gần nhất (tự động né thùng đang đầy hoặc bảo trì).
        </p>

        <div class="cr-coord-bar">
          <div class="cr-field">
            <label for="crInputX">Tọa độ X (0–1152 hoặc 0–1)</label>
            <input type="number" id="crInputX" step="any" min="0" max="1152" value="${this.state.x}">
          </div>
          <div class="cr-field">
            <label for="crInputY">Tọa độ Y (0–864 hoặc 0–1)</label>
            <input type="number" id="crInputY" step="any" min="0" max="864" value="${this.state.y}">
          </div>
          <div class="cr-field" style="flex:1 1 210px;">
            <label for="crPresetSelect">Hoặc chọn nhanh vị trí đứng</label>
            <select id="crPresetSelect">${presetOpts}</select>
          </div>
          <div class="cr-field">
            <label for="crWasteGroup">Nhóm rác cần bỏ</label>
            <select id="crWasteGroup">
              <option value="tai_che">Rác tái chế</option>
              <option value="huu_co">Rác hữu cơ</option>
              <option value="nguy_hai">Rác nguy hại</option>
              <option value="rac_con_lai">Rác còn lại</option>
            </select>
          </div>
          <button type="button" class="cr-btn" id="crRouteBtn">🧭 Chỉ đường ngay</button>
        </div>

        <div class="cr-grid">
          <div>
            <div class="cr-map-wrap" id="crMapWrap" title="Bấm vào vị trí bất kỳ trên sơ đồ để đặt tọa độ đứng của bạn">
              <img src="/assets/campus-map-base.webp" alt="Sơ đồ Trường Đại học Đại Nam">
              <svg class="cr-map-svg" id="crSvg" viewBox="0 0 1152 864"></svg>
              <div class="cr-cursor-readout" id="crReadout">
                📍 Tọa độ đang đứng: X=${this.state.x}, Y=${this.state.y} · Bấm lên sơ đồ để đổi vị trí
              </div>
            </div>
            <div class="cr-legend" role="group" aria-label="Chú giải bản đồ">
              <div class="cr-legend-row">
                <span><i class="cr-legend-marker cr-legend-user" aria-hidden="true"></i> Vị trí bạn chọn</span>
                <span><i class="cr-legend-marker cr-legend-bin" aria-hidden="true"></i> Thùng rác</span>
                <span><i class="cr-legend-marker cr-legend-target" aria-hidden="true"></i> Thùng đích</span>
                <span><i class="cr-legend-marker cr-legend-unavailable" aria-hidden="true"></i> Thùng đầy / bảo trì</span>
                <span><i class="cr-lg-route" aria-hidden="true"></i> Lộ trình đi bộ</span>
              </div>
              <div class="cr-legend-row cr-legend-types">
                <strong>Ngăn tiếp nhận:</strong>
                <span><i class="cr-lg-type" style="background:#3b7f99;" aria-hidden="true"></i> Tái chế</span>
                <span><i class="cr-lg-type" style="background:#63945c;" aria-hidden="true"></i> Hữu cơ</span>
                <span><i class="cr-lg-type" style="background:#bd594d;" aria-hidden="true"></i> Nguy hại</span>
                <span><i class="cr-lg-type" style="background:#828a82;" aria-hidden="true"></i> Còn lại</span>
              </div>
            </div>
          </div>

          <div>
            <div id="crSkippedWrap"></div>
            <div class="cr-info-box" id="crResultBox">
              <div style="color:#64748b;font-size:13.5px;">Đang tính toán lộ trình ngắn nhất trên mạng đường trường...</div>
            </div>

            <div class="cr-sim-box">
              <div style="font-weight:700;color:#334155;margin-bottom:6px;">🛠️ Mô phỏng trạng thái thùng rác để kiểm thử tự động né thùng:</div>
              <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <select id="crSimBin" style="flex:1;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font:inherit;"></select>
                <select id="crSimStatus" style="padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font:inherit;">
                  <option value="active">Đang hoạt động</option>
                  <option value="full">Thùng đã đầy</option>
                  <option value="maintenance">Đang bảo trì</option>
                </select>
                <button type="button" id="crSimApply" class="cr-btn" style="padding:6px 11px;font-size:12.5px;">Áp dụng</button>
              </div>
            </div>
          </div>
        </div>
      </div>
    `;

    this.inputX = this.container.querySelector('#crInputX');
    this.inputY = this.container.querySelector('#crInputY');
    this.presetSelect = this.container.querySelector('#crPresetSelect');
    this.wgSelect = this.container.querySelector('#crWasteGroup');
    this.routeBtn = this.container.querySelector('#crRouteBtn');
    this.mapWrap = this.container.querySelector('#crMapWrap');
    this.svgEl = this.container.querySelector('#crSvg');
    this.readoutEl = this.container.querySelector('#crReadout');
    this.skippedWrap = this.container.querySelector('#crSkippedWrap');
    this.resultBox = this.container.querySelector('#crResultBox');
    this.simBinSelect = this.container.querySelector('#crSimBin');
    this.simStatusSelect = this.container.querySelector('#crSimStatus');

    this.wgSelect.value = this.state.wasteGroup === 'khong_ro' ? 'rac_con_lai' : this.state.wasteGroup;

    this.routeBtn.addEventListener('click', () => {
      this.state.x = parseFloat(this.inputX.value) || 0;
      this.state.y = parseFloat(this.inputY.value) || 0;
      this.state.wasteGroup = this.wgSelect.value;
      this.updateRoute();
    });

    const onCoordEnter = (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        this.routeBtn.click();
      }
    };
    this.inputX.addEventListener('keydown', onCoordEnter);
    this.inputY.addEventListener('keydown', onCoordEnter);

    this.presetSelect.addEventListener('change', () => {
      const idx = Number(this.presetSelect.value);
      const p = this.presets[idx];
      if (p && p.x !== null) {
        this.setCoordinates(p.x, p.y, true);
      }
    });

    this.wgSelect.addEventListener('change', () => {
      this.state.wasteGroup = this.wgSelect.value;
      this.updateRoute();
    });

    this.mapWrap.addEventListener('mousemove', (e) => {
      const pt = this._eventToMapCoords(e);
      this.readoutEl.textContent = `Con trỏ: X=${pt.x}, Y=${pt.y} · Đang đứng: (${this.state.x}, ${this.state.y}) — Bấm để chọn vị trí`;
    });

    this.mapWrap.addEventListener('mouseleave', () => {
      this.readoutEl.textContent = `📍 Tọa độ đang đứng: X=${this.state.x}, Y=${this.state.y} · Bấm lên sơ đồ để đổi vị trí`;
    });

    this.mapWrap.addEventListener('click', (e) => {
      const pt = this._eventToMapCoords(e);
      this.presetSelect.value = '0';
      this.setCoordinates(pt.x, pt.y, true);
    });

    this.container.querySelector('#crSimApply').addEventListener('click', () => {
      const binId = this.simBinSelect.value;
      const st = this.simStatusSelect.value;
      if (binId) {
        this.state.statusOverrides[binId] = st;
        this.updateRoute();
      }
    });
  }

  _eventToMapCoords(e) {
    const rect = this.mapWrap.getBoundingClientRect();
    const relX = Math.max(0, Math.min(1, (e.clientX - rect.left) / Math.max(1, rect.width)));
    const relY = Math.max(0, Math.min(1, (e.clientY - rect.top) / Math.max(1, rect.height)));
    return {
      x: Math.round(relX * 1152),
      y: Math.round(relY * 864),
    };
  }

  setCoordinates(x, y, autoFetch = true) {
    this.state.x = x;
    this.state.y = y;
    this.inputX.value = String(x);
    this.inputY.value = String(y);
    this.readoutEl.textContent = `📍 Tọa độ đang đứng: X=${x}, Y=${y}`;
    if (autoFetch) {
      this.updateRoute();
    }
  }

  setWasteTarget(wasteGroup, wasteLabel) {
    const mapped = (!wasteGroup || wasteGroup === 'khong_ro') ? 'rac_con_lai' : wasteGroup;
    this.state.wasteGroup = mapped;
    this.state.wasteLabel = wasteLabel || mapped;
    this.wgSelect.value = mapped;
    this.updateRoute();
  }

  async updateRoute() {
    const payload = {
      x: parseFloat(this.inputX.value),
      y: parseFloat(this.inputY.value),
      waste_group: this.state.wasteGroup,
      waste_label: this.state.wasteLabel,
      status_overrides: this.state.statusOverrides,
    };
    if (Number.isNaN(payload.x) || Number.isNaN(payload.y)) return;

    try {
      const res = await fetch('/api/route.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const json = await res.json();
      if (!json.ok) {
        this.resultBox.innerHTML = `<div style="color:#b91c1c;">${this._esc(json.error?.message || 'Lỗi định tuyến.')}</div>`;
        return;
      }

      const d = json.data;
      this.state.routeData = d;
      this.state.x = d.user_pos.x;
      this.state.y = d.user_pos.y;
      this.inputX.value = String(d.user_pos.x);
      this.inputY.value = String(d.user_pos.y);

      this._populateSimDropdown(d.all_bins || [], d.target_bin?.id);
      this._renderMapOverlay(d);
      this._renderInfoPanel(d);
    } catch (err) {
      this.resultBox.innerHTML = `<div style="color:#b91c1c;">Lỗi kết nối định tuyến: ${this._esc(err.message)}</div>`;
    }
  }

  _populateSimDropdown(allBins, targetId) {
    const prevVal = this.simBinSelect.value;
    const sorted = [...allBins].sort((a, b) => a.id.localeCompare(b.id));
    this.simBinSelect.innerHTML = sorted
      .map((b) => {
        const stLabel = b.effective_status === 'full' ? ' [ĐẦY]' : (b.effective_status === 'maintenance' ? ' [BẢO TRÌ]' : '');
        return `<option value="${b.id}">${b.id} — ${this._esc(b.area_name)}${stLabel}</option>`;
      })
      .join('');
    if (prevVal && sorted.some((b) => b.id === prevVal)) {
      this.simBinSelect.value = prevVal;
    } else if (targetId) {
      this.simBinSelect.value = targetId;
    }
  }

  _renderMapOverlay(d) {
    const parts = [];
    const targetId = d.target_bin?.id || null;
    const groupColors = {
      tai_che: '#3b7f99',
      huu_co: '#63945c',
      nguy_hai: '#bd594d',
      rac_con_lai: '#828a82',
    };
    const groupOrder = Object.keys(groupColors);

    if (d.found && Array.isArray(d.path_points) && d.path_points.length >= 2) {
      const ptsStr = d.path_points.map((point) => String(point[0]) + ',' + String(point[1])).join(' ');
      parts.push('<polyline class="cr-route-glow" points="' + ptsStr + '"></polyline>');
      parts.push('<polyline class="cr-route-line" points="' + ptsStr + '"></polyline>');
    }

    (d.all_bins || []).forEach((bin) => {
      const x = Number(bin.x);
      const y = Number(bin.y);
      const isTarget = bin.id === targetId;
      const isUnavailable = bin.effective_status !== 'active';
      const acceptedGroups = new Set(Array.isArray(bin.waste_types) ? bin.waste_types : []);

      parts.push('<g class="cr-bin-marker' + (isTarget ? ' is-target' : '') + (isUnavailable ? ' is-unavailable' : '') + '">');
      parts.push('<title>' + this._esc(bin.id + ' · ' + bin.name + ' · ' + acceptedGroups.size + ' nhóm tiếp nhận') + '</title>');

      if (isTarget) {
        parts.push('<rect class="cr-pulse-square" x="' + (x - 16) + '" y="' + (y - 16) + '" width="32" height="32" rx="4"></rect>');
      }

      parts.push('<rect class="cr-bin-shell" x="' + (x - 11) + '" y="' + (y - 11) + '" width="22" height="22" rx="3"></rect>');
      groupOrder.forEach((group, index) => {
        const cellX = x - 7 + (index % 2) * 8;
        const cellY = y - 7 + Math.floor(index / 2) * 8;
        const fill = acceptedGroups.has(group) ? groupColors[group] : '#e5e8e1';
        parts.push('<rect class="cr-bin-cell" x="' + cellX + '" y="' + cellY + '" width="7" height="7" fill="' + fill + '"></rect>');
      });
      parts.push('<rect class="cr-bin-frame" x="' + (x - 11) + '" y="' + (y - 11) + '" width="22" height="22" rx="3"></rect>');

      if (isUnavailable) {
        parts.push('<line class="cr-bin-status-underlay" x1="' + (x - 8) + '" y1="' + (y - 8) + '" x2="' + (x + 8) + '" y2="' + (y + 8) + '"></line>');
        parts.push('<line class="cr-bin-status-underlay" x1="' + (x + 8) + '" y1="' + (y - 8) + '" x2="' + (x - 8) + '" y2="' + (y + 8) + '"></line>');
        parts.push('<line class="cr-bin-status-cross" x1="' + (x - 8) + '" y1="' + (y - 8) + '" x2="' + (x + 8) + '" y2="' + (y + 8) + '"></line>');
        parts.push('<line class="cr-bin-status-cross" x1="' + (x + 8) + '" y1="' + (y - 8) + '" x2="' + (x - 8) + '" y2="' + (y + 8) + '"></line>');
      }

      if (isTarget) {
        const labelX = Math.min(1010, Math.max(10, x - 52));
        const labelY = y > 55 ? y - 36 : y + 18;
        parts.push(
          '<g transform="translate(' + labelX + ', ' + labelY + ')">' +
          '<rect rx="6" ry="6" width="118" height="24" fill="#15803d" stroke="#ffffff" stroke-width="1.5"></rect>' +
          '<text x="59" y="16" text-anchor="middle" fill="#ffffff" font-size="12" font-weight="700" font-family="system-ui,sans-serif">Thùng ' + this._esc(bin.id) + ' (~' + this._esc(bin.distance_m) + 'm)</text>' +
          '</g>'
        );
      }

      parts.push('</g>');
    });

    const ux = d.user_pos.x;
    const uy = d.user_pos.y;
    parts.push('<circle class="cr-user-pulse" cx="' + ux + '" cy="' + uy + '" r="15"></circle>');
    parts.push('<circle class="cr-user-marker" cx="' + ux + '" cy="' + uy + '" r="8.5"></circle>');
    const userLabelX = Math.min(1015, Math.max(8, ux - 48));
    const userLabelY = uy > 45 ? uy - 33 : uy + 14;
    parts.push(
      '<g transform="translate(' + userLabelX + ', ' + userLabelY + ')">' +
      '<rect rx="6" ry="6" width="104" height="22" fill="#1e3a8a" stroke="#ffffff" stroke-width="1.5"></rect>' +
      '<text x="52" y="15" text-anchor="middle" fill="#ffffff" font-size="11.5" font-weight="700" font-family="system-ui,sans-serif">Bạn (' + Math.round(ux) + ', ' + Math.round(uy) + ')</text>' +
      '</g>'
    );

    this.svgEl.innerHTML = parts.join('');
  }
  _renderInfoPanel(d) {
    // Hiển thị cảnh báo nếu hệ thống vừa tự động bỏ qua thùng gần hơn bị ĐẦY / BẢO TRÌ / thiếu ngăn
    const skipped = d.skipped_nearby || [];
    const brokenOrFull = skipped.filter((s) => s.reason_code === 'full' || s.reason_code === 'maintenance');
    const missingType = skipped.filter((s) => s.reason_code === 'missing_type');

    const alerts = [];
    if (brokenOrFull.length > 0) {
      alerts.push(
        `<div class="cr-skip-alert">` +
        `<strong>⚠️ Đã tự động né thùng quá tải/bảo trì gần bạn:</strong><br>` +
        brokenOrFull.map((s) => `• ${this._esc(s.reason)}`).join('<br>') +
        `</div>`
      );
    } else if (missingType.length > 0) {
      alerts.push(
        `<div class="cr-skip-alert" style="background:#eff6ff;border-color:#bfdbfe;color:#1e40af;">` +
        `<strong>ℹ️ Lưu ý phân loại đúng ngăn:</strong> ${this._esc(missingType[0].reason)} nên hệ thống chỉ đường tới điểm thu gom gần nhất có đủ ngăn phù hợp.` +
        `</div>`
      );
    }
    this.skippedWrap.innerHTML = alerts.join('');

    if (!d.found || !d.target_bin) {
      this.resultBox.innerHTML = `<div style="color:#991b1b;font-weight:600;">${this._esc(d.message || 'Không tìm thấy thùng khả dụng.')}</div>`;
      return;
    }

    const tb = d.target_bin;
    const wgNames = {
      tai_che: 'Rác tái chế',
      huu_co: 'Rác hữu cơ',
      nguy_hai: 'Rác nguy hại',
      rac_con_lai: 'Rác còn lại',
    };
    const stepsHtml = (d.steps || []).map((s) => `<li>${this._esc(s)}</li>`).join('');
    const altHtml = (d.alternatives || []).length
      ? `<div style="margin-top:10px;font-size:12px;color:#64748b;">Thùng dự phòng gần tiếp theo: ` +
        d.alternatives.map((a) => `<strong>${a.id}</strong> (${this._esc(a.area_name)} — ~${a.distance_m}m)`).join(', ') +
        `</div>`
      : '';

    this.resultBox.innerHTML = `
      <div style="font-size:12px;font-weight:700;color:#0f766e;text-transform:uppercase;letter-spacing:0.03em;">
        Thùng rác phù hợp gần nhất
      </div>
      <div style="font-size:17px;font-weight:700;color:#0f172a;margin-top:2px;">
        🎯 ${this._esc(tb.name)}
      </div>
      <div style="font-size:13px;color:#475569;margin-top:3px;">
        Vật thể: <strong>${this._esc(d.waste_label || wgNames[d.waste_group] || d.waste_group)}</strong>
        · Nhóm: <strong>${this._esc(wgNames[d.waste_group] || d.waste_group)}</strong>
      </div>

      <div class="cr-metrics">
        <div class="cr-metric">
          <strong>~${tb.distance_m} m</strong>
          <span>Quãng đường (${tb.distance_px} px)</span>
        </div>
        <div class="cr-metric">
          <strong>~${tb.walk_minutes} phút</strong>
          <span>Thời gian đi bộ</span>
        </div>
        <div class="cr-metric">
          <strong>(${tb.x}, ${tb.y})</strong>
          <span>Tọa độ thùng đích</span>
        </div>
      </div>

      <div style="font-size:13.5px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:9px 11px;border-radius:8px;margin-bottom:10px;">
        <strong>📋 Cách bỏ rác:</strong> ${this._esc(tb.instruction)}
      </div>

      <div style="font-size:13px;font-weight:700;color:#334155;">🚶 Lộ trình di chuyển trên sơ đồ:</div>
      <ol class="cr-steps">${stepsHtml}</ol>
      ${altHtml}
    `;
  }

  _esc(s) {
    const d = document.createElement('div');
    d.textContent = String(s ?? '');
    return d.innerHTML;
  }
}

window.CampusRouteWidget = CampusRouteWidget;
