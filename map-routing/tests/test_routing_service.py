import json
from pathlib import Path

import pytest

from services.errors import ErrorCode, RoutingError
from services.routing_service import RoutingService

DATA = Path(__file__).resolve().parent.parent / "data"


@pytest.fixture
def service():
    return RoutingService.from_files(DATA)


def error_code(callable_, *args):
    with pytest.raises(RoutingError) as info:
        callable_(*args)
    return info.value.code


def test_result_shape_and_json_serializable(service):
    result = service.find_route("Z2", "huu_co")
    assert set(result) == {"location", "waste_type", "bin", "route"}
    assert result["location"] == {"id": "Z2", "name": "Tòa Giảng đường 1"}
    assert result["waste_type"] == {"code": "huu_co", "name": "Rác hữu cơ"}
    assert set(result["route"]) == {"cost", "points", "roads", "image"}
    json.dumps(result, ensure_ascii=False)  # không được lỗi


def test_picks_nearest_matching_bin_and_cost_matches_formula(service):
    # Z2 và B03 cùng nằm trên cạnh R08, nên chi phí = đoạn dọc đường + đoạn nối B03.
    roads = json.loads((DATA / "roads.json").read_text(encoding="utf-8"))
    bins = {b["id"]: b for b in json.loads((DATA / "bins.json").read_text(encoding="utf-8"))["bins"]}
    areas = {a["id"]: a for a in json.loads((DATA / "locations.json").read_text(encoding="utf-8"))["areas"]}
    r08 = next(e for e in roads["edges"] if e["id"] == "R08")
    start = areas["Z2"]["routing_destination"]["position_ratio"]
    access = bins["B03"]["road_access"]
    expected = abs(access["position_ratio"] - start) * r08["weight"] + access["connector_weight"]

    result = service.find_route("Z2", "huu_co")
    assert result["bin"]["id"] == "B03"
    assert result["route"]["cost"] == pytest.approx(expected, abs=1e-5)
    assert [r["id"] for r in result["route"]["roads"]] == ["R08"]


def test_route_points_start_at_zone_and_end_at_the_bin(service):
    result = service.find_route("Z2", "huu_co")
    points = result["route"]["points"]
    assert points[-1] == result["bin"]["position"]
    assert all(points[i] != points[i + 1] for i in range(len(points) - 1))  # không trùng liên tiếp


def test_bin_in_the_same_zone_is_chosen_when_it_accepts_the_waste(service):
    result = service.find_route("Z2", "tai_che")
    assert result["bin"]["id"] == "B02"
    assert result["route"]["cost"] < 0.01  # chỉ còn đoạn nối thùng
    assert result["route"]["roads"] == []  # không phải đi trên đường nào


def test_full_bin_is_skipped_and_cost_does_not_decrease(service):
    before = service.find_route("Z2", "huu_co")
    service.bins.set_status("B03", "full")
    after = service.find_route("Z2", "huu_co")
    assert after["bin"]["id"] != "B03"
    assert after["route"]["cost"] >= before["route"]["cost"]


def test_no_available_bin_when_every_matching_bin_is_unusable(service):
    for b in service.bins.bins_accepting("nguy_hai"):
        service.bins.set_status(b.id, "maintenance")
    assert error_code(service.find_route, "Z1", "nguy_hai") == ErrorCode.NO_AVAILABLE_BIN


def test_input_errors(service):
    assert error_code(service.find_route, "Z99", "tai_che") == ErrorCode.LOCATION_NOT_FOUND
    assert error_code(service.find_route, "Z1", "giay") == ErrorCode.INVALID_WASTE_TYPE
    assert error_code(service.find_route, None, "tai_che") == ErrorCode.INVALID_REQUEST
    assert error_code(service.find_route, "", "tai_che") == ErrorCode.INVALID_REQUEST
    assert error_code(service.find_route, "Z1", None) == ErrorCode.INVALID_REQUEST
    assert error_code(service.find_route, "Z1", 5) == ErrorCode.INVALID_REQUEST


def test_blocked_gate_road_gives_no_route(service):
    # R03 là đoạn duy nhất nối trục phía tây với mạng đường trong trường.
    service.set_blocked_edges(["R03"])
    assert error_code(service.find_route, "Z6", "nguy_hai") == ErrorCode.NO_ROUTE


def test_blocked_road_forces_a_detour_and_can_be_cleared(service):
    open_result = service.find_route("Z6", "nguy_hai")
    used = [r["id"] for r in open_result["route"]["roads"]]
    assert "R05" in used

    service.set_blocked_edges(["R05"])
    detour = service.find_route("Z6", "nguy_hai")
    assert "R05" not in [r["id"] for r in detour["route"]["roads"]]
    assert detour["route"]["cost"] > open_result["route"]["cost"]

    service.set_blocked_edges([])
    assert service.find_route("Z6", "nguy_hai")["route"]["cost"] == open_result["route"]["cost"]


def test_blocked_edges_accepts_a_one_shot_iterable():
    service = RoutingService.from_files(DATA, blocked_edges=(e for e in ["R03"]))
    assert error_code(service.find_route, "Z6", "tai_che") == ErrorCode.NO_ROUTE


def test_set_blocked_edges_rejects_unknown_edge(service):
    assert error_code(service.set_blocked_edges, ["R99"]) == ErrorCode.INVALID_REQUEST
    assert service.find_route("Z2", "huu_co")["bin"]["id"] == "B03"  # đồ thị cũ vẫn dùng được


def test_every_zone_can_reach_a_bin_for_every_waste_type(service):
    for location in service.list_locations():
        for code in service.bins.waste_types:
            result = service.find_route(location["id"], code)
            assert result["route"]["points"]
            assert result["route"]["cost"] >= 0


def test_list_locations(service):
    locations = service.list_locations()
    assert len(locations) == 18
    assert locations[0] == {"id": "Z1", "name": "Tòa Hiệu bộ"}


def test_missing_data_directory_raises_data_error(tmp_path):
    assert error_code(RoutingService.from_files, tmp_path / "khong_co") == ErrorCode.DATA_ERROR
