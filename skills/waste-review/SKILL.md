---
name: waste-review
description: >-
  Review code changes, pull requests, datasets, and architectural specs for
  correctness, data-leakage prevention, two-phase API consistency, Dijkstra edge
  cases, and OSS readiness. Use when reviewing a PR, auditing an implementation
  against the project spec, or running a pre-merge self-review.
---

# Campus Waste OSS Review Process

Apply this checklist whenever reviewing code or diffs before merging into `dev`
or `main`. Report findings grouped by severity (`blocker`, `major`, `nit`) with
exact file paths and reproduction steps.

## 1. Architecture & Spec Conformance

- **No AI/business coupling:** Does `ai/` ever hardcode bin colors, campus
  zone IDs (`Z1`-`Z18`), or routing logic? (Blocker if yes.)
- **Two-phase contract intact:** Does Phase 1 (`recognize.php`) stop for user
  confirmation before Phase 2 (`route.php`) logs and computes the path? Does
  switching `location_id` after recognition skip calling FastAPI?
- **`"Không rõ"` and `no_bin_available`:** Are both handled cleanly without
  SQL errors or empty UI states?

## 2. AI & Data Integrity

- **Zero TACO leakage:** Did `prepare_dataset.py` split by `image_id` *before*
  cropping ROIs? Is `cat_id = 58` excluded?
- **No domain-shift blindness:** Does `app.py` handle full-frame photos via
  `detector_roi.py` or calibrated crop, and check both `confidence` and
  `margin` before clearing `uncertain`?
- **Honest reporting:** Are evaluation metrics measured on an untouched `test`
  split with a real `waste_4class_best.pth` checkpoint (never demo fallback)?

## 3. Database & Dijkstra Correctness

- Does `DijkstraRouter` filter `is_blocked = 0` and `status = 'active'`?
- When routing to another zone, does it verify bin compatibility with that
  destination zone's rules/bin type?
- Are distances converted to meters (`MAP_METERS_PER_UNIT`) before calculating
  walking time?

## 4. Security & OSS Hygiene

- Run the checks from [waste-security](../waste-security/SKILL.md) (upload magic
  bytes, outside-webroot storage, PDO prepared statements, Admin CSRF, XSS,
  `CSP frame-ancestors` on `embed.php`).
- Verify [waste-git](../waste-git/SKILL.md): why-first commit message, failing
  test before bug fix, no secrets, no raw dataset/upload commits, no AI
  `Co-authored-by` trailers.

## Review Output Format

1. **Blockers** (must fix before merge: security holes, data leakage, broken
   routing, missing failing-first test for a bug fix).
2. **Majors** (should fix: spec mismatch, missing edge-case handling, missing
   license/env documentation).
3. **Nits** (style, naming, clarity).
4. **Verification observed** (exact commands run and outputs seen; never claim
   checks passed unless actually executed after the final edit).
