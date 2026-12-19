import copy
import json
from pathlib import Path

import pytest

from services.bin_service import BinService, bin_node_id
from services.errors import ErrorCode, RoutingError

DATA = Path(__file__).resolve().parent.parent / "data"


@pytest.fixture
def service():
    return BinService.from_file(DATA / "bins.json")


def ids(bins):
    return [b.id for b in bins]


def sample_data():
    return {
        "waste_types": {"tai_che": "Rác tái chế", "huu_co": "Rác hữu cơ"},
        "bins": [
            {"id": "B1", "location_id": "Z1", "waste_types": ["tai_che"], "status": "active",
             "coordinates": {"x": 0.1, "y": 0.2},
             "road_access": {"edge_id": "R1", "position_ratio": 0.5, "connector_weight": 0.01}},
        ],
    }


def test_real_data_loads_18_bins_and_4_waste_types(service):
    assert len(service.all_bins()) == 18
    assert set(service.waste_types) == {"tai_che", "huu_co", "nguy_hai", "rac_con_lai"}
    assert service.waste_types["tai_che"] == "Rác tái chế"


def test_filters_by_waste_type_on_real_data(service):
    assert len(service.available_bins("tai_che")) == 18
    assert len(service.available_bins("rac_con_lai")) == 18
    assert ids(service.available_bins("huu_co")) == ["B03", "B08", "B09", "B10", "B16", "B17"]
    assert ids(service.available_bins("nguy_hai")) == ["B08", "B10", "B11", "B13", "B15", "B17"]


def test_full_and_maintenance_bins_are_never_available(service):
    service.set_status("B08", "full")
    service.set_status("B09", "maintenance")
    available = ids(service.available_bins("huu_co"))
    assert "B08" not in available and "B09" not in available
    # vẫn là thùng nhận nhóm rác này, chỉ là không khả dụng
    assert "B08" in ids(service.bins_accepting("huu_co"))


def test_all_bins_unavailable_gives_empty_list_not_error(service):
    for b in service.bins_accepting("nguy_hai"):
        service.set_status(b.id, "full")
    assert service.available_bins("nguy_hai") == []


def test_set_status_validates(service):
    with pytest.raises(ValueError):
        service.set_status("B01", "broken")
    with pytest.raises(RoutingError) as info:
        service.set_status("B99", "full")
    assert info.value.code == ErrorCode.DATA_ERROR


@pytest.mark.parametrize("bad", ["giay", "", None, 5, ["tai_che"]])
def test_invalid_waste_type_raises(service, bad):
    with pytest.raises(RoutingError) as info:
        service.available_bins(bad)
    assert info.value.code == ErrorCode.INVALID_WASTE_TYPE


def test_access_points_match_the_data(service):
    points = service.access_points()
    assert len(points) == 18
    b01 = next(p for p in points if p.id == bin_node_id("B01"))
    assert b01.id == "BIN:B01"
    assert b01.edge_id == "R04"
    assert b01.position_ratio == pytest.approx(0.79235)
    assert b01.connector_weight == pytest.approx(0.054167)


def test_get_bin_and_properties(service):
    b = service.get_bin("B03")
    assert b.location_id == "Z3" and b.node_id == "BIN:B03"
    assert b.accepts("huu_co") and not b.accepts("nguy_hai")
    assert b.is_available


@pytest.mark.parametrize(
    "mutate",
    [
        lambda d: d["bins"][0].pop("status"),                          # thiếu trường
        lambda d: d["bins"][0].update(status="broken"),                # status lạ
        lambda d: d["bins"][0].update(waste_types=["kim_loai"]),       # nhóm rác lạ
        lambda d: d["bins"].append(copy.deepcopy(d["bins"][0])),       # trùng id
        lambda d: d.pop("waste_types"),                                # thiếu danh mục nhóm rác
    ],
)
def test_malformed_data_raises_data_error(mutate):
    data = sample_data()
    mutate(data)
    with pytest.raises(RoutingError) as info:
        BinService(data)
    assert info.value.code == ErrorCode.DATA_ERROR


def test_valid_sample_data_loads():
    assert ids(BinService(sample_data()).all_bins()) == ["B1"]


def test_missing_or_broken_file_raises_data_error(tmp_path):
    with pytest.raises(RoutingError) as info:
        BinService.from_file(tmp_path / "khong_co.json")
    assert info.value.code == ErrorCode.DATA_ERROR
    broken = tmp_path / "hong.json"
    broken.write_text("{ not json", encoding="utf-8")
    with pytest.raises(RoutingError):
        BinService.from_file(broken)
