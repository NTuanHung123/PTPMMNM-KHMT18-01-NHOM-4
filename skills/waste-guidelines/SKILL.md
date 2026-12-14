---
name: waste-guidelines
description: >-
  Architectural and coding house rules for the open-source campus waste AI
  and Dijkstra routing project across Python/PyTorch/FastAPI, MySQL 9-table
  schema, PHP 2-phase backend, and OSS repository hygiene. Use when designing,
  implementing, or refactoring any code in ai/, database/, web/, or root OSS
  documentation.
---

# Campus Waste OSS Development Guidelines

These are the mandatory architectural and code quality rules for this
repository. Follow them alongside [waste-security](../waste-security/SKILL.md)
and [waste-git](../waste-git/SKILL.md).

## Core Architectural Boundaries

1. **Strict separation between AI recognition and location rules:**
   - The AI service (`ai/`) predicts only **one of 4 waste classes**:
     `tai_che`, `huu_co`, `nguy_hai`, `rac_con_lai` (plus uncertainty flags).
   - Never hardcode bin colors, campus zone IDs (`Z1`-`Z18`), or routing logic
     inside Python models or `/predict` responses.
   - All bin availability, location rules (`classification_rules`), and paths
     belong exclusively to MySQL + PHP (`WasteRoutingService` and
     `DijkstraRouter`).
2. **Two-phase user flow (do not merge into one blind step):**
   - Phase 1 (`api/recognize.php`): validate upload, call FastAPI `/predict`,
     return prediction + probabilities + `uncertain` flag so the user can
     confirm, override, or pick `"Không rõ"`.
   - Phase 2 (`api/route.php`): accept `request_uuid` + `location_id` +
     `confirmed_waste_code`, upsert `recognition_logs`, look up rules, and run
     Dijkstra if needed. Changing location after recognition calls Phase 2 only.

## Domain Reference Guides

- **AI, TACO Dataset & FastAPI rules:** see
  [ai-and-data.md](./guidelines/ai-and-data.md) for the 60-class TACO mapping,
  `cat_id = 58` exclusion, `image_id` Group Split, ROI cropping, Macro F1
  selection, and `/predict` uncertainty calibration (`confidence < 0.55` or
  `margin < 0.15`).
- **MySQL 9-Table Schema & PHP Backend rules:** see
  [php-and-db.md](./guidelines/php-and-db.md) for digitization of `vi tri.png`
  (`Z1`-`Z18`, `B01`-`B18`), `MAP_METERS_PER_UNIT` scaling, `"Không rõ"`
  fallback, and `DijkstraRouter` consistency.

## Open-Source Repository Hygiene

- Keep `LICENSE`, `README.md`, `CONTRIBUTING.md`, `.env.example`, and
  `.gitignore` up to date whenever new dependencies, environment variables, or
  data licenses are introduced.
- Pin Python dependencies in `ai/requirements.txt` and document exact setup
  commands in [HUONG_DAN_CAI_DAT.md](../../HUONG_DAN_CAI_DAT.md).
- Preserve existing docstrings and comments unrelated to your change; comment
  the non-obvious *why*, never narrate the *what*.

## Plain ASCII Punctuation

- In git commit messages, PR titles, code identifiers, SQL identifiers, and
  JSON keys, use **plain ASCII punctuation only**:
  - Use `-` or `--` instead of em/en dashes (`—`, `–`).
  - Use straight quotes `'` and `"` instead of curly quotes.
  - Use `...` instead of the ellipsis character (`…`).
- User-facing Vietnamese copy in UI/docs may use UTF-8 Vietnamese diacritics,
  while keeping code keys (`tai_che`, `huu_co`, `nguy_hai`, `rac_con_lai`,
  `Z1`..`Z18`, `B01`..`B18`) strictly ASCII snake_case/alphanumeric.
