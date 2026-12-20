"""Chạy thử phần định tuyến từ dòng lệnh."""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path
from typing import Any, Dict, List, Optional

from services.bin_service import STATUS_FULL, STATUS_MAINTENANCE
from services.errors import RoutingError
from services.routing_service import DEFAULT_DATA_DIR, RoutingService

EXIT_OK = 0
EXIT_ROUTING_ERROR = 1
EXIT_IMAGE_ERROR = 3


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(
        description="Tìm đường đến thùng rác phù hợp gần nhất trong khuôn viên.",
    )
    parser.add_argument("-l", "--location", help="mã khu vực xuất phát, ví dụ Z2")
    parser.add_argument("-w", "--waste", help="mã nhóm rác: tai_che, huu_co, nguy_hai, rac_con_lai")
    parser.add_argument("--list", action="store_true", help="liệt kê khu vực và nhóm rác rồi thoát")
    parser.add_argument("--json", action="store_true", help="in kết quả hoặc lỗi dạng JSON")
    parser.add_argument("--block", nargs="+", default=[], metavar="ROAD",
                        help="giả lập các cạnh đường bị chặn, ví dụ R05 R08")
    parser.add_argument("--full", nargs="+", default=[], metavar="BIN",
                        help="giả lập các thùng đã đầy, ví dụ B03")
    parser.add_argument("--maintenance", nargs="+", default=[], metavar="BIN",
                        help="giả lập các thùng đang bảo trì")
    parser.add_argument("--image", metavar="FILE",
                        help="lưu ảnh vẽ tuyến (ví dụ route.png), cần đi kèm --location và --waste")
    parser.add_argument("--demo-images", metavar="DIR",
                        help="khi chạy demo, lưu ảnh của từng kịch bản có tuyến vào thư mục này")
    parser.add_argument("--base-image", metavar="FILE",
                        help="ảnh nền khác thay cho docs/images/campus-map-base.webp")
    parser.add_argument("--data-dir", default=str(DEFAULT_DATA_DIR),
                        help="thư mục chứa roads.json, bins.json, locations.json")
    return parser


def format_result(result: Dict[str, Any]) -> str:
    route = result["route"]
    roads = " → ".join(r["name"] for r in route["roads"])
    lines = [
        "Khu vực xuất phát : %s - %s" % (result["location"]["id"], result["location"]["name"]),
        "Nhóm rác          : %s (%s)" % (result["waste_type"]["name"], result["waste_type"]["code"]),
        "Thùng gần nhất    : %s - %s" % (result["bin"]["id"], result["bin"]["location_name"]),
        "Khoảng cách       : %.6f (đơn vị tương đối)" % route["cost"],
        "Đi qua            : %s" % (roads or "không cần đi trên đường, thùng ở ngay khu vực này"),
        "Số điểm của tuyến : %d" % len(route["points"]),
    ]
    return "\n".join(lines)


def format_error(error: RoutingError) -> str:
    return "LỖI [%s]: %s" % (error.code.value, error.message)


def apply_scenario(service: RoutingService, blocked: List[str],
                   full: List[str], maintenance: List[str]) -> None:
    """Áp dụng các tình huống giả lập (đường chặn, thùng đầy, thùng bảo trì)."""
    if blocked:
        service.set_blocked_edges(blocked)
    for bin_id in full:
        service.bins.set_status(bin_id, STATUS_FULL)
    for bin_id in maintenance:
        service.bins.set_status(bin_id, STATUS_MAINTENANCE)


def print_listing(service: RoutingService) -> None:
    print("Khu vực:")
    for location in service.list_locations():
        print("  %-4s %s" % (location["id"], location["name"]))
    print("Nhóm rác:")
    for code, name in service.bins.waste_types.items():
        print("  %-12s %s" % (code, name))


def save_image(service: RoutingService, result: Dict[str, Any], blocked: List[str],
               image: str, base_image: Optional[str], as_json: bool) -> None:
    """Vẽ tuyến ra file ảnh. Báo ``OSError`` nếu không có ảnh nền hoặc không ghi được."""
    from visualization.map_renderer import render_route  # chỉ cần Pillow khi vẽ ảnh

    path = render_route(result, image, base_image_path=base_image,
                        roads_data=service.roads_data, blocked_edges=blocked)
    message = "Đã lưu ảnh: %s" % path
    print(message, file=sys.stderr if as_json else sys.stdout)


def run_query(service: RoutingService, location: str, waste: str, as_json: bool,
              image: Optional[str] = None, base_image: Optional[str] = None,
              blocked: Optional[List[str]] = None) -> int:
    try:
        result = service.find_route(location, waste)
    except RoutingError as error:
        print(json.dumps(error.to_dict(), ensure_ascii=False, indent=2) if as_json
              else format_error(error))
        return EXIT_ROUTING_ERROR
    print(json.dumps(result, ensure_ascii=False, indent=2) if as_json else format_result(result))
    if image:
        try:
            save_image(service, result, blocked or [], image, base_image, as_json)
        except OSError as exc:
            print("LỖI: không lưu được ảnh: %s" % exc, file=sys.stderr)
            return EXIT_IMAGE_ERROR
    return EXIT_OK


# Bộ kịch bản demo: (tiêu đề, khu vực, nhóm rác, đường chặn, thùng đầy)
DEMO_SCENARIOS = [
    ("1. Bình thường: rác hữu cơ từ Tòa Giảng đường 1", "Z2", "huu_co", [], []),
    ("2. Thùng B03 đã đầy: hệ thống chọn thùng khác", "Z2", "huu_co", [], ["B03"]),
    ("3. Rác nguy hại từ Cổng chính", "Z6", "nguy_hai", [], []),
    ("4. Đường R05 bị chặn: tuyến đi vòng, dài hơn", "Z6", "nguy_hai", ["R05"], []),
    ("5. Đường R03 (lối ra Cổng chính) bị chặn: không có đường", "Z6", "nguy_hai", ["R03"], []),
    ("6. Mọi thùng nguy hại đều đầy: không có thùng khả dụng", "Z1", "nguy_hai",
     [], ["B08", "B10", "B11", "B13", "B15", "B17"]),
    ("7. Khu vực không tồn tại", "Z99", "tai_che", [], []),
    ("8. Nhóm rác không hợp lệ", "Z1", "giay", [], []),
]


def run_demo(data_dir: str, image_dir: Optional[str] = None,
             base_image: Optional[str] = None) -> int:
    """Chạy các kịch bản demo. Lỗi nghiệp vụ là chủ ý nên không làm demo thất bại."""
    exit_code = EXIT_OK
    for number, (title, location, waste, blocked, full) in enumerate(DEMO_SCENARIOS, start=1):
        print("=" * 64)
        print(title)
        print("-" * 64)
        service = RoutingService.from_files(data_dir)  # dựng mới để các kịch bản không ảnh hưởng nhau
        apply_scenario(service, blocked, full, [])
        image = str(Path(image_dir) / ("kich_ban_%d.png" % number)) if image_dir else None
        code = run_query(service, location, waste, as_json=False,
                         image=image, base_image=base_image, blocked=blocked)
        if code == EXIT_IMAGE_ERROR:
            exit_code = EXIT_IMAGE_ERROR
    print("=" * 64)
    return exit_code


def main(argv: Optional[List[str]] = None) -> int:
    parser = build_parser()
    args = parser.parse_args(argv)
    if bool(args.location) != bool(args.waste):
        parser.error("cần nhập cả --location và --waste (hoặc không nhập cả hai để chạy demo)")
    if args.image and not args.location:
        parser.error("--image cần đi kèm --location và --waste")

    try:
        if not args.list and not args.location:
            return run_demo(args.data_dir, args.demo_images, args.base_image)
        service = RoutingService.from_files(Path(args.data_dir))
        if args.list:
            print_listing(service)
            return 0
        apply_scenario(service, args.block, args.full, args.maintenance)
    except RoutingError as error:
        print(json.dumps(error.to_dict(), ensure_ascii=False, indent=2) if args.json
              else format_error(error))
        return EXIT_ROUTING_ERROR
    return run_query(service, args.location, args.waste, args.json,
                     image=args.image, base_image=args.base_image, blocked=args.block)


if __name__ == "__main__":
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(encoding="utf-8")  # để Windows hiển thị đúng tiếng Việt
    sys.exit(main())
