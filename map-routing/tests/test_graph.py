import json
from pathlib import Path

import pytest

from algorithms.graph import AccessPoint, Graph, junction_id

DATA = Path(__file__).resolve().parent.parent / "data"


def make_roads(status_r2="open"):
    """Mạng nhỏ: A --R1-- B --R2-- C, cạnh R2 gấp khúc."""
    return {
        "source": {"image_width": 100, "image_height": 100},
        "nodes": [
            {"id": "A", "x": 0.0, "y": 0.0},
            {"id": "B", "x": 0.5, "y": 0.0},
            {"id": "C", "x": 0.5, "y": 0.5},
        ],
        "edges": [
            {"id": "R1", "from": "A", "to": "B", "direction": "both", "status": "open",
             "weight": 0.5, "geometry": [{"x": 0.0, "y": 0.0}, {"x": 0.5, "y": 0.0}]},
            {"id": "R2", "from": "B", "to": "C", "direction": "both", "status": status_r2,
             "weight": 0.5, "geometry": [{"x": 0.5, "y": 0.0}, {"x": 0.5, "y": 0.5}]},
        ],
    }


def weight(graph, u, v):
    return dict(graph.neighbors(u))[v]


def test_basic_two_way_edges():
    g = Graph.from_roads(make_roads())
    assert weight(g, "A", "B") == pytest.approx(0.5)
    assert weight(g, "B", "A") == pytest.approx(0.5)
    assert set(g.nodes()) == {"A", "B", "C"}


def test_edge_is_split_at_access_points_and_weights_add_up():
    pts = [
        AccessPoint("P2", "R1", 0.75, connector_weight=0.1),
        AccessPoint("P1", "R1", 0.25, connector_weight=0.2),  # cố ý đảo thứ tự
    ]
    g = Graph.from_roads(make_roads(), pts)
    j1, j2 = junction_id("P1"), junction_id("P2")
    assert weight(g, "A", j1) == pytest.approx(0.125)
    assert weight(g, j1, j2) == pytest.approx(0.25)
    assert weight(g, j2, "B") == pytest.approx(0.125)
    total = weight(g, "A", j1) + weight(g, j1, j2) + weight(g, j2, "B")
    assert total == pytest.approx(0.5)  # chia nhỏ không làm đổi độ dài cạnh
    assert weight(g, j1, "P1") == pytest.approx(0.2)  # đoạn nối thùng
    assert weight(g, "P2", j2) == pytest.approx(0.1)


def test_blocked_status_cuts_edge_but_keeps_access_point_isolated():
    g = Graph.from_roads(make_roads(status_r2="blocked"), [AccessPoint("P", "R2", 0.5)])
    assert "C" not in dict(g.neighbors("B"))
    assert dict(g.neighbors(junction_id("P"))).keys() == {"P"}  # chỉ còn đoạn nối


def test_blocked_edges_argument():
    g = Graph.from_roads(make_roads(), blocked_edges=["R1"])
    assert "B" not in dict(g.neighbors("A"))
    assert "C" in dict(g.neighbors("B"))


def test_missing_status_is_treated_as_open():
    roads = make_roads()
    del roads["edges"][0]["status"]
    g = Graph.from_roads(roads)
    assert "B" in dict(g.neighbors("A"))


@pytest.mark.parametrize(
    "point, kwargs",
    [
        (AccessPoint("P", "R9", 0.5), {}),            # cạnh không tồn tại
        (AccessPoint("P", "R1", 1.5), {}),            # ratio ngoài 0..1
        (AccessPoint("P", "R1", 0.5, -1.0), {}),      # connector âm
        (AccessPoint("A", "R1", 0.5), {}),            # trùng id nút có sẵn
    ],
)
def test_invalid_access_points_raise(point, kwargs):
    with pytest.raises(ValueError):
        Graph.from_roads(make_roads(), [point], **kwargs)


def test_duplicate_access_point_ids_raise():
    pts = [AccessPoint("P", "R1", 0.2), AccessPoint("P", "R1", 0.4)]
    with pytest.raises(ValueError):
        Graph.from_roads(make_roads(), pts)


def test_unknown_blocked_edge_and_bad_status_raise():
    with pytest.raises(ValueError):
        Graph.from_roads(make_roads(), blocked_edges=["R9"])
    with pytest.raises(ValueError):
        Graph.from_roads(make_roads(status_r2="closed"))


def test_path_geometry_follows_the_road():
    g = Graph.from_roads(make_roads(), [AccessPoint("P", "R1", 0.5, 0.05, position=(0.25, 0.1))])
    path = ["A", junction_id("P"), "P"]
    points = g.path_geometry(path)
    assert points[0] == (0.0, 0.0)
    assert points[1] == pytest.approx((0.25, 0.0))
    assert points[-1] == (0.25, 0.1)


def test_real_data_builds_with_all_bins():
    roads = json.loads((DATA / "roads.json").read_text(encoding="utf-8"))
    bins = json.loads((DATA / "bins.json").read_text(encoding="utf-8"))["bins"]
    pts = []
    for b in bins:
        ra, c = b["road_access"], b["coordinates"]
        pts.append(AccessPoint("BIN:" + b["id"], ra["edge_id"], ra["position_ratio"],
                               ra["connector_weight"], (c["x"], c["y"])))
    g = Graph.from_roads(roads, pts)
    assert len(pts) == 18
    for p in pts:
        assert g.has_node(p.id) and g.has_node(junction_id(p.id))
        assert dict(g.neighbors(junction_id(p.id)))  # có đường đi ra từ cạnh
