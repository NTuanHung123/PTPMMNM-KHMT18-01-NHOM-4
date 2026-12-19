import json
import math
from pathlib import Path

import pytest

from algorithms.dijkstra import dijkstra, nearest, reconstruct_path, shortest_path
from algorithms.graph import AccessPoint, Graph, junction_id

DATA = Path(__file__).resolve().parent.parent / "data"


def small_graph():
    """A-B-C-D theo đường dài (1+1+1) và đường tắt A-D (2.5); E đứng riêng."""
    g = Graph()
    for node in "ABCDE":
        g.add_node(node, (0.0, 0.0))
    g.add_edge("A", "B", 1.0, "e1", [(0, 0), (0, 0)])
    g.add_edge("B", "C", 1.0, "e2", [(0, 0), (0, 0)])
    g.add_edge("C", "D", 1.0, "e3", [(0, 0), (0, 0)])
    g.add_edge("A", "D", 2.5, "e4", [(0, 0), (0, 0)])
    return g


def test_picks_the_cheaper_route():
    result = shortest_path(small_graph(), "A", "D")
    assert result.cost == pytest.approx(2.5)
    assert result.path == ("A", "D")


def test_detour_when_shortcut_is_expensive():
    g = Graph()
    for node in "ABCD":
        g.add_node(node, (0.0, 0.0))
    g.add_edge("A", "B", 1.0, "e1", [(0, 0), (0, 0)])
    g.add_edge("B", "C", 1.0, "e2", [(0, 0), (0, 0)])
    g.add_edge("C", "D", 1.0, "e3", [(0, 0), (0, 0)])
    g.add_edge("A", "D", 9.0, "e4", [(0, 0), (0, 0)])
    result = shortest_path(g, "A", "D")
    assert result.cost == pytest.approx(3.0)
    assert result.path == ("A", "B", "C", "D")


def test_source_equals_target():
    result = shortest_path(small_graph(), "A", "A")
    assert result.cost == 0.0
    assert result.path == ("A",)


def test_unreachable_returns_none():
    assert shortest_path(small_graph(), "A", "E") is None


def test_unknown_nodes_raise():
    with pytest.raises(ValueError):
        shortest_path(small_graph(), "A", "Z")
    with pytest.raises(ValueError):
        shortest_path(small_graph(), "Z", "A")


def test_nearest_picks_closest_target_and_skips_unreachable():
    g = small_graph()
    result = nearest(g, "A", ["D", "C", "E"])
    assert result.target == "C"  # A-B-C = 2.0 < A-D = 2.5; E không tới được
    assert result.cost == pytest.approx(2.0)


def test_nearest_with_no_reachable_target_or_empty_list():
    assert nearest(small_graph(), "A", ["E"]) is None
    assert nearest(small_graph(), "A", []) is None


def test_reconstruct_path():
    dist, prev = dijkstra(small_graph(), "A")
    assert reconstruct_path(prev, "A", "C") == ["A", "B", "C"]
    assert dist["C"] == pytest.approx(2.0)


# ----------------------------------------------------------------------
# Dữ liệu thật
# ----------------------------------------------------------------------
def real_graph(blocked_edges=()):
    roads = json.loads((DATA / "roads.json").read_text(encoding="utf-8"))
    bins = json.loads((DATA / "bins.json").read_text(encoding="utf-8"))["bins"]
    points = []
    for b in bins:
        ra, c = b["road_access"], b["coordinates"]
        points.append(AccessPoint("BIN:" + b["id"], ra["edge_id"], ra["position_ratio"],
                                  ra["connector_weight"], (c["x"], c["y"])))
    return Graph.from_roads(roads, points, blocked_edges), points


def bellman_ford(graph, source):
    """Cách tính độc lập để đối chiếu kết quả Dijkstra."""
    dist = {n: math.inf for n in graph.nodes()}
    dist[source] = 0.0
    for _ in range(len(dist)):
        changed = False
        for u in graph.nodes():
            for v, w in graph.neighbors(u):
                if dist[u] + w < dist[v] - 1e-12:
                    dist[v] = dist[u] + w
                    changed = True
        if not changed:
            break
    return dist


def test_real_data_matches_bellman_ford():
    graph, points = real_graph()
    expected = bellman_ford(graph, "BIN:B01")
    dist, _ = dijkstra(graph, "BIN:B01")
    for p in points:
        assert dist[p.id] == pytest.approx(expected[p.id])


def test_real_data_path_cost_equals_sum_of_segments():
    graph, _ = real_graph()
    result = shortest_path(graph, "BIN:B01", "BIN:B17")
    total = sum(dict(graph.neighbors(u))[v] for u, v in zip(result.path, result.path[1:]))
    assert result.cost == pytest.approx(total)
    assert result.path[0] == "BIN:B01" and result.path[-1] == "BIN:B17"


def test_real_data_blocked_edge_forces_a_longer_detour():
    graph, _ = real_graph()
    open_result = shortest_path(graph, "BIN:B06", "BIN:B08")
    used = {graph.segment(u, v).edge_id for u, v in zip(open_result.path, open_result.path[1:])}
    assert "R05" in used  # tuyến thường đi qua R05

    blocked_graph, _ = real_graph(blocked_edges=["R05"])
    blocked_result = shortest_path(blocked_graph, "BIN:B06", "BIN:B08")
    assert blocked_result is not None  # mạng đường có vòng nên vẫn còn đường vòng
    assert blocked_result.cost > open_result.cost
    edges_used = {blocked_graph.segment(u, v).edge_id
                  for u, v in zip(blocked_result.path, blocked_result.path[1:])}
    assert "R05" not in edges_used


def test_real_data_blocking_the_gate_road_cuts_off_the_gate_bin():
    # R03 là đoạn duy nhất nối trục phía tây với mạng đường trong trường.
    graph, _ = real_graph(blocked_edges=["R03"])
    assert shortest_path(graph, "BIN:B06", "BIN:B08") is None


def test_real_data_bin_on_blocked_edge_becomes_unreachable():
    # B01 nằm trên cạnh R04; chặn R04 thì từ nơi khác không tới được B01.
    graph, _ = real_graph(blocked_edges=["R04"])
    assert shortest_path(graph, "BIN:B02", "BIN:B01") is None
