---
name: waste-oss-delivery
description: >-
  Manage open-source packaging, license compliance, GitHub team collaboration
  templates, CI checks, Docker Compose setup, and model weight distribution via
  GitHub Releases. Use when adding LICENSE/CONTRIBUTING/PR templates, setting
  up .github/workflows/ci.yml, packaging Dockerfile/docker-compose.yml, or
  verifying clean-clone OSS delivery.
---

# Campus Waste OSS Packaging, CI & Team Delivery

These house rules govern open-source packaging, automated CI checks, and
multi-contributor GitHub collaboration for this repository.

## 1. License & Attribution Compliance

- Keep a root `LICENSE` file (MIT or Apache-2.0 for project source code).
- Before adding any Python (`ai/requirements.txt`), PHP, or JS library, verify
  its license is compatible with the project `LICENSE` (reject copyleft GPL
  contamination unless explicitly approved by the team).
- Maintain attribution and license disclosures for third-party assets in
  `README.md` or `docs/LICENSES.md`:
  - **TACO dataset** (`TACO-master.zip`): cite Proenca & Simoes (2020) and keep
    only extra images (`data_extra/`) from team photos or open-licensed
    sources.
  - **Pretrained weights** (`torchvision` ImageNet backbones) and **Leaflet**.

## 2. Team GitHub Templates & Ownership

- Maintain standard community/team templates so every contributor follows the
  same workflow:
  - `CONTRIBUTING.md`: setup steps, branch naming (`dev-*`, `main-*`), commit
    format from [waste-git](../waste-git/SKILL.md), and pre-PR checks.
  - `.github/PULL_REQUEST_TEMPLATE.md`: requires *Why*, *Repro/Test Steps*,
    *Checks Run*, and confirmation that no secrets or raw datasets are staged.
  - `.github/ISSUE_TEMPLATE/`: separate bug report and dataset/bin-rule issue
    templates.
  - `.github/CODEOWNERS`: assign clear module reviewers across `ai/`,
    `database/`, `web/`, and `skills/`.

## 3. Automated CI Checks (`.github/workflows/ci.yml`)

Every push or pull request targeting `dev` or `main` must pass automated CI:
1. **Python / AI tests:** `pytest ai/tests/` and syntax/import checks on
   `ai/*.py`.
2. **PHP & Routing tests:** `php -l` across all `web/**/*.php` files and unit
   tests for `DijkstraRouter` and `WasteRoutingService`.
3. **Database & Graph sanity:** validate `database/migrations/001_schema.sql`
   and `database/seed/001_campus_seed.sql` apply cleanly on a fresh MySQL
   container and pass graph connectivity.
4. **Secret & Hygiene scan:** fail if `.env`, real credentials, `storage/uploads/`
   files, or raw `*.pth` weights are tracked in git.

## 4. Docker Packaging & Model Distribution

- Package `mysql`, `ai-service`, and `php-web` in `docker-compose.yml` using an
  internal network; expose only the web port (`8080`) publicly in production
  profiles.
- Never commit large trained checkpoints (`ai/models/*.pth`) directly into git
  history. Publish tagged `waste_4class_best.pth` binaries via **GitHub
  Releases** (with SHA256 checksum) and document the download step in
  [HUONG_DAN_CAI_DAT.md](../../HUONG_DAN_CAI_DAT.md).

## Verification Gate

- Clone the repository into a fresh directory/container, follow
  [HUONG_DAN_CAI_DAT.md](../../HUONG_DAN_CAI_DAT.md), run `docker compose up -d
  --build`, and confirm `/health`, `/api/health.php`, and CI checks pass
  without undocumented manual tweaks.
