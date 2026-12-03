"""Shared configuration and 4-class TACO taxonomy mapping."""

from __future__ import annotations

import os
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent
PROJECT_ROOT = BASE_DIR.parent

MODEL_PATH = Path(os.getenv("AI_MODEL_PATH", str(BASE_DIR / "models" / "waste_4class_best.pth")))
LABELS_PATH = Path(os.getenv("AI_LABELS_PATH", str(BASE_DIR / "models" / "labels.json")))
ROI_CHECKPOINT_PATH = Path(
    os.getenv("AI_ROI_CHECKPOINT_PATH", str(PROJECT_ROOT / "best-checkpoint-003epoch.bin"))
)

CONFIDENCE_THRESHOLD = float(os.getenv("AI_CONFIDENCE_THRESHOLD", "0.55"))
MAX_IMAGE_BYTES = int(os.getenv("AI_MAX_IMAGE_BYTES", str(10 * 1024 * 1024)))  # 10 MB

# Canonical 4 classes matching database `waste_types`
CLASSES_4: list[str] = ["tai_che", "huu_co", "nguy_hai", "rac_con_lai"]

CLASS_METADATA: dict[str, dict[str, str]] = {
    "tai_che": {
        "code": "tai_che",
        "name_vi": "Rác tái chế",
        "parent_group": "vo_co",
        "parent_group_vi": "Rác vô cơ (Có thể tái chế)",
        "badge_color": "#0d6efd",
        "default_instruction": "Đổ hết nước thừa, làm sạch sơ, bóp dẹp chai hoặc gấp gọn hộp giấy trước khi bỏ vào thùng Tái chế.",
    },
    "huu_co": {
        "code": "huu_co",
        "name_vi": "Rác hữu cơ",
        "parent_group": "huu_co",
        "parent_group_vi": "Rác hữu cơ",
        "badge_color": "#198754",
        "default_instruction": "Gạn bớt nước lỏng và bỏ vào thùng Hữu cơ (màu Nâu) tại Canteen, Quảng trường hoặc KTX.",
    },
    "nguy_hai": {
        "code": "nguy_hai",
        "name_vi": "Rác nguy hại & Y tế",
        "parent_group": "vo_co",
        "parent_group_vi": "Rác vô cơ (Nguy hại / Y tế)",
        "badge_color": "#dc3545",
        "default_instruction": "Không bỏ chung rác sinh hoạt! Bỏ vào thùng Đỏ (thu gom Pin/Nguy hại) hoặc thùng Vàng (Khu thực hành Y - Dược).",
    },
    "rac_con_lai": {
        "code": "rac_con_lai",
        "name_vi": "Rác sinh hoạt còn lại",
        "parent_group": "vo_co",
        "parent_group_vi": "Rác vô cơ (Không tái chế)",
        "badge_color": "#6c757d",
        "default_instruction": "Buộc gọn hoặc gói kín rồi bỏ vào thùng Xám (Rác sinh hoạt còn lại).",
    },
}

# Complete deterministic mapping of all 60 TACO category IDs (0..59) -> 4 classes
TACO_CAT_ID_TO_CLASS: dict[int, str] = {
    # tai_che (34 categories)
    0: "tai_che",   # Aluminium foil
    4: "tai_che",   # Other plastic bottle
    5: "tai_che",   # Clear plastic bottle
    6: "tai_che",   # Glass bottle
    7: "tai_che",   # Plastic bottle cap
    8: "tai_che",   # Metal bottle cap
    10: "tai_che",  # Food Can
    12: "tai_che",  # Drink can
    13: "tai_che",  # Corrugated carton
    14: "tai_che",  # Other carton
    15: "tai_che",  # Egg carton
    16: "tai_che",  # Drink carton
    17: "tai_che",  # Meal carton
    18: "tai_che",  # Pizza box
    19: "tai_che",  # Paper cup
    20: "tai_che",  # Disposable plastic cup
    21: "tai_che",  # Foam cup (or plastic cup variant)
    23: "tai_che",  # Glass cup
    24: "tai_che",  # Other plastic cup
    26: "tai_che",  # Glass jar
    27: "tai_che",  # Plastic lid
    28: "tai_che",  # Metal lid
    30: "tai_che",  # Magazine paper
    32: "tai_che",  # Wrapping paper
    33: "tai_che",  # Normal paper
    34: "tai_che",  # Paper bag
    35: "tai_che",  # Plastified paper bag
    44: "tai_che",  # Tupperware
    47: "tai_che",  # Plastic utensils
    49: "tai_che",  # Paper straw
    50: "tai_che",  # Pop tab
    52: "tai_che",  # Scrap metal
    55: "tai_che",  # Plastic straw
    56: "tai_che",  # Paper straw / carton variant
    # huu_co (2 categories in TACO; supplement with extra organic images)
    25: "huu_co",   # Food waste
    31: "huu_co",   # Tissues (dirty paper/napkins)
    # nguy_hai (7 categories)
    1: "nguy_hai",   # Battery
    2: "nguy_hai",   # Aluminium blister pack
    3: "nguy_hai",   # Carded blister pack
    9: "nguy_hai",   # Broken glass
    11: "nguy_hai",  # Aerosol
    48: "nguy_hai",  # Plastic glooves
    54: "nguy_hai",  # Squeezable tube
    # rac_con_lai (17 categories)
    22: "rac_con_lai",  # Foam cup / disposable
    29: "rac_con_lai",  # Other plastic
    36: "rac_con_lai",  # Garbage bag
    37: "rac_con_lai",  # Other plastic wrapper
    38: "rac_con_lai",  # Single-use carrier bag
    39: "rac_con_lai",  # Polypropylene bag
    40: "rac_con_lai",  # Crisp packet
    41: "rac_con_lai",  # Spread tub
    42: "rac_con_lai",  # Plastic film
    43: "rac_con_lai",  # Six pack rings
    45: "rac_con_lai",  # Disposable food container
    46: "rac_con_lai",  # Foam food container
    51: "rac_con_lai",  # Rope & strings
    53: "rac_con_lai",  # Shoe
    57: "rac_con_lai",  # Styrofoam piece
    58: "rac_con_lai",  # Unlabeled litter
    59: "rac_con_lai",  # Cigarette
}
