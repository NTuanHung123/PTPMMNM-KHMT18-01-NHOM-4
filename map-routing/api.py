"""Dịch vụ HTTP (tùy chọn) cho phần định tuyến.

Bọc ``RoutingService`` thành vài đường dẫn HTTP/JSON để hệ thống khác (ví dụ
web PHP) gọi được mà không cần import mã Python. Logic tìm đường vẫn nằm trong
``services/`` và ``algorithms/``; file này chỉ chuyển yêu cầu và kết quả.

Chạy (trong thư mục ``map-routing``):

    pip install -r requirements-api.txt
    uvicorn api:app --host 127.0.0.1 --port 8002

Các đường dẫn:

    GET  /health                                        kiểm tra dịch vụ
    GET  /locations                                     danh sách khu vực
    GET  /waste-types                                   mã và tên nhóm rác
    GET  /route?location_id=Z2&waste_type=huu_co        tìm tuyến
    POST /route                                         như trên, có thể kèm giả lập

Nội dung POST ``/route``:

    {"location_id": "Z2", "waste_type": "huu_co",
     "blocked_edges": ["R05"],              # tùy chọn: đường bị chặn
     "bin_status": {"B03": "full"}}         # tùy chọn: trạng thái thùng

Phần giả lập chỉ áp dụng cho riêng yêu cầu đó, không làm đổi dữ liệu.

Thành công trả về cùng JSON với ``RoutingService.find_route``. Lỗi trả về
``{"error": {"code", "message", "details"}}`` kèm mã HTTP tương ứng.

Dịch vụ không có xác thực nên chỉ nên chạy trong máy hoặc mạng nội bộ.
Thư mục dữ liệu mặc định là ``data/``, đổi bằng biến môi trường ROUTING_DATA_DIR.
"""

from __future__ import annotations

import os
from pathlib import Path
from typing import Any, Dict, List, Optional, Union

from fastapi import Body, FastAPI
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse

from services.bin_service import VALID_STATUSES
from services.errors import RoutingError, invalid_request
from services.routing_service import DEFAULT_DATA_DIR, RoutingService


def create_app(data_dir: Optional[Union[str, Path]] = None) -> FastAPI:
    data_dir = Path(data_dir or os.environ.get("ROUTING_DATA_DIR") or DEFAULT_DATA_DIR)
    service = RoutingService.from_files(data_dir)  # đọc ngay khi khởi động để lỗi dữ liệu hiện sớm

    app = FastAPI(title="Dịch vụ định tuyến thùng rác", version="1.0.0")

    @app.exception_handler(RoutingError)
    async def handle_routing_error(request, error: RoutingError) -> JSONResponse:
        return JSONResponse(status_code=error.http_status, content=error.to_dict())

    @app.exception_handler(RequestValidationError)
    async def handle_bad_body(request, error: RequestValidationError) -> JSONResponse:
        problem = invalid_request("body", "nội dung gửi lên phải là một đối tượng JSON")
        return JSONResponse(status_code=problem.http_status, content=problem.to_dict())

    @app.get("/health")
    def health() -> Dict[str, str]:
        return {"status": "ok"}

    @app.get("/locations")
    def locations() -> Dict[str, Any]:
        return {"locations": service.list_locations()}

    @app.get("/waste-types")
    def waste_types() -> Dict[str, Any]:
        return {"waste_types": service.bins.waste_types}

    @app.get("/route")
    def route_by_query(location_id: Optional[str] = None,
                       waste_type: Optional[str] = None) -> Dict[str, Any]:
        return service.find_route(location_id, waste_type)

    @app.post("/route")
    def route_by_body(payload: Dict[str, Any] = Body(...)) -> Dict[str, Any]:
        blocked = _blocked_edges(payload.get("blocked_edges"))
        statuses = _bin_status(payload.get("bin_status"))
        active = service
        if blocked or statuses:
            active = _scenario_service(data_dir, blocked, statuses)
        return active.find_route(payload.get("location_id"), payload.get("waste_type"))

    return app


def _blocked_edges(value: Any) -> List[str]:
    if value is None:
        return []
    if not isinstance(value, list) or not all(isinstance(v, str) for v in value):
        raise invalid_request("blocked_edges", "phải là danh sách mã cạnh đường")
    return value


def _bin_status(value: Any) -> Dict[str, str]:
    if value is None:
        return {}
    if not isinstance(value, dict) or not all(
        isinstance(k, str) and isinstance(v, str) for k, v in value.items()
    ):
        raise invalid_request("bin_status", "phải là đối tượng dạng {mã thùng: trạng thái}")
    return value


def _scenario_service(data_dir: Path, blocked: List[str], statuses: Dict[str, str]) -> RoutingService:
    """Dịch vụ riêng cho một yêu cầu có giả lập; dữ liệu gốc không bị thay đổi."""
    scenario = RoutingService.from_files(data_dir)
    if blocked:
        scenario.set_blocked_edges(blocked)  # báo INVALID_REQUEST nếu có cạnh không tồn tại
    known = {b.id for b in scenario.bins.all_bins()}
    for bin_id, status in statuses.items():
        if bin_id not in known:
            raise invalid_request("bin_status", "không có thùng %s" % bin_id)
        if status not in VALID_STATUSES:
            raise invalid_request("bin_status", "trạng thái không hợp lệ: %s" % status)
        scenario.bins.set_status(bin_id, status)
    return scenario


app = create_app()


if __name__ == "__main__":
    import uvicorn

    uvicorn.run(app, host="127.0.0.1", port=8002)
