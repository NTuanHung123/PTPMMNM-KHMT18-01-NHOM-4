"""Quản lý thùng rác: đọc dữ liệu, kiểm tra nhóm rác, lọc thùng khả dụng.

Module này trả lời hai câu hỏi cho ``routing_service``:
  1. Nhóm rác người dùng chọn có hợp lệ không?
  2. Những thùng nào nhận nhóm rác đó và đang dùng được (``active``)?

Cách dùng:

    from services.bin_service import BinService

    bins = BinService.from_file("data/bins.json")
    candidates = bins.available_bins("huu_co")      # thùng đúng nhóm, còn active
    points = bins.access_points()                   # để dựng Graph

Thùng đầy (``full``) hoặc đang bảo trì (``maintenance``) vẫn nằm trong dữ liệu
nhưng không bao giờ được chọn làm đích.
"""

from __future__ import annotations

import json
from dataclasses import dataclass, replace
from pathlib import Path
from typing import Dict, List, Tuple, Union

from algorithms.graph import AccessPoint, Point
from services.errors import data_error, invalid_waste_type

BIN_NODE_PREFIX = "BIN:"

STATUS_ACTIVE = "active"
STATUS_FULL = "full"
STATUS_MAINTENANCE = "maintenance"
VALID_STATUSES = (STATUS_ACTIVE, STATUS_FULL, STATUS_MAINTENANCE)


def bin_node_id(bin_id: str) -> str:
    """Tên nút của thùng trong đồ thị, ví dụ ``"BIN:B01"``."""
    return BIN_NODE_PREFIX + bin_id


@dataclass(frozen=True)
class Bin:
    """Một thùng rác cùng thông tin cần để tìm đường tới nó."""

    id: str
    location_id: str
    waste_types: Tuple[str, ...]
    status: str
    position: Point            # tọa độ chuẩn hóa của biểu tượng thùng
    edge_id: str               # cạnh đường mà thùng nối vào
    position_ratio: float      # vị trí điểm nối trên cạnh (0 đến 1)
    connector_weight: float    # trọng số đoạn nối từ thùng đến cạnh đường

    @property
    def node_id(self) -> str:
        return bin_node_id(self.id)

    @property
    def is_available(self) -> bool:
        return self.status == STATUS_ACTIVE

    def accepts(self, waste_type: str) -> bool:
        return waste_type in self.waste_types

    def access_point(self) -> AccessPoint:
        return AccessPoint(
            id=self.node_id,
            edge_id=self.edge_id,
            position_ratio=self.position_ratio,
            connector_weight=self.connector_weight,
            position=self.position,
        )


class BinService:
    """Kho thùng rác trong bộ nhớ, dựng từ nội dung ``bins.json``."""

    def __init__(self, bins_data: dict) -> None:
        try:
            self._waste_types: Dict[str, str] = dict(bins_data["waste_types"])
            self._bins: Dict[str, Bin] = {}
            for raw in bins_data["bins"]:
                bin_ = self._parse_bin(raw)
                if bin_.id in self._bins:
                    raise ValueError("id thùng bị trùng: %s" % bin_.id)
                self._bins[bin_.id] = bin_
        except (KeyError, TypeError, ValueError) as exc:
            raise data_error("bins.json không hợp lệ: %s" % exc) from exc

    @classmethod
    def from_file(cls, path: Union[str, Path]) -> "BinService":
        try:
            text = Path(path).read_text(encoding="utf-8")
            return cls(json.loads(text))
        except (OSError, json.JSONDecodeError) as exc:
            raise data_error("không đọc được %s: %s" % (path, exc)) from exc

    def _parse_bin(self, raw: dict) -> Bin:
        waste_types = tuple(raw["waste_types"])
        unknown = [t for t in waste_types if t not in self._waste_types]
        if unknown:
            raise ValueError("thùng %s có nhóm rác lạ: %s" % (raw["id"], unknown))
        if raw["status"] not in VALID_STATUSES:
            raise ValueError("thùng %s có status lạ: %r" % (raw["id"], raw["status"]))
        access = raw["road_access"]
        coords = raw["coordinates"]
        return Bin(
            id=raw["id"],
            location_id=raw["location_id"],
            waste_types=waste_types,
            status=raw["status"],
            position=(coords["x"], coords["y"]),
            edge_id=access["edge_id"],
            position_ratio=access["position_ratio"],
            connector_weight=access["connector_weight"],
        )

    # ------------------------------------------------------------------
    # Nhóm rác
    # ------------------------------------------------------------------
    @property
    def waste_types(self) -> Dict[str, str]:
        """Mã nhóm rác và tên hiển thị, ví dụ ``{"tai_che": "Rác tái chế", ...}``."""
        return dict(self._waste_types)

    def validate_waste_type(self, waste_type: object) -> str:
        """Trả về mã nhóm rác nếu hợp lệ, ngược lại báo ``INVALID_WASTE_TYPE``."""
        if not isinstance(waste_type, str) or waste_type not in self._waste_types:
            raise invalid_waste_type(waste_type, self._waste_types)
        return waste_type

    # ------------------------------------------------------------------
    # Thùng rác
    # ------------------------------------------------------------------
    def all_bins(self) -> List[Bin]:
        return [self._bins[k] for k in sorted(self._bins)]

    def get_bin(self, bin_id: str) -> Bin:
        try:
            return self._bins[bin_id]
        except KeyError:
            raise data_error("không có thùng %s" % bin_id) from None

    def bins_accepting(self, waste_type: str) -> List[Bin]:
        """Mọi thùng nhận nhóm rác này, kể cả thùng đầy hoặc đang bảo trì."""
        self.validate_waste_type(waste_type)
        return [b for b in self.all_bins() if b.accepts(waste_type)]

    def available_bins(self, waste_type: str) -> List[Bin]:
        """Thùng nhận nhóm rác này và đang ``active``. Có thể trả về danh sách rỗng."""
        return [b for b in self.bins_accepting(waste_type) if b.is_available]

    def set_status(self, bin_id: str, status: str) -> None:
        """Đổi trạng thái một thùng (dùng khi demo hoặc kiểm thử thùng đầy, bảo trì)."""
        if status not in VALID_STATUSES:
            raise ValueError("status không hợp lệ: %r" % status)
        self._bins[bin_id] = replace(self.get_bin(bin_id), status=status)

    def access_points(self) -> List[AccessPoint]:
        """Điểm tiếp cận của mọi thùng, để truyền vào ``Graph.from_roads``."""
        return [b.access_point() for b in self.all_bins()]
