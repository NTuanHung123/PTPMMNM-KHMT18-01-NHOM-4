from pathlib import Path

import pytest
from PIL import Image

from services.routing_service import RoutingService
from visualization.map_renderer import DEFAULT_IMAGE_DIR, render_route

DATA = Path(__file__).resolve().parent.parent / "data"
REAL_BASE = DEFAULT_IMAGE_DIR / "campus-map-base.webp"


@pytest.fixture
def service():
    return RoutingService.from_files(DATA)


@pytest.fixture
def white_base(tmp_path):
    """Ảnh nền trắng cùng kích thước với sơ đồ thật, để kiểm tra không phụ thuộc ảnh gốc."""
    path = tmp_path / "base.png"
    Image.new("RGB", (1152, 864), "white").save(path)
    return path


def pixel_at(image, point):
    return image.getpixel((round(point["x"] * image.width), round(point["y"] * image.height)))


def test_draws_route_on_the_base_image(service, white_base, tmp_path):
    result = service.find_route("Z2", "huu_co")
    out = render_route(result, tmp_path / "out" / "route.png", base_image_path=white_base)

    assert out.is_file()  # tự tạo thư mục đích
    image = Image.open(out)
    assert image.size == (1152, 864)
    start, end = result["route"]["points"][0], result["route"]["points"][-1]
    assert pixel_at(image, start) != (255, 255, 255, 255)  # chấm xuất phát
    assert pixel_at(image, end) != (255, 255, 255, 255)    # chấm thùng đích


def test_route_line_is_drawn_between_the_points(service, white_base, tmp_path):
    result = service.find_route("Z6", "nguy_hai")
    out = render_route(result, tmp_path / "route.png", base_image_path=white_base)
    image = Image.open(out).convert("RGB")
    points = result["route"]["points"]
    changed = 0
    for a, b in zip(points, points[1:]):
        mid = {"x": (a["x"] + b["x"]) / 2, "y": (a["y"] + b["y"]) / 2}
        changed += pixel_at(image, mid) != (255, 255, 255)
    assert changed == len(points) - 1  # mọi đoạn đều có nét vẽ


def test_blocked_roads_are_highlighted_only_when_requested(service, white_base, tmp_path):
    service.set_blocked_edges(["R05"])
    result = service.find_route("Z6", "nguy_hai")
    r05 = next(e for e in service.roads_data["edges"] if e["id"] == "R05")
    a, b = r05["geometry"][0], r05["geometry"][-1]
    quarter = {"x": a["x"] + (b["x"] - a["x"]) * 0.25, "y": a["y"] + (b["y"] - a["y"]) * 0.25}

    plain = render_route(result, tmp_path / "plain.png", base_image_path=white_base)
    marked = render_route(result, tmp_path / "marked.png", base_image_path=white_base,
                          roads_data=service.roads_data, blocked_edges=["R05"])
    assert pixel_at(Image.open(plain).convert("RGB"), quarter) == (255, 255, 255)
    assert pixel_at(Image.open(marked).convert("RGB"), quarter) != (255, 255, 255)


def test_jpg_output_has_no_alpha(service, white_base, tmp_path):
    result = service.find_route("Z2", "tai_che")
    out = render_route(result, tmp_path / "route.jpg", base_image_path=white_base)
    assert Image.open(out).mode == "RGB"


def test_missing_base_image_raises(service, tmp_path):
    result = service.find_route("Z2", "tai_che")
    with pytest.raises(FileNotFoundError):
        render_route(result, tmp_path / "x.png", base_image_path=tmp_path / "khong_co.png")


@pytest.mark.skipif(not REAL_BASE.is_file(), reason="không có docs/images/campus-map-base.webp")
def test_default_base_image_is_the_campus_map(service, tmp_path):
    result = service.find_route("Z2", "huu_co")
    out = render_route(result, tmp_path / "route.png")
    assert Image.open(out).size == Image.open(REAL_BASE).size
