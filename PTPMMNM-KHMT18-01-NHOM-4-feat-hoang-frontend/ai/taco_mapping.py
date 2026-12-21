"""
Mapping 60 TACO categories into:
1. Visually distinct fine-grained Vietnamese waste classes (for higher classifier accuracy)
2. Full 60-category & 28-supercategory Vietnamese metadata, colors, and scene environments
   for the multi-object Mask/Box Inspector UI
3. The 4+1 standard waste_group codes defined in docs/API_CONTRACT.md:
   - tai_che
   - huu_co
   - nguy_hai
   - rac_con_lai
   - khong_ro
"""

WASTE_GROUP_NAMES = {
    "tai_che": "Rác tái chế",
    "huu_co": "Rác hữu cơ",
    "nguy_hai": "Rác nguy hại",
    "rac_con_lai": "Rác còn lại",
    "khong_ro": "Không rõ",
}

SCENE_CATEGORY_VI = {
    0: "Khu vực sạch",
    1: "Trong nhà / Công trình",
    2: "Đường nhựa / Vỉa hè",
    3: "Cát / Đất / Sỏi",
    4: "Bãi rác / Điểm tập kết",
    5: "Thảm thực vật / Bãi cỏ",
    6: "Mặt nước / Bờ sông",
}

# Fine-grained classes used for model training & Vietnamese waste_label output.
# Each key is a class_name; value is (waste_group, vietnamese_label).
FINE_CLASSES = {
    "chai_nhua": ("tai_che", "Chai nhựa"),
    "nap_nhua_kim_loai": ("tai_che", "Nắp chai / Khoen lon"),
    "lon_kim_loai": ("tai_che", "Lon / Hộp kim loại"),
    "giay_bac": ("tai_che", "Giấy bạc / Nhôm"),
    "chai_lo_thuy_tinh": ("tai_che", "Chai / Lọ thủy tinh"),
    "giay_carton": ("tai_che", "Giấy / Bìa carton"),
    "thuc_an_thua": ("huu_co", "Thức ăn thừa / Rác hữu cơ"),
    "pin": ("nguy_hai", "Pin"),
    "binh_xit": ("nguy_hai", "Bình xịt áp suất"),
    "thuy_tinh_vo": ("nguy_hai", "Thủy tinh vỡ"),
    "tui_nilon_bao_bi": ("rac_con_lai", "Túi nilon / Bao bì nhựa"),
    "hop_ly_nhua_xop": ("rac_con_lai", "Hộp xốp / Ly nhựa dùng 1 lần"),
    "ong_hut_dao_nia": ("rac_con_lai", "Ống hút / Muỗng nĩa nhựa"),
    "giay_an_ban": ("rac_con_lai", "Giấy ăn / Khăn giấy bẩn"),
    "thuoc_la": ("rac_con_lai", "Đầu lọc thuốc lá"),
    "rac_khac": ("rac_con_lai", "Rác thải khác"),
}

# Map TACO category_id (0..59) -> fine_class key (or None to skip Unlabeled litter)
TACO_ID_TO_FINE_CLASS = {
    0: "giay_bac",           # Aluminium foil
    1: "pin",                # Battery
    2: "rac_khac",           # Aluminium blister pack
    3: "rac_khac",           # Carded blister pack
    4: "chai_nhua",          # Other plastic bottle
    5: "chai_nhua",          # Clear plastic bottle
    6: "chai_lo_thuy_tinh",  # Glass bottle
    7: "nap_nhua_kim_loai",  # Plastic bottle cap
    8: "nap_nhua_kim_loai",  # Metal bottle cap
    9: "thuy_tinh_vo",       # Broken glass
    10: "lon_kim_loai",      # Food Can
    11: "binh_xit",          # Aerosol
    12: "lon_kim_loai",      # Drink can
    13: "giay_carton",       # Toilet tube
    14: "giay_carton",       # Other carton
    15: "giay_carton",       # Egg carton
    16: "giay_carton",       # Drink carton
    17: "giay_carton",       # Corrugated carton
    18: "giay_carton",       # Meal carton
    19: "giay_carton",       # Pizza box
    20: "hop_ly_nhua_xop",   # Paper cup
    21: "hop_ly_nhua_xop",   # Disposable plastic cup
    22: "hop_ly_nhua_xop",   # Foam cup
    23: "chai_lo_thuy_tinh", # Glass cup
    24: "hop_ly_nhua_xop",   # Other plastic cup
    25: "thuc_an_thua",      # Food waste
    26: "chai_lo_thuy_tinh", # Glass jar
    27: "nap_nhua_kim_loai", # Plastic lid
    28: "nap_nhua_kim_loai", # Metal lid
    29: "rac_khac",          # Other plastic
    30: "giay_carton",       # Magazine paper
    31: "giay_an_ban",       # Tissues
    32: "giay_carton",       # Wrapping paper
    33: "giay_carton",       # Normal paper
    34: "giay_carton",       # Paper bag
    35: "rac_khac",          # Plastified paper bag
    36: "tui_nilon_bao_bi",  # Plastic film
    37: "tui_nilon_bao_bi",  # Six pack rings
    38: "tui_nilon_bao_bi",  # Garbage bag
    39: "tui_nilon_bao_bi",  # Other plastic wrapper
    40: "tui_nilon_bao_bi",  # Single-use carrier bag
    41: "tui_nilon_bao_bi",  # Polypropylene bag
    42: "tui_nilon_bao_bi",  # Crisp packet
    43: "hop_ly_nhua_xop",   # Spread tub
    44: "hop_ly_nhua_xop",   # Tupperware
    45: "hop_ly_nhua_xop",   # Disposable food container
    46: "hop_ly_nhua_xop",   # Foam food container
    47: "hop_ly_nhua_xop",   # Other plastic container
    48: "rac_khac",          # Plastic glooves
    49: "ong_hut_dao_nia",   # Plastic utensils
    50: "nap_nhua_kim_loai", # Pop tab
    51: "rac_khac",          # Rope & strings
    52: "lon_kim_loai",      # Scrap metal
    53: "rac_khac",          # Shoe
    54: "rac_khac",          # Squeezable tube
    55: "ong_hut_dao_nia",   # Plastic straw
    56: "ong_hut_dao_nia",   # Paper straw
    57: "hop_ly_nhua_xop",   # Styrofoam piece
    58: None,                # Unlabeled litter -> skip during supervised training
    59: "thuoc_la",          # Cigarette
}

# Color palette for Inspector Mask/Box rendering
COLOR_HAZARD = "#ef4444"   # Red (Cigarette, battery, aerosol, broken glass)
COLOR_PLASTIC = "#ec4899"  # Pink/Magenta (Plastics, bags, wrappers)
COLOR_PAPER = "#38bdf8"    # Sky Blue (Paper, carton)
COLOR_METAL = "#f59e0b"    # Amber (Cans, foil, caps, metal)
COLOR_GLASS = "#10b981"    # Emerald (Glass bottles, jars)
COLOR_ORGANIC = "#22c55e"  # Green (Food waste)
COLOR_GENERAL = "#64748b"  # Slate (Paper cup, unlabeled, general residual)

# Complete 60-category Vietnamese metadata:
# category_id -> (name_vi, super_vi, treatment_vi, campus_waste_group, color)
TACO_CATEGORIES_DETAIL: dict[int, tuple[str, str, str, str, str]] = {
    0: ("Giấy bạc nhôm", "Giấy bạc", "Kim loại tái chế", "tai_che", COLOR_METAL),
    1: ("Pin thải", "Pin", "Nguy hại / Khó phân hủy", "nguy_hai", COLOR_HAZARD),
    2: ("Vỉ thuốc nhôm", "Vỉ thuốc", "Nguy hại / Khó phân hủy", "nguy_hai", COLOR_HAZARD),
    3: ("Vỉ nhựa ép bìa", "Vỉ thuốc", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    4: ("Chai nhựa khác", "Chai / Lọ", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    5: ("Chai nhựa trong", "Chai / Lọ", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    6: ("Chai thủy tinh", "Chai / Lọ", "Thủy tinh tái chế", "tai_che", COLOR_GLASS),
    7: ("Nắp chai nhựa", "Nắp chai", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    8: ("Nắp chai kim loại", "Nắp chai", "Kim loại tái chế", "tai_che", COLOR_METAL),
    9: ("Mảnh thủy tinh vỡ", "Thủy tinh vỡ", "Nguy hại / Khó phân hủy", "nguy_hai", COLOR_HAZARD),
    10: ("Hộp đồ hộp kim loại", "Lon / Hộp", "Kim loại tái chế", "tai_che", COLOR_METAL),
    11: ("Bình xịt áp suất", "Lon / Hộp", "Nguy hại / Khó phân hủy", "nguy_hai", COLOR_HAZARD),
    12: ("Lon nước giải khát", "Lon / Hộp", "Kim loại tái chế", "tai_che", COLOR_METAL),
    13: ("Lõi giấy vệ sinh", "Giấy & Carton", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    14: ("Hộp giấy khác", "Giấy & Carton", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    15: ("Vỉ giấy đựng trứng", "Giấy & Carton", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    16: ("Hộp sữa / Nước trái cây", "Giấy & Carton", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    17: ("Thùng bìa carton sóng", "Giấy & Carton", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    18: ("Hộp giấy đựng thức ăn", "Giấy & Carton", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    19: ("Vỏ hộp bánh pizza", "Giấy & Carton", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    20: ("Ly giấy", "Ly / Cốc", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    21: ("Ly nhựa dùng một lần", "Ly / Cốc", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    22: ("Ly xốp", "Ly / Cốc", "Nguy hại / Khó phân hủy", "rac_con_lai", COLOR_HAZARD),
    23: ("Ly thủy tinh", "Ly / Cốc", "Thủy tinh tái chế", "tai_che", COLOR_GLASS),
    24: ("Ly nhựa khác", "Ly / Cốc", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    25: ("Thức ăn thừa", "Rác hữu cơ", "Rác hữu cơ", "huu_co", COLOR_ORGANIC),
    26: ("Hũ / Lọ thủy tinh", "Chai / Lọ", "Thủy tinh tái chế", "tai_che", COLOR_GLASS),
    27: ("Nắp đậy nhựa", "Nắp đậy", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    28: ("Nắp đậy kim loại", "Nắp đậy", "Kim loại tái chế", "tai_che", COLOR_METAL),
    29: ("Nhựa khác", "Rác khác", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    30: ("Giấy tạp chí", "Giấy", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    31: ("Khăn giấy / Giấy ăn", "Giấy", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    32: ("Giấy gói", "Giấy", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    33: ("Giấy viết thông thường", "Giấy", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    34: ("Túi giấy", "Túi giấy", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    35: ("Túi giấy tráng nhựa", "Túi giấy", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    36: ("Màng bọc nhựa", "Túi & Bao bì nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    37: ("Vòng nhựa giữ lốc lon", "Túi & Bao bì nhựa", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    38: ("Túi đựng rác", "Túi & Bao bì nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    39: ("Vỏ bao bì nhựa khác", "Túi & Bao bì nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    40: ("Túi nilon dùng một lần", "Túi & Bao bì nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    41: ("Túi nhựa PP", "Túi & Bao bì nhựa", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    42: ("Vỏ gói bánh snack", "Túi & Bao bì nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    43: ("Hộp nhựa đựng bơ/sốt", "Hộp nhựa", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    44: ("Hộp nhựa gia dụng", "Hộp nhựa", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    45: ("Hộp nhựa đựng đồ ăn 1 lần", "Hộp nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    46: ("Hộp xốp đựng thức ăn", "Hộp xốp", "Nguy hại / Khó phân hủy", "rac_con_lai", COLOR_HAZARD),
    47: ("Hộp nhựa khác", "Hộp nhựa", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    48: ("Găng tay nhựa", "Đồ nhựa dùng 1 lần", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    49: ("Muỗng / Nĩa nhựa", "Đồ nhựa dùng 1 lần", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    50: ("Khoen bật nắp lon", "Nắp chai", "Kim loại tái chế", "tai_che", COLOR_METAL),
    51: ("Dây thừng / Dây buộc", "Rác khác", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    52: ("Kim loại phế liệu", "Kim loại", "Kim loại tái chế", "tai_che", COLOR_METAL),
    53: ("Giày dép cũ", "Rác khác", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    54: ("Tuýp nhựa mềm", "Hộp nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    55: ("Ống hút nhựa", "Ống hút", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    56: ("Ống hút giấy", "Ống hút", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    57: ("Mảnh xốp Styrofoam", "Hộp xốp", "Nguy hại / Khó phân hủy", "rac_con_lai", COLOR_HAZARD),
    58: ("Rác chưa phân loại", "Rác khác", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    59: ("Đầu lọc thuốc lá", "Đầu lọc thuốc lá", "Nguy hại / Khó phân hủy", "rac_con_lai", COLOR_HAZARD),
}

# Mapping for the 16 trained neural classes when running on arbitrary user-uploaded images
FINE_CLASS_DETAIL: dict[str, tuple[str, str, str, str, str]] = {
    "chai_nhua": ("Chai nhựa", "Chai / Lọ", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    "nap_nhua_kim_loai": ("Nắp chai / Khoen lon", "Nắp chai", "Kim loại tái chế", "tai_che", COLOR_METAL),
    "lon_kim_loai": ("Lon / Hộp kim loại", "Lon / Hộp", "Kim loại tái chế", "tai_che", COLOR_METAL),
    "giay_bac": ("Giấy bạc nhôm", "Giấy bạc", "Kim loại tái chế", "tai_che", COLOR_METAL),
    "chai_lo_thuy_tinh": ("Chai / Lọ thủy tinh", "Chai / Lọ", "Thủy tinh tái chế", "tai_che", COLOR_GLASS),
    "giay_carton": ("Giấy / Bìa carton", "Giấy & Carton", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    "thuc_an_thua": ("Thức ăn thừa", "Rác hữu cơ", "Rác hữu cơ", "huu_co", COLOR_ORGANIC),
    "pin": ("Pin thải", "Pin", "Nguy hại / Khó phân hủy", "nguy_hai", COLOR_HAZARD),
    "binh_xit": ("Bình xịt áp suất", "Lon / Hộp", "Nguy hại / Khó phân hủy", "nguy_hai", COLOR_HAZARD),
    "thuy_tinh_vo": ("Mảnh thủy tinh vỡ", "Thủy tinh vỡ", "Nguy hại / Khó phân hủy", "nguy_hai", COLOR_HAZARD),
    "tui_nilon_bao_bi": ("Túi nilon / Bao bì nhựa", "Túi & Bao bì nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    "hop_ly_nhua_xop": ("Hộp xốp / Ly dùng 1 lần", "Ly / Cốc", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    "ong_hut_dao_nia": ("Ống hút / Muỗng nĩa nhựa", "Đồ nhựa dùng 1 lần", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    "giay_an_ban": ("Khăn giấy / Giấy ăn", "Giấy", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    "thuoc_la": ("Đầu lọc thuốc lá", "Đầu lọc thuốc lá", "Nguy hại / Khó phân hủy", "rac_con_lai", COLOR_HAZARD),
    "rac_khac": ("Nhựa / Rác thải khác", "Rác khác", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
}

# Mapping for the 14 trained classes in waste_ai/classifier.pt -> campus 4+1 waste groups & Vietnamese labels
TRAIN_AI_CLASS_DETAIL: dict[str, tuple[str, str, str, str, str]] = {
    "chai_nhua": ("Chai nhựa", "Chai / Lọ", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    "nap_chai_nhua": ("Nắp chai nhựa", "Nắp chai", "Rác nhựa", "tai_che", COLOR_PLASTIC),
    "lon": ("Lon / Hộp kim loại", "Lon / Hộp", "Kim loại tái chế", "tai_che", COLOR_METAL),
    "chai_thuy_tinh": ("Chai thủy tinh", "Chai / Lọ", "Thủy tinh tái chế", "tai_che", COLOR_GLASS),
    "tai_che_khac": ("Giấy / Rác tái chế khác", "Tái chế khác", "Giấy / Carton tái chế", "tai_che", COLOR_PAPER),
    "thuoc_la": ("Đầu lọc thuốc lá", "Đầu lọc thuốc lá", "Nguy hại / Khó phân hủy", "rac_con_lai", COLOR_HAZARD),
    "mang_nhua": ("Màng bọc nhựa", "Túi & Bao bì nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    "bao_bi_nhua": ("Bao bì / Túi nilon", "Túi & Bao bì nhựa", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    "ong_hut_nhua": ("Ống hút nhựa", "Đồ nhựa dùng 1 lần", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    "thuy_tinh_vo": ("Mảnh thủy tinh vỡ", "Thủy tinh vỡ", "Nguy hại / Khó phân hủy", "nguy_hai", COLOR_HAZARD),
    "xop": ("Mảnh xốp / Hộp xốp", "Hộp xốp", "Nguy hại / Khó phân hủy", "rac_con_lai", COLOR_HAZARD),
    "coc_nhua": ("Ly / Cốc nhựa dùng 1 lần", "Ly / Cốc", "Rác nhựa", "rac_con_lai", COLOR_PLASTIC),
    "khong_tai_che_khac": ("Rác không tái chế khác", "Rác khác", "Rác thông thường", "rac_con_lai", COLOR_GENERAL),
    "khong_xac_dinh": ("Không xác định", "Chưa phân loại", "Cần xác nhận thủ công", "khong_ro", COLOR_GENERAL),
}
