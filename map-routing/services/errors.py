"""Mã lỗi và thông báo lỗi thống nhất cho phần định tuyến.

Đề bài yêu cầu mọi trường hợp lỗi đều có mã lỗi và thông báo để frontend trình
bày rõ ràng. Module này gom chúng vào một chỗ để ``bin_service`` và
``routing_service`` chỉ cần ``raise``, còn lớp gọi (API của Minh, giao diện của
Hoàng) chỉ cần đọc ``error.to_dict()``.

Cách dùng:

    from services.errors import RoutingError, location_not_found

    raise location_not_found("Z99")

    try:
        ...
    except RoutingError as error:
        response = error.to_dict()   # {"error": {"code": ..., "message": ..., "details": ...}}
        status = error.http_status   # gợi ý mã HTTP nếu trả qua API
"""

from __future__ import annotations

from enum import Enum
from typing import Any, Dict, Iterable, Optional


class ErrorCode(str, Enum):
    """Các mã lỗi. Frontend dựa vào mã này (không dựa vào câu chữ thông báo)."""

    INVALID_REQUEST = "INVALID_REQUEST"          # thiếu hoặc sai tham số đầu vào
    LOCATION_NOT_FOUND = "LOCATION_NOT_FOUND"    # location_id không có trong dữ liệu
    INVALID_WASTE_TYPE = "INVALID_WASTE_TYPE"    # mã nhóm rác không thuộc 4 nhóm
    NO_AVAILABLE_BIN = "NO_AVAILABLE_BIN"        # không có thùng đúng nhóm và còn dùng được
    NO_ROUTE = "NO_ROUTE"                        # có thùng phù hợp nhưng không có đường tới
    DATA_ERROR = "DATA_ERROR"                    # dữ liệu bản đồ thiếu hoặc hỏng


# Mã HTTP gợi ý và thông báo mặc định cho từng mã lỗi.
_INFO: Dict[ErrorCode, tuple] = {
    ErrorCode.INVALID_REQUEST: (400, "Yêu cầu không hợp lệ. Vui lòng kiểm tra lại thông tin gửi lên."),
    ErrorCode.LOCATION_NOT_FOUND: (404, "Không tìm thấy khu vực đã chọn. Vui lòng chọn lại địa điểm."),
    ErrorCode.INVALID_WASTE_TYPE: (400, "Nhóm rác không hợp lệ. Vui lòng chọn lại nhóm rác."),
    ErrorCode.NO_AVAILABLE_BIN: (404, "Hiện chưa có thùng rác phù hợp sẵn sàng sử dụng. Vui lòng thử lại sau."),
    ErrorCode.NO_ROUTE: (404, "Không tìm thấy đường đến thùng rác phù hợp. Có thể đường đang bị chặn."),
    ErrorCode.DATA_ERROR: (500, "Dữ liệu bản đồ đang gặp lỗi. Vui lòng thử lại sau."),
}


class RoutingError(Exception):
    """Lỗi nghiệp vụ của phần định tuyến, luôn có mã lỗi và thông báo."""

    def __init__(
        self,
        code: ErrorCode,
        message: Optional[str] = None,
        details: Optional[Dict[str, Any]] = None,
    ) -> None:
        self.code = code
        self.message = message or _INFO[code][1]
        self.details = dict(details) if details else {}
        super().__init__("%s: %s" % (code.value, self.message))

    @property
    def http_status(self) -> int:
        return _INFO[self.code][0]

    def to_dict(self) -> Dict[str, Any]:
        """Dạng JSON gửi cho frontend."""
        return {
            "error": {
                "code": self.code.value,
                "message": self.message,
                "details": self.details,
            }
        }


# Hàm tạo lỗi: dùng ``raise location_not_found("Z99")`` để thông báo nhất quán.
# ``details`` chứa dữ kiện thô để frontend hoặc log dùng, không cần hiển thị.
def invalid_request(field: str, reason: str) -> RoutingError:
    return RoutingError(
        ErrorCode.INVALID_REQUEST,
        "Yêu cầu không hợp lệ: %s (%s)." % (field, reason),
        {"field": field, "reason": reason},
    )


def location_not_found(location_id: Any) -> RoutingError:
    return RoutingError(
        ErrorCode.LOCATION_NOT_FOUND,
        "Không tìm thấy khu vực «%s». Vui lòng chọn lại địa điểm." % location_id,
        {"location_id": location_id},
    )


def invalid_waste_type(waste_type: Any, valid_types: Iterable[str] = ()) -> RoutingError:
    return RoutingError(
        ErrorCode.INVALID_WASTE_TYPE,
        "Nhóm rác «%s» không hợp lệ. Vui lòng chọn lại nhóm rác." % waste_type,
        {"waste_type": waste_type, "valid_types": sorted(valid_types)},
    )


def no_available_bin(location_id: str, waste_type: str) -> RoutingError:
    return RoutingError(
        ErrorCode.NO_AVAILABLE_BIN,
        details={"location_id": location_id, "waste_type": waste_type},
    )


def no_route(location_id: str, waste_type: str) -> RoutingError:
    return RoutingError(
        ErrorCode.NO_ROUTE,
        details={"location_id": location_id, "waste_type": waste_type},
    )


def data_error(reason: str) -> RoutingError:
    return RoutingError(ErrorCode.DATA_ERROR, details={"reason": reason})
