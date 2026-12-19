"""Thuật toán Dijkstra tìm đường ngắn nhất trên ``Graph``.
Hàm trả ``None`` khi không có đường đi (ví dụ đường bị chặn)."""

from __future__ import annotations

import heapq
import math
from dataclasses import dataclass
from typing import Dict, Iterable, List, Optional, Tuple

from algorithms.graph import Graph


@dataclass(frozen=True)
class PathResult:
    """Kết quả tìm đường: tổng chi phí và danh sách nút từ nguồn đến đích."""

    cost: float
    path: Tuple[str, ...]

    @property
    def target(self) -> str:
        return self.path[-1]


def dijkstra(
    graph: Graph, source: str, targets: Optional[Iterable[str]] = None
) -> Tuple[Dict[str, float], Dict[str, str]]:
    """Chạy Dijkstra từ ``source``.

    Trả về (dist, prev):
      dist: chi phí ngắn nhất từ ``source`` đến từng nút đã tới được.
      prev: nút đứng ngay trước mỗi nút trên đường ngắn nhất (để dựng lại đường đi).

    Nếu có ``targets``, thuật toán dừng sớm ngay khi lấy ra đích đầu tiên khỏi
    hàng đợi; đó chính là đích gần nhất.
    """
    _require_node(graph, source)
    wanted = set(targets) if targets is not None else None
    if wanted is not None:
        for node in wanted:
            _require_node(graph, node)

    dist: Dict[str, float] = {source: 0.0}
    prev: Dict[str, str] = {}
    visited = set()
    queue: List[Tuple[float, str]] = [(0.0, source)]

    while queue:
        d, u = heapq.heappop(queue)
        if u in visited:
            continue  # bản ghi cũ trong hàng đợi, đã có đường ngắn hơn
        visited.add(u)
        if wanted is not None and u in wanted:
            break
        for v, weight in graph.neighbors(u):
            new_dist = d + weight
            if new_dist < dist.get(v, math.inf):
                dist[v] = new_dist
                prev[v] = u
                heapq.heappush(queue, (new_dist, v))
    return dist, prev


def reconstruct_path(prev: Dict[str, str], source: str, target: str) -> List[str]:
    """Dựng lại đường đi từ bảng ``prev``. Chỉ gọi khi ``target`` đã tới được."""
    path = [target]
    while path[-1] != source:
        path.append(prev[path[-1]])
    path.reverse()
    return path


def shortest_path(graph: Graph, source: str, target: str) -> Optional[PathResult]:
    """Đường ngắn nhất từ ``source`` đến ``target``, hoặc ``None`` nếu không có."""
    return nearest(graph, source, [target])


def nearest(graph: Graph, source: str, targets: Iterable[str]) -> Optional[PathResult]:
    """Đích gần nhất trong ``targets`` tính từ ``source``, hoặc ``None``.

    Đích không tới được sẽ bị bỏ qua; nếu không đích nào tới được thì trả ``None``.
    """
    targets = list(targets)
    if not targets:
        return None
    dist, prev = dijkstra(graph, source, targets)
    reachable = [t for t in targets if t in dist]
    if not reachable:
        return None
    best = min(reachable, key=lambda t: dist[t])
    return PathResult(dist[best], tuple(reconstruct_path(prev, source, best)))


def _require_node(graph: Graph, node: str) -> None:
    if not graph.has_node(node):
        raise ValueError("Nút không tồn tại trong đồ thị: %s" % node)
