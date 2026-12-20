import json

import pytest

import main


def run(capsys, *argv):
    code = main.main(list(argv))
    return code, capsys.readouterr().out


def test_demo_runs_every_scenario(capsys):
    code, out = run(capsys)
    assert code == 0
    for expected in ("B03 - Quảng trường", "NO_ROUTE", "NO_AVAILABLE_BIN",
                     "LOCATION_NOT_FOUND", "INVALID_WASTE_TYPE"):
        assert expected in out


def test_list(capsys):
    code, out = run(capsys, "--list")
    assert code == 0
    assert "Z1" in out and "Tòa Hiệu bộ" in out and "huu_co" in out


def test_single_query(capsys):
    code, out = run(capsys, "-l", "Z2", "-w", "huu_co")
    assert code == 0
    assert "B03" in out and "Rác hữu cơ" in out


def test_same_zone_bin_needs_no_road(capsys):
    code, out = run(capsys, "-l", "Z2", "-w", "tai_che")
    assert code == 0
    assert "B02" in out and "ngay khu vực này" in out


def test_json_output_is_valid(capsys):
    code, out = run(capsys, "-l", "Z2", "-w", "huu_co", "--json")
    assert code == 0
    assert json.loads(out)["bin"]["id"] == "B03"


def test_full_bin_changes_the_answer(capsys):
    code, out = run(capsys, "-l", "Z2", "-w", "huu_co", "--full", "B03")
    assert code == 0
    assert "B03" not in out.split("Thùng gần nhất")[1].splitlines()[0]


def test_maintenance_bin_is_skipped(capsys):
    code, out = run(capsys, "-l", "Z2", "-w", "huu_co", "--maintenance", "B03", "--json")
    assert code == 0
    assert json.loads(out)["bin"]["id"] != "B03"


def test_blocked_road_gives_error_exit_code_1(capsys):
    code, out = run(capsys, "-l", "Z6", "-w", "nguy_hai", "--block", "R03")
    assert code == 1
    assert "NO_ROUTE" in out


def test_error_in_json_mode(capsys):
    code, out = run(capsys, "-l", "Z99", "-w", "tai_che", "--json")
    assert code == 1
    assert json.loads(out)["error"]["code"] == "LOCATION_NOT_FOUND"


@pytest.mark.parametrize("flag, value, expected", [
    ("--block", "R99", "INVALID_REQUEST"),
    ("--full", "B99", "DATA_ERROR"),
])
def test_bad_scenario_values_are_reported(capsys, flag, value, expected):
    code, out = run(capsys, "-l", "Z2", "-w", "huu_co", flag, value)
    assert code == 1
    assert expected in out


def test_location_without_waste_is_a_usage_error(capsys):
    with pytest.raises(SystemExit) as info:
        main.main(["-l", "Z2"])
    assert info.value.code == 2


def test_missing_data_dir_is_reported(capsys, tmp_path):
    code, out = run(capsys, "-l", "Z2", "-w", "huu_co", "--data-dir", str(tmp_path / "khong_co"))
    assert code == 1
    assert "DATA_ERROR" in out


# ----------------------------------------------------------------------
# Xuất ảnh
# ----------------------------------------------------------------------
from visualization.map_renderer import DEFAULT_IMAGE_DIR  # noqa: E402

needs_base = pytest.mark.skipif(
    not (DEFAULT_IMAGE_DIR / "campus-map-base.webp").is_file(),
    reason="không có docs/images/campus-map-base.webp",
)


@needs_base
def test_image_option_saves_a_file(capsys, tmp_path):
    target = tmp_path / "route.png"
    code, out = run(capsys, "-l", "Z2", "-w", "huu_co", "--image", str(target))
    assert code == 0
    assert target.is_file() and "Đã lưu ảnh" in out


@needs_base
def test_image_message_goes_to_stderr_in_json_mode(capsys, tmp_path):
    target = tmp_path / "route.png"
    code = main.main(["-l", "Z2", "-w", "huu_co", "--json", "--image", str(target)])
    captured = capsys.readouterr()
    assert code == 0
    assert json.loads(captured.out)["bin"]["id"] == "B03"  # stdout vẫn là JSON thuần
    assert "Đã lưu ảnh" in captured.err


def test_missing_base_image_gives_exit_code_3(capsys, tmp_path):
    code = main.main(["-l", "Z2", "-w", "huu_co", "--image", str(tmp_path / "r.png"),
                      "--base-image", str(tmp_path / "khong_co.png")])
    assert code == 3
    assert "không lưu được ảnh" in capsys.readouterr().err


def test_no_image_is_written_when_there_is_no_route(capsys, tmp_path):
    target = tmp_path / "route.png"
    code, _ = run(capsys, "-l", "Z6", "-w", "nguy_hai", "--block", "R03", "--image", str(target))
    assert code == 1 and not target.exists()


def test_image_requires_location_and_waste(capsys, tmp_path):
    with pytest.raises(SystemExit) as info:
        main.main(["--image", str(tmp_path / "r.png")])
    assert info.value.code == 2


@needs_base
def test_demo_images_saves_only_scenarios_with_a_route(capsys, tmp_path):
    code, _ = run(capsys, "--demo-images", str(tmp_path))
    assert code == 0
    assert sorted(p.name for p in tmp_path.iterdir()) == [f"kich_ban_{i}.png" for i in (1, 2, 3, 4)]
