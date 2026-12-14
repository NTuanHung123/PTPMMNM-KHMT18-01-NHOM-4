---
name: waste-web-guidelines
description: >-
  Frontend, UX, and Leaflet map conventions for web/index.php, web/embed.php,
  and web/assets/: desktop 2-column and mobile 3-tab layouts, L.CRS.Simple map
  rendering on vi tri.png, frontend request_uuid generation, two-phase UI state,
  and XSS-safe DOM updates. Use when editing frontend PHP, HTML, CSS, or JS.
---

# Campus Waste Web & Leaflet Guidelines

These rules govern `web/index.php`, `web/embed.php`, and `web/assets/`.

## 1. Responsive Layout Contract

- **Desktop (>= 992px):** two-column layout.
  - Left column: zone selector (`Z1`-`Z18`), camera/file/drag-drop upload +
    quick-pick 4 waste groups, Phase 1 AI confidence & confirmation panel,
    disposal guide + target bin info, and feedback form.
  - Right column: interactive Leaflet campus map.
- **Mobile (< 992px):** three-tab layout (`Nhận diện`, `Bản đồ`, `Cẩm nang`).
  - Always invoke `map.invalidateSize()` when switching to the `Bản đồ` tab so
    Leaflet tiles/overlays never render clipped or blank.

## 2. Leaflet `L.CRS.Simple` Map Rules

- Render `vi tri.png` via `L.imageOverlay(imageUrl, [[0, 0], [height, width]])`
  using `L.CRS.Simple`.
- Display clear visual layers for:
  - 18 campus zones (`Z1`-`Z18`)
  - 18 bin clusters (`B01`-`B18`) colored by waste type and badged by status
    (`active`, `full`, `maintenance`)
  - Blocked road edges (`is_blocked = 1`) as distinct dashed red lines
  - Active Dijkstra route polyline + start/target markers + distance (meters)
    and estimated walking time

## 3. Two-Phase Client State & Idempotency

- Generate `request_uuid = crypto.randomUUID()` on the client once per new
  image submission; disable submit controls while a request is in flight.
- When `uncertain === true`, highlight the warning banner and prompt the user
  to confirm, retake closer to one item, or pick manually.
- When the user clicks `"Không rõ"`, show a compact 2-3 question helper before
  sending the fallback choice to `/api/route.php`.
- When the user changes `location_id` after recognition, keep
  `confirmed_waste_code` and call `/api/route.php` directly (never re-upload or
  re-call `/api/recognize.php`).

## 4. DOM Safety & Embed Widget (`web/embed.php`)

- Insert dynamic strings from APIs using `textContent` (or strict HTML
  escaping); never pass API strings into `innerHTML`.
- Keep `web/embed.php` lightweight (accepting `?location_id=...&waste_code=...`
  or compact upload), link out to the full map in `index.php`, and set
  `Content-Security-Policy: frame-ancestors ...` per [waste-security](../waste-security/SKILL.md).
