# AI, TACO Dataset & FastAPI Guidelines

## 1. TACO Data Preparation (`ai/prepare_dataset.py`)

- **Exclude `cat_id = 58` (`Unlabeled litter`, 517 annotations):** never feed
  unlabeled litter into the 4-class training set.
- **Filter tiny boxes:** skip bounding boxes with `width < 20` or
  `height < 20` pixels.
- **Centralize label mapping in `ai/config.py`:** map the remaining 59 TACO
  classes into `tai_che`, `huu_co`, `nguy_hai`, `rac_con_lai`. Document explicit
  decisions for ambiguous classes (`Broken glass` -> `nguy_hai`, `Cigarette` ->
  `rac_con_lai`, clean vs soiled cups/containers).
- **Mandatory data supplementation:** TACO contains only 8 `Food waste`
  samples and ~23 non-glass hazardous samples (`Battery`: 2, `Blister pack`:
  7, `Aerosol`: 10, `Plastic glooves`: 4). Supplement `data_extra/` with
  campus-context photos or properly licensed open datasets until each class has
  at least 300-500 samples.
- **Group Split before cropping:** split `70% train / 15% val / 15% test` by
  source `image_id` (fixed random seed) *before* cropping ROIs so objects from
  the same original image never leak across splits.
- **Context padding:** expand bbox by 10-15% (clamped to image bounds) when
  cropping.

## 2. Training & Evaluation (`ai/train_classifier.py`, `ai/evaluate.py`)

- Supported backbones: `mobilenet_v3_large`, `efficientnet_b0`, `resnet50`
  (ImageNet pretrained, 4-class head).
- Apply `RandomResizedCrop(224)`, horizontal flip, small rotation, and
  color jitter on `train` only; `val` and `test` must match inference transforms.
- Use inverse-frequency `class_weights` in `CrossEntropyLoss` and save
  `ai/models/waste_4class_best.pth` by highest **validation Macro F1-score**
  (with `state_dict`, `backbone`, `class_names`, `img_size`, `model_version`).
- Evaluate on the held-out `test` split with Accuracy, Precision, Recall,
  Macro F1, and Confusion Matrix; verify CPU loading (`map_location="cpu"`).

## 3. Inference Service (`ai/app.py`, `ai/detector_roi.py`)

- Mitigate train/test domain shift (cropped ROIs vs full phone photos) by
  running `detector_roi.py` (primary object ROI extraction or center-weighted
  crop) before classification.
- Mark `uncertain = true` when `top1_prob < 0.55` OR
  `(top1_prob - top2_prob) < 0.15` (calibrated thresholds) so out-of-distribution
  or ambiguous inputs always prompt user confirmation.
- Never report accuracy numbers from `AI_ALLOW_UNTRAINED_DEMO=1` fallback mode.
