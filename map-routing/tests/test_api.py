import pytest

# Bộ test cốt lõi vẫn chạy được khi chưa cài FastAPI; chỉ bỏ qua test của API.
pytest.importorskip("fastapi")
pytest.importorskip("httpx")

from fastapi.testclient import TestClient  # noqa: E402

from api import create_app  # noqa: E402


@pytest.fixture(scope="module")
def client():
    return TestClient(create_app())


def error_code(response):
    return response.json()["error"]["code"]


def test_health(client):
    assert client.get("/health").json() == {"status": "ok"}


def test_lists(client):
    locations = client.get("/locations").json()["locations"]
    assert len(locations) == 18 and locations[0] == {"id": "Z1", "name": "Tòa Hiệu bộ"}
    waste = client.get("/waste-types").json()["waste_types"]
    assert set(waste) == {"tai_che", "huu_co", "nguy_hai", "rac_con_lai"}


def test_get_route(client):
    response = client.get("/route", params={"location_id": "Z2", "waste_type": "huu_co"})
    assert response.status_code == 200
    body = response.json()
    assert body["bin"]["id"] == "B03" and body["route"]["points"]
    assert "Rác hữu cơ" in response.text  # tiếng Việt không bị mã hóa thành \uXXXX


def test_post_route_matches_get(client):
    get = client.get("/route", params={"location_id": "Z2", "waste_type": "huu_co"}).json()
    post = client.post("/route", json={"location_id": "Z2", "waste_type": "huu_co"}).json()
    assert get == post


def test_post_with_bin_status_override_changes_the_bin_for_this_request_only(client):
    body = {"location_id": "Z2", "waste_type": "huu_co", "bin_status": {"B03": "full"}}
    assert client.post("/route", json=body).json()["bin"]["id"] != "B03"
    again = client.get("/route", params={"location_id": "Z2", "waste_type": "huu_co"}).json()
    assert again["bin"]["id"] == "B03"  # dữ liệu gốc không bị đổi


def test_post_with_blocked_edges(client):
    body = {"location_id": "Z6", "waste_type": "nguy_hai", "blocked_edges": ["R03"]}
    response = client.post("/route", json=body)
    assert response.status_code == 404 and error_code(response) == "NO_ROUTE"
    detour = client.post("/route", json={**body, "blocked_edges": ["R05"]}).json()
    assert "R05" not in [r["id"] for r in detour["route"]["roads"]]


def test_no_available_bin(client):
    full = {b: "full" for b in ["B08", "B10", "B11", "B13", "B15", "B17"]}
    response = client.post("/route", json={"location_id": "Z1", "waste_type": "nguy_hai",
                                           "bin_status": full})
    assert response.status_code == 404 and error_code(response) == "NO_AVAILABLE_BIN"


@pytest.mark.parametrize("params, status, code", [
    ({"location_id": "Z99", "waste_type": "tai_che"}, 404, "LOCATION_NOT_FOUND"),
    ({"location_id": "Z1", "waste_type": "giay"}, 400, "INVALID_WASTE_TYPE"),
    ({"location_id": "Z1"}, 400, "INVALID_REQUEST"),
    ({}, 400, "INVALID_REQUEST"),
])
def test_get_route_errors(client, params, status, code):
    response = client.get("/route", params=params)
    assert response.status_code == status and error_code(response) == code


@pytest.mark.parametrize("body", [
    {"location_id": "Z1", "waste_type": "tai_che", "blocked_edges": ["R99"]},
    {"location_id": "Z1", "waste_type": "tai_che", "blocked_edges": "R03"},
    {"location_id": "Z1", "waste_type": "tai_che", "bin_status": {"B99": "full"}},
    {"location_id": "Z1", "waste_type": "tai_che", "bin_status": {"B01": "broken"}},
    {"location_id": "Z1", "waste_type": "tai_che", "bin_status": ["B01"]},
])
def test_bad_overrides_are_invalid_requests(client, body):
    response = client.post("/route", json=body)
    assert response.status_code == 400 and error_code(response) == "INVALID_REQUEST"


@pytest.mark.parametrize("kwargs", [
    {"content": "khong phai json", "headers": {"Content-Type": "application/json"}},
    {"json": ["Z1", "tai_che"]},
])
def test_bad_body_is_an_invalid_request(client, kwargs):
    response = client.post("/route", **kwargs)
    assert response.status_code == 400 and error_code(response) == "INVALID_REQUEST"


def test_missing_data_dir_fails_fast(tmp_path):
    from services.errors import RoutingError

    with pytest.raises(RoutingError):
        create_app(tmp_path / "khong_co")
