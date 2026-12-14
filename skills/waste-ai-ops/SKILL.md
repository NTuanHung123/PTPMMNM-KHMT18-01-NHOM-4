---
name: waste-ai-ops
description: >-
  Run the team AI data-collection, labeling hygiene, model training, confusion-
  matrix error analysis, and threshold recalibration loop for the 4 waste
  classes. Use when team members collect new campus waste photos, merge extra
  data into data_extra/, retrain waste_4class_best.pth, or debug misclassified
  waste categories.
---

# Campus Waste Team AI Data & Iteration Ops

These house rules govern collaborative dataset collection and iterative model
improvement across team members. Follow alongside
[ai-and-data.md](../waste-guidelines/guidelines/ai-and-data.md).

## 1. Team Photo Collection & Deduplication (`data_extra/`)

When team members capture extra photos on campus (especially for `huu_co` and
`nguy_hai`, which are severely underrepresented in `TACO-master.zip`):

- **Folder structure:** place raw team photos strictly into:
  `data_extra/{tai_che,huu_co,nguy_hai,rac_con_lai}/`.
- **File naming convention:**
  `<zone>_<collector>_<yyyymmdd>_<seq>.jpg` (e.g., `Z9_minh_20261214_001.jpg`)
  so provenance is traceable and file collisions never happen on merge.
- **Collection rules:**
  - Capture 1 primary waste item per photo under realistic campus lighting
    (canteen tables, lecture halls, outdoor walkways) at varied angles.
  - Reject blurry shots, screenshots, watermarked web images, or images with
    unclear license.
  - Run a perceptual/hash duplicate check before merging into
    `ai/data/processed/` so identical photos from burst mode do not leak across
    `train`, `val`, and `test`.

## 2. Iterative Training & Error-Analysis Loop

1. Run `ai/prepare_dataset.py` (ensuring `cat_id = 58` is excluded and TACO
   splits by `image_id` before ROI cropping) and inspect `dataset_stats.json`.
2. Train on GPU (`ai/train_classifier.py`) saving the best checkpoint by
   validation **Macro F1-score** with a bumped semantic `model_version` (e.g.,
   `waste-4class-v1` -> `waste-4class-v2`).
3. Run `ai/evaluate.py` on the untouched `test` split and inspect the
   **Confusion Matrix**:
   - Identify the top confused pair (for example soiled plastic cups predicted
     as `tai_che` instead of `rac_con_lai`, or blister packs confused with foil).
   - Collect targeted `data_extra/` samples for the failing edge cases rather
     than blindly adding random photos.
4. Recalibrate `CONFIDENCE_THRESHOLD` and `MARGIN_THRESHOLD` against real phone
   captures and out-of-distribution (non-waste) test shots.

## 3. Handoff to FastAPI & Release

- Confirm `ai/models/waste_4class_best.pth` loads on CPU (`map_location="cpu"`)
  and passes `pytest ai/tests/`.
- Record the exact `test` Accuracy, Macro F1, per-class Precision/Recall, and
  `model_version` in the commit/PR body (and benchmark latency if `[PERF]`),
  then publish the `.pth` artifact to GitHub Releases per
  [waste-oss-delivery](../waste-oss-delivery/SKILL.md).
