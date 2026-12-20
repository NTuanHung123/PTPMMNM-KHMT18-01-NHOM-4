"""Vẽ tuyến đường lên ảnh sơ đồ khuôn viên bằng Pillow.

Nhận kết quả của ``RoutingService.find_route`` và xuất một ảnh có:
  - tuyến đường (nét đậm có viền trắng),
  - điểm xuất phát (chấm xanh lá, ghi mã khu vực),
  - thùng đích (chấm hồng, ghi mã thùng),
  - các đường bị chặn (nét đỏ mờ có dấu X), nếu được truyền vào.

Cách dùng:

    from visualization.map_renderer import render_route

    result = service.find_route("Z2", "huu_co")
    render_route(result, "route.png",
                 roads_data=service.roads_data, blocked_edges=["R05"])

Tọa độ trong kết quả là chuẩn hóa (0..1), được nhân với kích thước ảnh nền.
Ảnh nền mặc định nằm ở ``docs/images`` của repo.
"""

from __future__ import annotations

import math
from pathlib import Path
from typing import Any, Dict, Iterable, List, Optional, Sequence, Tuple, Union

from PIL import Image, ImageDraw, ImageFont

DEFAULT_IMAGE_DIR = Path(__file__).resolve().parent.parent.parent / "docs" / "images"

SUPERSAMPLE = 3  # vẽ ở độ phân giải gấp 3 rồi thu nhỏ để nét mượt hơn

ROUTE_COLOR = (255, 0, 140, 255)
OUTLINE_COLOR = (255, 255, 255, 255)
START_COLOR = (0, 170, 80, 255)
BLOCKED_COLOR = (220, 0, 0, 150)
BLOCKED_MARK_COLOR = (220, 0, 0, 255)
LABEL_BG = (255, 255, 255, 235)
LABEL_FG = (20, 20, 20, 255)

Pixel = Tuple[float, float]

_FONT_CANDIDATES = (
    "DejaVuSans-Bold.ttf",
    "arialbd.ttf",
    "Arial Bold.ttf",
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
    "/System/Library/Fonts/Supplemental/Arial Bold.ttf",
)


def render_route(
    result: Dict[str, Any],
    output_path: Union[str, Path],
    *,
    base_image_path: Optional[Union[str, Path]] = None,
    roads_data: Optional[dict] = None,
    blocked_edges: Iterable[str] = (),
) -> Path:
    """Vẽ ``result`` (kết quả của ``find_route``) lên ảnh nền và lưu ra ``output_path``."""
    route = result["route"]
    base_path = (
        Path(base_image_path)
        if base_image_path
        else DEFAULT_IMAGE_DIR / route["image"]["file"]
    )
    if not base_path.is_file():
        raise FileNotFoundError("Không tìm thấy ảnh nền: %s" % base_path)

    base = Image.open(base_path).convert("RGBA")
    width, height = base.size
    scale = SUPERSAMPLE

    def to_px(point: Dict[str, float]) -> Pixel:
        return (point["x"] * width * scale, point["y"] * height * scale)

    overlay = Image.new("RGBA", (width * scale, height * scale), (0, 0, 0, 0))
    draw = ImageDraw.Draw(overlay)

    if roads_data:
        _draw_blocked_roads(draw, roads_data, set(blocked_edges), width, height, scale)

    points = [to_px(p) for p in route["points"]]
    if len(points) >= 2:
        draw.line(points, fill=OUTLINE_COLOR, width=11 * scale, joint="curve")
        draw.line(points, fill=ROUTE_COLOR, width=6 * scale, joint="curve")

    start, end = points[0], points[-1]
    _draw_marker(draw, start, START_COLOR, result["location"]["id"], width * scale, scale)
    _draw_marker(draw, end, ROUTE_COLOR, result["bin"]["id"], width * scale, scale)

    overlay = overlay.resize((width, height), Image.LANCZOS)
    combined = Image.alpha_composite(base, overlay)

    output_path = Path(output_path)
    output_path.parent.mkdir(parents=True, exist_ok=True)
    if output_path.suffix.lower() in (".jpg", ".jpeg"):
        combined = combined.convert("RGB")
    combined.save(output_path)
    return output_path


def _draw_blocked_roads(draw: ImageDraw.ImageDraw, roads_data: dict, blocked: set,
                        width: int, height: int, scale: int) -> None:
    for edge in roads_data["edges"]:
        if edge["id"] not in blocked:
            continue
        points = [(g["x"] * width * scale, g["y"] * height * scale) for g in edge["geometry"]]
        draw.line(points, fill=BLOCKED_COLOR, width=9 * scale, joint="curve")
        cx, cy = _midpoint(points)
        r = 9 * scale
        draw.line([(cx - r, cy - r), (cx + r, cy + r)], fill=OUTLINE_COLOR, width=7 * scale)
        draw.line([(cx - r, cy + r), (cx + r, cy - r)], fill=OUTLINE_COLOR, width=7 * scale)
        draw.line([(cx - r, cy - r), (cx + r, cy + r)], fill=BLOCKED_MARK_COLOR, width=4 * scale)
        draw.line([(cx - r, cy + r), (cx + r, cy - r)], fill=BLOCKED_MARK_COLOR, width=4 * scale)


def _midpoint(points: Sequence[Pixel]) -> Pixel:
    """Điểm nằm giữa polyline theo độ dài."""
    lengths = [math.dist(a, b) for a, b in zip(points, points[1:])]
    half = sum(lengths) / 2
    for (a, b), length in zip(zip(points, points[1:]), lengths):
        if half <= length and length > 0:
            f = half / length
            return (a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f)
        half -= length
    return points[0]


def _draw_marker(draw: ImageDraw.ImageDraw, center: Pixel, color: Tuple[int, int, int, int],
                 label: str, canvas_width: int, scale: int) -> None:
    x, y = center
    r = 10 * scale
    draw.ellipse([x - r, y - r, x + r, y + r], fill=color, outline=OUTLINE_COLOR, width=3 * scale)

    font = _font(15 * scale)
    left, top, right, bottom = draw.textbbox((0, 0), label, font=font)
    text_w, text_h = right - left, bottom - top
    pad = 4 * scale
    box_w, box_h = text_w + 2 * pad, text_h + 2 * pad
    box_x = x + r + 3 * scale
    if box_x + box_w > canvas_width:  # sát mép phải thì đặt nhãn sang bên trái
        box_x = x - r - 3 * scale - box_w
    box_y = y - box_h / 2
    draw.rounded_rectangle([box_x, box_y, box_x + box_w, box_y + box_h],
                           radius=3 * scale, fill=LABEL_BG, outline=color, width=2 * scale)
    draw.text((box_x + pad - left, box_y + pad - top), label, font=font, fill=LABEL_FG)


def _font(size: int) -> ImageFont.ImageFont:
    for name in _FONT_CANDIDATES:
        try:
            return ImageFont.truetype(name, size)
        except OSError:
            continue
    try:
        return ImageFont.load_default(size=size)
    except TypeError:  # Pillow cũ không có tham số size
        return ImageFont.load_default()
