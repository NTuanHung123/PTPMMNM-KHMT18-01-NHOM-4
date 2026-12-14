---
name: waste-git
description: >-
  Project git conventions for the open-source campus waste AI and routing
  repository: commit message format ([TAG] scope: summary, a why-first body,
  reference trailers), target branches, branch naming, and pull request
  hygiene. Use when writing or amending a commit message, choosing the branch a
  fix or feature goes to, or opening or updating a pull request on this repo.
---

# Campus Waste OSS git conventions

These conventions apply to every commit and pull request on this repository
(main, development branches, and contributor forks). They are house rules, not
general git advice.

## Commit message

A commit message is a header `[TAG] scope: summary`, a blank line, a body that
says **why** the change is made, and reference trailers last, one per line.

Good example:

```text
[FIX] routing: skip blocked road edges when campus bins are full

Steps to reproduce:
- Mark cluster B09 at Z9 (Canteen) as full in admin
- Mark the direct road edge from Z9 to Z8 as blocked
- Request a route for nguy_hai from Z9

Dijkstra still returned the direct Z9-Z8 path or failed with
no_bin_available instead of taking the detour road.

The edge query in DijkstraRouter loaded all edges from road_edges
without filtering is_blocked = 0, so disabled edges kept their weight.

After this commit, DijkstraRouter filters WHERE is_blocked = 0 before
building the adjacency list, so blocked corridors are excluded and the
shortest detour to an active nguy_hai bin is returned.

Fixes #14
```

Bad example (rejected):

```text
[IMP] php, *: fix bugs and update map

Updated DijkstraRouter and fixed some UI issues. Also added tests.
```

The second message mixes fixes with improvements, uses a vague noun phrase
for the summary, and lists what changed without explaining why.

### Header

- `[TAG]`, a space, the scope, a colon, a space, then the summary. Use the
  subsystem's technical name:
  - `ai`: training, dataset prep, `detector_roi.py`, evaluation
  - `fastapi`: `/health`, `/predict`, inference service, `X-Internal-Token`
  - `db`: MySQL migrations, seeds (`Z1`-`Z18`, `B01`-`B18`), graph scale
  - `php`: backend APIs (`recognize.php`, `route.php`), upload validation
  - `routing`: `WasteRoutingService`, `DijkstraRouter`
  - `web`: frontend UI, Leaflet `L.CRS.Simple`, mobile tabs
  - `admin`: `/admin/index.php`, auth, KPI, rules/bins/edges management
  - `embed`: `web/embed.php` iframe widget
  - `docker`: `Dockerfile`, `docker-compose.yml`, `deploy/`
  - `docs`, `skills`: documentation, `README.md`, `HUONG_DAN_CAI_DAT.md`, `skills/`
- Several scopes: `[FIX] php, web:`. Many subsystems: the main one then `*`
  (`[REF] php, *:`), or `*` alone for a cross-cutting change; the body then
  lists the affected subsystems.
- The summary completes the sentence "if applied, this commit will ...": an
  imperative verb, no trailing period, about 50 characters.
- The entire header should fit 70ish characters (closer to 80 when the scope
  name is long).
- "bugfix", "improvements", "update code", "changes" are not summaries.
- Tags:

  | Tag | Use |
  | --- | --- |
  | `[FIX]` | bug fix, in `main` or in `dev` |
  | `[IMP]` | incremental improvement, the default in `dev` |
  | `[REF]` | refactoring, a module or pipeline rewritten |
  | `[ADD]` | new feature, endpoint, script, or dataset mapping |
  | `[REM]` | removed resources: dead code, unused assets, old docs |
  | `[MOV]` | files or code moved without content change, so history follows |
  | `[REV]` | revert of an earlier commit |
  | `[PERF]` | performance: inference latency, VRAM usage, query or Dijkstra speed |
  | `[CLN]` | cleanup |
  | `[LINT]` | formatting or lint pass |
  | `[DOC]` | documentation (`README.md`, `HUONG_DAN_CAI_DAT.md`, `skills/`) |
  | `[SEC]` | security fix (upload validation, CSRF, SQLi, secrets) |
  | `[REL]` | release or version tag |

### Body

The diff gives the what. The rest of the message comes from outside it: the why
and who it affects from the issue or task; the reported scenario; benchmark
figures from an actual measurement; the reason for a revert from the
regression it answers. Ask the author for missing context (issue number,
repro steps, or measured metrics) instead of guessing.

- **Why first:** the purpose of the change, what was wrong for whom. Describe
  the technical choice only with the reason that forced it.
- For a feature or improvement, describe what it enables and for whom (normal
  users, admins, or AI training pipeline).
- For a bug fix, give concrete steps to reproduce: what to do, what happens,
  what should happen.
- `"Before this commit, ... After this commit, ..."` is a preferred shape for
  explaining the behavioral shift.
- For `[PERF]` commits (for example model quantization, batch size tuning, or
  graph caching), include a **Benchmark** section with exact dataset/graph
  size and measured before/after numbers from a real run.
- Wrap body lines at about 72 characters. Leave out diff narration (a list of
  edited files or rejected alternatives).
- **Plain ASCII punctuation only**, header included: no em dash, curly quotes,
  or ellipsis character, so commits remain searchable with standard tools; see
  [Plain ASCII punctuation](../waste-guidelines/SKILL.md#plain-ascii-punctuation).

### Trailers

- Include applicable references, one per line, after the body: `Fixes #123`,
  `Part-of #123`, `Co-authored-by: Name <email>`. Never invent an issue ID.
- `Co-authored-by` names a human contributor only. **Credit no AI tool or
  agent** in commit messages or PR descriptions: no `Co-authored-by: Claude`,
  `Co-authored-by: Copilot`, or `"Generated with ..."` lines. Remove any line an
  editor/tool adds automatically; the human author owns and reviews the code.

## Branches and pull requests

- Target branches:
  - `main`: stable demo/release branch. Only tested bug fixes, security
    patches, verified documentation, or approved release merges go here; see
    [waste-stable-policy](../waste-stable-policy/SKILL.md).
  - `dev`: integration branch for new features (`ai/`, `web/`, `database/`).
  - Never commit directly to `main` for experimental work.
- Branch naming: `<target>-<scope>-<topic>` (for example
  `dev-ai-taco-prep`, `main-routing-blocked-edge-fix`, `dev-web-leaflet-map`).
- One logical change per commit, and one subsystem per commit unless the change
  is inseparable (for instance adding a DB column and the PHP query that
  reads it); a file move is its own `[MOV]` commit before the `[REF]` that
  edits the moved file.
- Keep history linear: update the target locally with
  `git fetch origin <target>:<target>`, rebase your branch on it, and push with
  `--force-with-lease`. Squash fixup commits before opening a PR; never leave
  `"fix review"` or merge commits in a feature PR.
- **Test-before-fix rule:** Every bug fix comes with a test (`pytest` or PHP
  unit/integration test) that reproduces the bug when possible. Run it once
  without the fix and confirm it fails, then apply the fix and confirm it
  passes.
- Do not hard-wrap the PR description body for single-commit PRs (each
  paragraph stays a single line so GitHub renders it cleanly on narrow screens),
  while keeping the 72-char wrap inside the git commit message itself.
- Never commit secrets (`.env`, real DB/admin passwords), raw downloaded
  datasets (`data_raw/`), user uploads (`storage/uploads/`), or untested
  checkpoints (`*.pth` must use GitHub Releases/LFS, not raw git history).
