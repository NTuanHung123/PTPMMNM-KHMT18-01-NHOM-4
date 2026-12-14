---
name: waste-stable-policy
description: >-
  Define what changes are allowed on the stable main branch versus the dev
  branch: backward compatibility of the 9-table schema and JSON contracts,
  mandatory E2E verification, honest model/demo-mode separation, and simulated
  map-data disclosure. Use when preparing a fix for main, changing API or DB
  contracts, or releasing a demo build.
---

# Campus Waste Stable Branch Policy (`main`)

`main` is the clean, reproducible release and defense-demo branch. Experimental
work belongs on `dev` or feature branches.

## What Is Allowed on `main`

- Tested bug fixes (`[FIX]`) with a regression test that failed before the fix.
- Security patches (`[SEC]`) following [waste-security](../waste-security/SKILL.md).
- Verified documentation (`[DOC]`), seed corrections, and tested releases
  merged from `dev` after passing all 6 E2E scenarios.

## What Is Forbidden on `main`

1. **Breaking API or Schema Contracts:**
   - Do not rename or drop JSON keys on `/predict` (`waste_code`, `name_vi`,
     `confidence`, `uncertain`, `probabilities`, `model_version`) or `/api/route.php`.
   - Do not alter existing MySQL tables in-place without an additive,
     backward-compatible migration script (`002_*.sql`).
2. **Untested AI or Demo Fallback Misrepresentation:**
   - Never default `AI_ALLOW_UNTRAINED_DEMO=1` in production/release configs.
   - Never merge or report accuracy figures produced by the demo fallback;
     `main` release docs must report metrics only from a trained
     `waste_4class_best.pth` evaluated on the held-out `test` split.
3. **Unverified Map Data Claims:**
   - Because `vi tri.png` (`Z1`-`Z18`, `B01`-`B18`) contains **simulated**
     locations and bin types, keep that disclosure intact in `database/seed/`
     and docs until field verification at Dai Nam University is recorded.

## Pre-Release Verification Gate

Before tagging or merging into `main`, verify on a clean Ubuntu/WSL2 or Docker
Compose run (see [HUONG_DAN_CAI_DAT.md](../../HUONG_DAN_CAI_DAT.md)):
1. `GET /health` returns `model_loaded: true`, `demo_mode: false`.
2. `GET /api/health.php` returns `db: ok`, `ai_service: ok`.
3. All 6 E2E scenarios pass (standard `tai_che`, location-switch `Z11` -> `Z9`,
   `full`/`maintenance` bin reroute, `is_blocked = 1` detour, `uncertain`/invalid
   upload/`"Không rõ"`, and desktop/mobile/`embed.php`).
