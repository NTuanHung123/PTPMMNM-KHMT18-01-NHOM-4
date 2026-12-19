"""Bảng nhãn và các hàm dùng chung cho chuẩn bị dữ liệu và train."""
import io, json, random, re
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import requests
from PIL import Image, ImageOps

USE_UNLABELED_AS_UNKNOWN = True  # False: bỏ "Unlabeled litter" khỏi dữ liệu train

GROUPS = ["tai_che", "khong_tai_che", "khong_xac_dinh"]
GROUP_VI = {"tai_che": "Tái chế", "khong_tai_che": "Không tái chế", "khong_xac_dinh": "Không xác định"}

# Nhãn TACO nhiều mẫu được giữ riêng thành lớp chi tiết
NAMED = {
    "Clear plastic bottle": "chai_nhua", "Plastic bottle cap": "nap_chai_nhua",
    "Drink can": "lon", "Glass bottle": "chai_thuy_tinh",
    "Cigarette": "thuoc_la", "Plastic film": "mang_nhua", "Other plastic wrapper": "bao_bi_nhua",
    "Plastic straw": "ong_hut_nhua", "Broken glass": "thuy_tinh_vo",
    "Styrofoam piece": "xop", "Disposable plastic cup": "coc_nhua",
}
# Nhãn ít mẫu gộp vào nhóm "khác" của nhóm tương ứng
TAI_CHE = ["Clear plastic bottle", "Other plastic bottle", "Plastic bottle cap", "Drink can", "Food Can",
           "Pop tab", "Metal bottle cap", "Metal lid", "Scrap metal", "Aluminium foil", "Glass bottle",
           "Glass jar", "Normal paper", "Magazine paper", "Corrugated carton", "Other carton", "Egg carton",
           "Toilet tube", "Paper bag", "Plastic lid"]
KHONG_TAI_CHE = ["Cigarette", "Plastic film", "Other plastic wrapper", "Plastic straw", "Styrofoam piece",
                 "Disposable plastic cup", "Crisp packet", "Single-use carrier bag", "Garbage bag", "Foam cup",
                 "Foam food container", "Tissues", "Paper cup", "Plastic utensils", "Rope & strings",
                 "Six pack rings", "Polypropylene bag", "Wrapping paper", "Squeezable tube", "Plastic glooves",
                 "Shoe", "Paper straw", "Disposable food container", "Pizza box", "Meal carton",
                 "Drink carton", "Broken glass"]
# Mọi nhãn còn lại (pin, thức ăn, bình xịt, Other plastic, hộp nhựa...) -> khong_xac_dinh

GROUP_OF = {
    **dict.fromkeys(["chai_nhua", "nap_chai_nhua", "lon", "chai_thuy_tinh", "tai_che_khac"], "tai_che"),
    **dict.fromkeys(["thuoc_la", "mang_nhua", "bao_bi_nhua", "ong_hut_nhua", "thuy_tinh_vo", "xop",
                     "coc_nhua", "khong_tai_che_khac"], "khong_tai_che"),
    "khong_xac_dinh": "khong_xac_dinh",
}
FINE_CLASSES = list(GROUP_OF)

def fine_class(name):
    if name == "Unlabeled litter" and not USE_UNLABELED_AS_UNKNOWN:
        return None
    if name in NAMED:
        return NAMED[name]
    if name in TAI_CHE:
        return "tai_che_khac"
    if name in KHONG_TAI_CHE:
        return "khong_tai_che_khac"
    return "khong_xac_dinh"

def slug(name):
    return re.sub(r"[^a-z0-9]+", "_", name.lower()).strip("_")

def download(info, cache="cache"):
    """Tải ảnh 640 px; trả (đường dẫn, id, tỉ lệ x, tỉ lệ y) hoặc None."""
    path = Path(cache, f"{info['id']}.jpg")
    try:
        if not path.exists():
            r = requests.get(info.get("flickr_640_url") or info["flickr_url"], timeout=30)
            r.raise_for_status()
            Image.open(io.BytesIO(r.content)).verify()
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(r.content)
        w, h = ImageOps.exif_transpose(Image.open(path)).size
    except Exception:
        return None
    sx, sy = w / info["width"], h / info["height"]
    if abs(sx - sy) > 0.1 * max(sx, sy):  # ảnh bị xoay so với nhãn
        return None
    return str(path), info["id"], sx, sy

def assign_splits(ids):
    """Chia theo ảnh (80/10/10), cố định bằng seed để detector và bộ phân loại dùng chung."""
    ids = sorted(ids)
    random.Random(42).shuffle(ids)
    n = len(ids) // 10
    return {i: ("test" if k < n else "val" if k < 2 * n else "train") for k, i in enumerate(ids)}

def load_taco(taco, limit=0):
    data = json.loads(Path(taco, "annotations.json").read_text(encoding="utf-8"))
    cats = {c["id"]: c["name"] for c in data["categories"]}
    anns = {}
    for a in data["annotations"]:
        anns.setdefault(a["image_id"], []).append(a)
    images = sorted(data["images"], key=lambda i: i["id"])
    random.Random(0).shuffle(images)
    if limit:
        images = images[:limit]
    splits = assign_splits([i["id"] for i in images])
    print("Đang tải ảnh...")
    with ThreadPoolExecutor(8) as pool:
        items = [r for r in pool.map(download, images) if r]
    print(f"Dùng được {len(items)}/{len(images)} ảnh")
    return items, anns, cats, splits
