/**
 * Reusable Multi-Object Waste Inspector Widget
 * Renders polygon Masks, Bounding Boxes, Label pills, Treatment Stats, and Object List.
 */
class TacoInspectorWidget {
  constructor(containerEl, options = {}) {
    this.container = containerEl;
    this.onSelectWasteGroup = options.onSelectWasteGroup || null;
    this.onClose = options.onClose || null;

    this.state = {
      showMask: true,
      showBox: true,
      showLabels: true,
      labelMode: 'detail', // 'detail' | 'group' | 'treatment'
      activeIndex: null,
      imageUrl: null,
      analysis: null,
    };

    this._buildDom();
  }

  _buildDom() {
    this.container.innerHTML = `
      <div class="taco-inspector" style="display:none;">
        <div class="ti-header">
          <div>
            <h3 class="ti-title" data-role="title">Ảnh #—</h3>
            <div class="ti-subtitle" data-role="subtitle">Kích thước: — · Môi trường: —</div>
          </div>
          <div class="ti-header-actions">
            <button type="button" class="ti-icon-btn" data-role="closeBtn" title="Ẩn bảng phân tích">✕</button>
          </div>
        </div>

        <div class="ti-body">
          <div class="ti-left">
            <div class="ti-toolbar">
              <label class="ti-check">
                <input type="checkbox" data-role="chkMask" checked>
                <span>Vùng cắt (Mask)</span>
              </label>
              <label class="ti-check">
                <input type="checkbox" data-role="chkBox" checked>
                <span>Khung bao (Box)</span>
              </label>
              <label class="ti-check">
                <input type="checkbox" data-role="chkLabel" checked>
                <span>Hiện tên</span>
              </label>
              <select class="ti-select" data-role="selMode" aria-label="Chế độ hiển thị tên">
                <option value="detail">Tên chi tiết</option>
                <option value="group">Nhóm vật thể</option>
                <option value="treatment">Nhóm xử lý rác</option>
              </select>
            </div>

            <div class="ti-stage-outer">
              <div class="ti-stage" data-role="stage">
                <img data-role="img" alt="Ảnh phân tích rác thải">
                <svg class="ti-svg" data-role="svg" preserveAspectRatio="none"></svg>
                <div class="ti-labels-layer" data-role="labelsLayer"></div>
              </div>
            </div>
          </div>

          <div class="ti-right">
            <div class="ti-section-title">Thống kê xử lý rác trong ảnh</div>
            <div data-role="statsList"></div>

            <div class="ti-section-title" style="margin-top:18px;" data-role="objHeading">Danh sách vật thể (0)</div>
            <div data-role="objList"></div>
          </div>
        </div>
      </div>
    `;

    this.rootEl = this.container.querySelector('.taco-inspector');
    this.titleEl = this.container.querySelector('[data-role="title"]');
    this.subtitleEl = this.container.querySelector('[data-role="subtitle"]');
    this.imgEl = this.container.querySelector('[data-role="img"]');
    this.svgEl = this.container.querySelector('[data-role="svg"]');
    this.labelsLayer = this.container.querySelector('[data-role="labelsLayer"]');
    this.statsList = this.container.querySelector('[data-role="statsList"]');
    this.objHeading = this.container.querySelector('[data-role="objHeading"]');
    this.objList = this.container.querySelector('[data-role="objList"]');

    this.container.querySelector('[data-role="chkMask"]').addEventListener('change', (e) => {
      this.state.showMask = e.target.checked;
      this._renderOverlays();
    });
    this.container.querySelector('[data-role="chkBox"]').addEventListener('change', (e) => {
      this.state.showBox = e.target.checked;
      this._renderOverlays();
    });
    this.container.querySelector('[data-role="chkLabel"]').addEventListener('change', (e) => {
      this.state.showLabels = e.target.checked;
      this._renderOverlays();
    });
    this.container.querySelector('[data-role="selMode"]').addEventListener('change', (e) => {
      this.state.labelMode = e.target.value;
      this._renderOverlays();
    });
    this.container.querySelector('[data-role="closeBtn"]').addEventListener('click', () => {
      this.rootEl.style.display = 'none';
      if (this.onClose) this.onClose();
    });
  }

  render(imageUrl, analysis) {
    this.state.imageUrl = imageUrl;
    this.state.analysis = analysis;
    this.state.activeIndex = null;

    this.rootEl.style.display = 'block';
    this.titleEl.textContent = analysis.title || 'Ảnh phân tích';
    this.subtitleEl.textContent = `Kích thước: ${analysis.width} × ${analysis.height} px · Môi trường: ${analysis.environment || 'Ngoài trời'}`;

    this.imgEl.src = imageUrl;
    this.svgEl.setAttribute('viewBox', `0 0 ${analysis.width} ${analysis.height}`);

    this._renderStats();
    this._renderObjectList();
    this._renderOverlays();
  }

  _getLabelForObject(obj) {
    if (this.state.labelMode === 'group') return obj.group_detail;
    if (this.state.labelMode === 'treatment') return obj.treatment_label;
    return obj.name_detail;
  }

  _formatArea(px2) {
    return Number(px2 || 0).toLocaleString('vi-VN') + ' px²';
  }

  _setActiveObject(idx, triggerCallback = false) {
    this.state.activeIndex = idx;
    this._renderOverlays();
    const cards = this.objList.querySelectorAll('.ti-obj-card');
    cards.forEach((c) => {
      c.classList.toggle('is-active', Number(c.dataset.idx) === idx);
    });

    if (triggerCallback && idx !== null && this.onSelectWasteGroup && this.state.analysis) {
      const obj = this.state.analysis.objects[idx];
      if (obj) {
        this.onSelectWasteGroup(obj.waste_group, obj.name_detail);
      }
    }
  }

  _renderOverlays() {
    const analysis = this.state.analysis;
    if (!analysis) return;

    const W = Math.max(1, analysis.width);
    const H = Math.max(1, analysis.height);
    const svgParts = [];
    this.labelsLayer.innerHTML = '';

    (analysis.objects || []).forEach((obj, i) => {
      const isActive = this.state.activeIndex === i;
      const color = obj.color || '#38bdf8';

      // 1. Polygon segmentation masks
      if (this.state.showMask && Array.isArray(obj.segmentation)) {
        obj.segmentation.forEach((poly) => {
          if (!Array.isArray(poly) || poly.length < 6) return;
          const pts = [];
          for (let k = 0; k < poly.length - 1; k += 2) {
            pts.push(`${poly[k]},${poly[k + 1]}`);
          }
          const fillOp = isActive ? '0.52' : '0.26';
          const sw = isActive ? '2.6' : '1.6';
          svgParts.push(
            `<polygon class="ti-mask-poly" data-idx="${i}" points="${pts.join(' ')}" ` +
            `fill="${color}" fill-opacity="${fillOp}" stroke="${color}" stroke-width="${sw}" ` +
            `vector-effect="non-scaling-stroke"></polygon>`
          );
        });
      }

      // 2. Bounding box
      if (this.state.showBox && Array.isArray(obj.bbox) && obj.bbox.length === 4) {
        const [bx, by, bw, bh] = obj.bbox;
        const sw = isActive ? '2.8' : '1.8';
        svgParts.push(
          `<rect class="ti-box-rect" data-idx="${i}" x="${bx}" y="${by}" width="${bw}" height="${bh}" ` +
          `fill="none" stroke="${color}" stroke-width="${sw}" vector-effect="non-scaling-stroke"></rect>`
        );
      }

      // 3. Crisp HTML label pill
      if (this.state.showLabels && Array.isArray(obj.bbox) && obj.bbox.length === 4) {
        const [bx, by] = obj.bbox;
        const leftPct = Math.min(84, Math.max(0.5, (bx / W) * 100));
        const topPct = Math.min(96, Math.max(0.5, (by / H) * 100));
        const pill = document.createElement('div');
        pill.className = 'ti-label-pill' + (topPct < 4.5 ? ' inside-top' : '') + (isActive ? ' is-active' : '');
        pill.style.left = leftPct + '%';
        pill.style.top = topPct + '%';
        pill.style.background = color;
        pill.textContent = this._getLabelForObject(obj);
        pill.addEventListener('mouseenter', () => this._setActiveObject(i, false));
        pill.addEventListener('mouseleave', () => this._setActiveObject(null, false));
        pill.addEventListener('click', () => this._setActiveObject(i, true));
        this.labelsLayer.appendChild(pill);
      }
    });

    this.svgEl.innerHTML = svgParts.join('');
    this.svgEl.querySelectorAll('[data-idx]').forEach((el) => {
      const idx = Number(el.getAttribute('data-idx'));
      el.addEventListener('mouseenter', () => this._setActiveObject(idx, false));
      el.addEventListener('mouseleave', () => this._setActiveObject(null, false));
      el.addEventListener('click', () => this._setActiveObject(idx, true));
    });
  }

  _renderStats() {
    const stats = this.state.analysis?.treatment_stats || [];
    this.statsList.innerHTML = '';
    if (!stats.length) {
      this.statsList.innerHTML = '<div style="color:#64748b;font-size:13px;">Không phát hiện vật thể rác.</div>';
      return;
    }
    stats.forEach((st) => {
      const row = document.createElement('div');
      row.className = 'ti-stat-row';
      row.title = 'Bấm để xem hướng dẫn thùng rác cho nhóm này';
      row.innerHTML = `
        <span>${this._escape(st.label)}</span>
        <span class="ti-stat-count">${st.count}</span>
      `;
      row.addEventListener('click', () => {
        if (this.onSelectWasteGroup) {
          this.onSelectWasteGroup(st.waste_group, st.label);
        }
      });
      this.statsList.appendChild(row);
    });
  }

  _renderObjectList() {
    const objs = this.state.analysis?.objects || [];
    this.objHeading.textContent = `Danh sách vật thể (${objs.length})`;
    this.objList.innerHTML = '';

    objs.forEach((obj, i) => {
      const card = document.createElement('div');
      card.className = 'ti-obj-card';
      card.dataset.idx = String(i);
      card.title = 'Di chuột để soi vị trí trên ảnh · Bấm để xem thùng rác cần bỏ';
      const confPct = typeof obj.confidence === 'number' ? ` · Tin cậy ${Math.round(obj.confidence * 100)}%` : '';
      card.innerHTML = `
        <div class="ti-obj-top">
          <div class="ti-obj-name">
            <span class="ti-dot" style="background:${obj.color}"></span>
            <span>${this._escape(obj.name_detail)}</span>
          </div>
          <div class="ti-obj-area">${this._formatArea(obj.area_px2)}</div>
        </div>
        <div class="ti-obj-sub">
          Nhóm: <strong>${this._escape(obj.group_detail)}</strong> · ${this._escape(obj.treatment_label)}${confPct}
        </div>
      `;
      card.addEventListener('mouseenter', () => this._setActiveObject(i, false));
      card.addEventListener('mouseleave', () => this._setActiveObject(null, false));
      card.addEventListener('click', () => this._setActiveObject(i, true));
      this.objList.appendChild(card);
    });
  }

  _escape(str) {
    const d = document.createElement('div');
    d.textContent = String(str ?? '');
    return d.innerHTML;
  }
}

window.TacoInspectorWidget = TacoInspectorWidget;
