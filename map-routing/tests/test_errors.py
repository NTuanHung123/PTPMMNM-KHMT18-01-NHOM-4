import json

import pytest

from services.errors import (
    ErrorCode,
    RoutingError,
    data_error,
    invalid_request,
    invalid_waste_type,
    location_not_found,
    no_available_bin,
    no_route,
)


def test_every_error_code_has_a_default_message_and_status():
    for code in ErrorCode:
        error = RoutingError(code)
        assert error.message
        assert 400 <= error.http_status < 600


def test_to_dict_shape_and_json_serializable():
    error = no_route("Z2", "huu_co")
    payload = error.to_dict()
    assert payload == {
        "error": {
            "code": "NO_ROUTE",
            "message": error.message,
            "details": {"location_id": "Z2", "waste_type": "huu_co"},
        }
    }
    json.dumps(payload, ensure_ascii=False)  # không được lỗi


def test_factories_use_the_right_code_and_status():
    cases = [
        (invalid_request("location_id", "bị thiếu"), ErrorCode.INVALID_REQUEST, 400),
        (location_not_found("Z99"), ErrorCode.LOCATION_NOT_FOUND, 404),
        (invalid_waste_type("giay", ["tai_che"]), ErrorCode.INVALID_WASTE_TYPE, 400),
        (no_available_bin("Z1", "nguy_hai"), ErrorCode.NO_AVAILABLE_BIN, 404),
        (no_route("Z1", "tai_che"), ErrorCode.NO_ROUTE, 404),
        (data_error("thiếu roads.json"), ErrorCode.DATA_ERROR, 500),
    ]
    for error, code, status in cases:
        assert error.code == code
        assert error.http_status == status


def test_messages_mention_the_bad_value():
    assert "Z99" in location_not_found("Z99").message
    assert "giay" in invalid_waste_type("giay").message


def test_invalid_waste_type_lists_valid_types_sorted():
    error = invalid_waste_type("x", ["tai_che", "huu_co"])
    assert error.details["valid_types"] == ["huu_co", "tai_che"]


def test_custom_message_overrides_default_and_details_are_copied():
    details = {"a": 1}
    error = RoutingError(ErrorCode.NO_ROUTE, "tin nhắn riêng", details)
    details["a"] = 2
    assert error.message == "tin nhắn riêng"
    assert error.details == {"a": 1}


def test_is_raisable_and_str_contains_code():
    with pytest.raises(RoutingError) as info:
        raise location_not_found("Z99")
    assert "LOCATION_NOT_FOUND" in str(info.value)
