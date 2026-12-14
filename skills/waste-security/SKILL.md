---
name: waste-security
description: >-
  Enforce mandatory security controls for PHP image uploads, MySQL queries,
  internal FastAPI communication, Admin authentication/CSRF, XSS prevention,
  embeddable iframe headers, and OSS secret hygiene. Use when writing or
  auditing any API endpoint, file upload, auth flow, SQL query, or Docker/env
  configuration.
---

# Campus Waste Security Rules

Every security rule below is mandatory. A violation is a merge blocker.

## 1. Image Upload Security (`web/api/recognize.php`)

- **Never trust client headers or extensions:** do not rely on `$_FILES['type']`
  or filename suffix alone.
- **Inspect actual file content:** validate every uploaded file with both
  `finfo_file(FILEINFO_MIME_TYPE)` and `getimagesize()`. Accept only valid
  `image/jpeg`, `image/png`, or `image/webp` within `<= 5MB`.
- **Safe storage & cleanup:**
  - Rename files to a random UUID + canonical extension derived from the
    detected MIME type.
  - Store uploads **outside webroot** (`UPLOAD_STORAGE_DIR`, e.g.
    `storage/uploads/`). If placed under `web/` during local dev, explicitly
    block script execution in server config.
  - Enforce periodic TTL cleanup so disk usage cannot grow unbounded.

## 2. Database & Injection Safety

- Use **PDO Prepared Statements** with bound parameters for 100% of queries.
  Never interpolate `$_GET`, `$_POST`, or JSON fields into SQL strings.
- Enforce `UNIQUE` on `recognition_logs.request_uuid` to prevent replay/double-
  click log flooding.

## 3. Internal AI Service Isolation & Abuse Prevention

- Bind FastAPI to `127.0.0.1:8001` (host mode) or private Docker network (do
  not expose port `8001` publicly in production `docker-compose.yml`).
- Require `X-Internal-Token` header matching `INTERNAL_AI_TOKEN` between PHP
  and FastAPI when configured.
- Enforce per-IP/session rate limiting on `/api/recognize.php` and max payload
  checks in FastAPI `/predict` to protect CPU/RAM from DoS.

## 4. Admin Authentication & CSRF (`/admin/index.php`)

- Store admin credentials in `admins` using `password_hash()` (bcrypt/argon2)
  and verify with `password_verify()`. Never ship default plaintext passwords
  in committed code.
- Call `session_regenerate_id(true)` on login; set `HttpOnly`, `SameSite=Lax`
  (and `Secure` under HTTPS) on session cookies.
- Validate a per-session **CSRF token** on every state-changing Admin request
  (bin status, blocked road edge, rule update, feedback resolution).

## 5. XSS & Iframe Embedding

- Escape all dynamic values rendered in HTML or render via `textContent` in JS
  (especially user feedback notes, location names, and guide text).
- On `web/embed.php`, set explicit `Content-Security-Policy: frame-ancestors`
  from an allowed-origin whitelist instead of disabling frame protection globally.

## 6. Open-Source Secret Hygiene

- Never commit `.env`, database passwords, `INTERNAL_AI_TOKEN`, or session keys.
- Maintain `.env.example` with placeholder values only.
