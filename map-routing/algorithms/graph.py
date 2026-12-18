"""Đồ thị đường đi cho bài toán tìm đường đến thùng rác.

Module chỉ biết nút, cạnh và trọng số; việc chọn thùng thuộc lớp ``services``.
Thùng và điểm xuất phát nằm giữa một cạnh đường (theo ``position_ratio``),
nên khi dựng đồ thị mỗi cạnh được chia nhỏ tại các điểm đó bằng nút ảo.
"""

from __future__ import annotations

import math
from collections import defaultdict
from dataclasses import dataclass
from typing import Dict, Iterable, Iterator, List, Optional, Sequence, Tuple

Point = Tuple[float, float]  # tọa độ chuẩn hóa (x, y) trong khoảng 0..1

JUNCTION_SUFFIX = "@road"
EDGE_OPEN = "open"
EDGE_BLOCKED = "blocked"


@dataclass(frozen=True)
class AccessPoint:
    """Điểm nối vào mạng đường tại giữa một cạnh."""
    id: str
    edge_id: str
    position_ratio: float
    connector_weight: float = 0.0
    position: Optional[Point] = None


@dataclass(frozen=True)
class Segment:
    """Một cạnh có hướng trong đồ thị đã dựng."""
    to: str
    weight: float
    edge_id: str
    geometry: Tuple[Point, ...]  # các điểm từ nút nguồn đến nút ``to``


def junction_id(access_point_id: str) -> str:
    """Tên nút ảo nằm trên cạnh đường cho một điểm tiếp cận."""
    return access_point_id + JUNCTION_SUFFIX


class Graph:
    """Đồ thị có trọng số, lưu theo danh sách kề."""

    def __init__(self) -> None:
        self._adj: Dict[str, Dict[str, Segment]] = {}
        self._coords: Dict[str, Point] = {}

    # Truy vấn
    def has_node(self, node: str) -> bool:
        return node in self._adj

    def nodes(self) -> List[str]:
        return list(self._adj)

    def coord(self, node: str) -> Point:
        return self._coords[node]

    def neighbors(self, node: str) -> Iterator[Tuple[str, float]]:
        """Duyệt các nút kề dưới dạng (nút, trọng số). Dijkstra dùng hàm này."""
        for to, seg in self._adj[node].items():
            yield to, seg.weight

    def segment(self, u: str, v: str) -> Segment:
        return self._adj[u][v]

    def path_geometry(self, path: Sequence[str]) -> List[Point]:
        """Ghép các điểm của một đường đi (danh sách nút) thành một polyline."""
        points: List[Point] = []
        for u, v in zip(path, path[1:]):
            geometry = self._adj[u][v].geometry
            if points and points[-1] == geometry[0]:
                points.extend(geometry[1:])
            else:
                points.extend(geometry)
        if not points and path:
            points.append(self._coords[path[0]])
        return points

    # Dựng đồ thị
    def add_node(self, node: str, xy: Point) -> None:
        self._adj.setdefault(node, {})
        self._coords[node] = xy

    def add_edge(
        self,
        u: str,
        v: str,
        weight: float,
        edge_id: str,
        geometry: Sequence[Point],
        bidirectional: bool = True,
    ) -> None:
        self._set_segment(u, v, Segment(v, weight, edge_id, tuple(geometry)))
        if bidirectional:
            self._set_segment(
                v, u, Segment(u, weight, edge_id, tuple(reversed(geometry)))
            )

    def _set_segment(self, u: str, v: str, seg: Segment) -> None:
        old = self._adj[u].get(v)
        if old is None or seg.weight < old.weight:  # giữ cạnh song song ngắn nhất
            self._adj[u][v] = seg

    @classmethod
    def from_roads(
        cls,
        roads: dict,
        access_points: Iterable[AccessPoint] = (),
        blocked_edges: Iterable[str] = (),
    ) -> "Graph":
        """Dựng đồ thị từ nội dung ``roads.json`` (đã đọc thành dict).

        Cạnh có ``status == "blocked"`` hoặc có id trong ``blocked_edges`` sẽ
        không được nối; các điểm tiếp cận nằm trên cạnh đó trở nên không với tới
        được qua cạnh này.
        """
        graph = cls()
        width = float(roads["source"]["image_width"])
        height = float(roads["source"]["image_height"])
        edges = {e["id"]: e for e in roads["edges"]}

        blocked = set(blocked_edges)
        unknown = blocked - edges.keys()
        if unknown:
            raise ValueError("blocked_edges chứa cạnh không tồn tại: %s" % sorted(unknown))

        for node in roads["nodes"]:
            graph.add_node(node["id"], (node["x"], node["y"]))

        by_edge: Dict[str, List[AccessPoint]] = defaultdict(list)
        seen_ids = set()
        for ap in access_points:
            if ap.id in seen_ids or ap.id in graph._adj:
                raise ValueError("id điểm tiếp cận bị trùng: %s" % ap.id)
            seen_ids.add(ap.id)
            if ap.edge_id not in edges:
                raise ValueError("%s trỏ tới cạnh không tồn tại: %s" % (ap.id, ap.edge_id))
            if not 0.0 <= ap.position_ratio <= 1.0:
                raise ValueError("%s có position_ratio ngoài khoảng 0..1" % ap.id)
            if ap.connector_weight < 0:
                raise ValueError("%s có connector_weight âm" % ap.id)
            by_edge[ap.edge_id].append(ap)

        for edge in roads["edges"]:
            graph._add_road_edge(edge, by_edge.get(edge["id"], []), width, height, blocked)
        return graph

    def _add_road_edge(
        self,
        edge: dict,
        points: List[AccessPoint],
        width: float,
        height: float,
        blocked: set,
    ) -> None:
        status = edge.get("status", EDGE_OPEN)  # thiếu trường thì coi như đường mở
        if status not in (EDGE_OPEN, EDGE_BLOCKED):
            raise ValueError("Cạnh %s có status không hợp lệ: %r" % (edge["id"], status))
        is_blocked = status == EDGE_BLOCKED or edge["id"] in blocked

        direction = edge.get("direction", "both")
        if direction not in ("both", "forward"):
            raise ValueError("Cạnh %s có direction không hỗ trợ: %r" % (edge["id"], direction))
        bidirectional = direction == "both"

        polyline = [(p["x"], p["y"]) for p in edge["geometry"]]
        cumulative = _cumulative_lengths(polyline, width, height)
        ordered = sorted(points, key=lambda a: a.position_ratio)

        chain: List[Tuple[float, str]] = [(0.0, edge["from"])]
        for ap in ordered:
            node = junction_id(ap.id)
            xy = _point_at(polyline, cumulative, ap.position_ratio)
            self.add_node(node, xy)
            self.add_node(ap.id, ap.position if ap.position is not None else xy)
            self.add_edge(
                node,
                ap.id,
                ap.connector_weight,
                "connector:" + ap.id,
                [xy, self._coords[ap.id]],
            )
            chain.append((ap.position_ratio, node))
        chain.append((1.0, edge["to"]))

        if is_blocked:
            return
        for (r0, n0), (r1, n1) in zip(chain, chain[1:]):
            self.add_edge(
                n0,
                n1,
                (r1 - r0) * edge["weight"],
                edge["id"],
                _sub_polyline(polyline, cumulative, r0, r1),
                bidirectional,
            )


# Hàm hình học (ratio đo theo độ dài polyline tính bằng pixel)
def _cumulative_lengths(polyline: Sequence[Point], width: float, height: float) -> List[float]:
    cumulative = [0.0]
    for (x0, y0), (x1, y1) in zip(polyline, polyline[1:]):
        cumulative.append(cumulative[-1] + math.hypot((x1 - x0) * width, (y1 - y0) * height))
    return cumulative


def _point_at(polyline: Sequence[Point], cumulative: Sequence[float], ratio: float) -> Point:
    total = cumulative[-1]
    if total == 0 or len(polyline) == 1:
        return polyline[0]
    distance = min(max(ratio, 0.0), 1.0) * total
    for i in range(len(polyline) - 1):
        if distance <= cumulative[i + 1] or i == len(polyline) - 2:
            seg_len = cumulative[i + 1] - cumulative[i]
            f = (distance - cumulative[i]) / seg_len if seg_len else 0.0
            (x0, y0), (x1, y1) = polyline[i], polyline[i + 1]
            return (x0 + (x1 - x0) * f, y0 + (y1 - y0) * f)
    return polyline[-1]


def _sub_polyline(
    polyline: Sequence[Point], cumulative: Sequence[float], r0: float, r1: float
) -> List[Point]:
    """Phần polyline nằm giữa hai tỉ lệ r0 và r1."""
    total = cumulative[-1]
    start = _point_at(polyline, cumulative, r0)
    end = _point_at(polyline, cumulative, r1)
    points = [start]
    if total > 0:
        for i in range(1, len(polyline) - 1):
            if r0 * total < cumulative[i] < r1 * total:
                points.append(polyline[i])
    points.append(end)
    return points
