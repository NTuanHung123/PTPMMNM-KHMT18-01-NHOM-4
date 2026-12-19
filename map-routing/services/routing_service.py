"""Dịch vụ định tuyến: tìm đường từ khu vực người dùng đến thùng rác phù hợp gần nhất.

Đây là lớp ghép các phần lại với nhau:
  - ``BinService``  chọn các thùng đúng nhóm rác và còn dùng được,
  - ``Graph``       dựng mạng đường (có chia cạnh tại vị trí thùng),
  - ``nearest``     (Dijkstra) tìm thùng gần nhất trong số đó,
  - ``errors``      báo lỗi có mã thống nhất.

Điểm xuất phát là điểm tiếp cận vào mạng đường của khu vực người dùng chọn
(``routing_destination`` trong ``locations.json``), vì dữ liệu hiện chưa có
vị trí thực của người dùng.

Cách dùng:

    from services.routing_service import RoutingService
    from services.errors import RoutingError

    service = RoutingService.from_files("data")
    try:
        result = service.find_route("Z2", "huu_co")
    except RoutingError as error:
        response = error.to_dict()

Đơn vị khoảng cách (``cost``) là tương đối (pixel chia cho đường chéo ảnh),
không phải mét.
"""

from __future__ import annotations

import json
from pathlib import Path
from typing import Any, Dict, Iterable, List, Union

from algorithms.dijkstra import nearest
from algorithms.graph import AccessPoint, Graph
from services.bin_service import BinService
from services.errors import (
    RoutingError,
    data_error,
    invalid_request,
    location_not_found,
    no_available_bin,
    no_route,
)

LOCATION_NODE_PREFIX = "LOC:"
DEFAULT_DATA_DIR = Path(__file__).resolve().parent.parent / "data"


def location_node_id(location_id: str) -> str:
    """Tên nút điểm xuất phát của một khu vực, ví dụ ``"LOC:Z1"``."""
    return LOCATION_NODE_PREFIX + location_id


class RoutingService:
    """Tìm tuyến đường đến thùng rác phù hợp gần nhất."""

    def __init__(
        self,
        roads_data: dict,
        locations_data: dict,
        bin_service: BinService,
        blocked_edges: Iterable[str] = (),
    ) -> None:
        self._roads = roads_data
        self.bins = bin_service
        try:
            self._areas: Dict[str, dict] = {a["id"]: a for a in locations_data["areas"]}
            self._start_points: List[AccessPoint] = [
                self._start_point(a) for a in self._areas.values()
            ]
            self._road_names: Dict[str, str] = {e["id"]: e["name"] for e in roads_data["edges"]}
            self._image = {
                "width": roads_data["source"]["image_width"],
                "height": roads_data["source"]["image_height"],
                "file": roads_data["source"].get("image_file"),
            }
        except (KeyError, TypeError) as exc:
            raise data_error("dữ liệu bản đồ không hợp lệ: %s" % exc) from exc
        self._blocked_edges: List[str] = list(blocked_edges)
        self._graph = self._build_graph(self._blocked_edges)

    @classmethod
    def from_files(cls, data_dir: Union[str, Path] = DEFAULT_DATA_DIR,
                   blocked_edges: Iterable[str] = ()) -> "RoutingService":
        """Đọc ``roads.json``, ``bins.json``, ``locations.json`` trong thư mục dữ liệu."""
        data_dir = Path(data_dir)
        try:
            roads = json.loads((data_dir / "roads.json").read_text(encoding="utf-8"))
            locations = json.loads((data_dir / "locations.json").read_text(encoding="utf-8"))
        except (OSError, json.JSONDecodeError) as exc:
            raise data_error("không đọc được dữ liệu trong %s: %s" % (data_dir, exc)) from exc
        bins = BinService.from_file(data_dir / "bins.json")
        return cls(roads, locations, bins, blocked_edges)

    @staticmethod
    def _start_point(area: dict) -> AccessPoint:
        dest = area["routing_destination"]
        return AccessPoint(
            id=location_node_id(area["id"]),
            edge_id=dest["edge_id"],
            position_ratio=dest["position_ratio"],
            connector_weight=0.0,  # người dùng đứng ngay tại điểm tiếp cận
        )

    def _build_graph(self, blocked_edges: Iterable[str]) -> Graph:
        try:
            return Graph.from_roads(
                self._roads,
                self._start_points + self.bins.access_points(),
                blocked_edges,
            )
        except ValueError as exc:
            raise data_error("không dựng được đồ thị: %s" % exc) from exc

    @property
    def roads_data(self) -> dict:
        """Nội dung ``roads.json`` đã nạp (dùng cho phần vẽ bản đồ)."""
        return self._roads

    # ------------------------------------------------------------------
    # Cấu hình
    # ------------------------------------------------------------------
    def set_blocked_edges(self, blocked_edges: Iterable[str]) -> None:
        """Đặt lại danh sách cạnh đường bị chặn (ngoài những cạnh đã chặn trong dữ liệu)."""
        blocked_edges = list(blocked_edges)
        known = {e["id"] for e in self._roads["edges"]}
        unknown = sorted(set(blocked_edges) - known)
        if unknown:
            raise invalid_request("blocked_edges", "cạnh không tồn tại: %s" % ", ".join(unknown))
        self._graph = self._build_graph(blocked_edges)
        self._blocked_edges = blocked_edges

    def list_locations(self) -> List[Dict[str, str]]:
        """Danh sách khu vực để giao diện cho người dùng chọn."""
        return [{"id": a["id"], "name": a["name"]} for a in self._areas.values()]

    # ------------------------------------------------------------------
    # Tìm đường
    # ------------------------------------------------------------------
    def find_route(self, location_id: str, waste_type: str) -> Dict[str, Any]:
        """Tìm tuyến từ khu vực ``location_id`` đến thùng đúng nhóm ``waste_type`` gần nhất.

        Trả về dict có thể chuyển thành JSON. Báo ``RoutingError`` khi:
        INVALID_REQUEST, LOCATION_NOT_FOUND, INVALID_WASTE_TYPE,
        NO_AVAILABLE_BIN (không có thùng đúng nhóm còn dùng được) hoặc
        NO_ROUTE (có thùng nhưng đường bị chặn).
        """
        if not isinstance(location_id, str) or not location_id.strip():
            raise invalid_request("location_id", "bị thiếu hoặc không phải chuỗi")
        if not isinstance(waste_type, str) or not waste_type.strip():
            raise invalid_request("waste_type", "bị thiếu hoặc không phải chuỗi")

        area = self._areas.get(location_id)
        if area is None:
            raise location_not_found(location_id)
        self.bins.validate_waste_type(waste_type)

        candidates = self.bins.available_bins(waste_type)
        if not candidates:
            raise no_available_bin(location_id, waste_type)

        result = nearest(
            self._graph,
            location_node_id(location_id),
            [b.node_id for b in candidates],
        )
        if result is None:
            raise no_route(location_id, waste_type)

        chosen = next(b for b in candidates if b.node_id == result.target)
        chosen_area = self._areas.get(chosen.location_id, {})
        return {
            "location": {"id": area["id"], "name": area["name"]},
            "waste_type": {"code": waste_type, "name": self.bins.waste_types[waste_type]},
            "bin": {
                "id": chosen.id,
                "location_id": chosen.location_id,
                "location_name": chosen_area.get("name"),
                "waste_types": list(chosen.waste_types),
                "status": chosen.status,
                "position": _xy(chosen.position),
            },
            "route": {
                "cost": round(result.cost, 6),
                "points": _dedupe([_xy(p) for p in self._graph.path_geometry(result.path)]),
                "roads": self._roads_along(result.path),
                "image": dict(self._image),
            },
        }

    def _roads_along(self, path: Iterable[str]) -> List[Dict[str, str]]:
        """Các đường đi qua theo thứ tự (bỏ đoạn nối thùng, gộp đoạn liên tiếp)."""
        path = list(path)
        road_ids: List[str] = []
        for u, v in zip(path, path[1:]):
            segment = self._graph.segment(u, v)
            edge_id = segment.edge_id
            if edge_id.startswith("connector:") or segment.weight == 0:
                continue  # bỏ đoạn nối thùng và đoạn dài bằng 0
            if not road_ids or road_ids[-1] != edge_id:
                road_ids.append(edge_id)
        return [{"id": r, "name": self._road_names[r]} for r in road_ids]


def _xy(point) -> Dict[str, float]:
    return {"x": round(point[0], 6), "y": round(point[1], 6)}


def _dedupe(points: List[Dict[str, float]]) -> List[Dict[str, float]]:
    """Bỏ các điểm trùng liên tiếp (sinh ra từ các đoạn dài bằng 0)."""
    result: List[Dict[str, float]] = []
    for p in points:
        if not result or result[-1] != p:
            result.append(p)
    return result
