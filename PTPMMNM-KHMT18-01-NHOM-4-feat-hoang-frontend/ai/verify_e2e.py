"""
End-to-end integration test:
Starts FastAPI AI service + PHP built-in server on ephemeral ports,
tests /health, /api/locations.php, /api/recognize.php, /api/confirm.php, and /api/guide_card.php.
"""

import os
from pathlib import Path
import subprocess
import sys
import time

import requests

ROOT = Path(__file__).resolve().parent.parent
AI_PORT = int(os.getenv("TEST_AI_PORT", "18001"))
WEB_PORT = int(os.getenv("TEST_WEB_PORT", "18080"))


def make_session() -> requests.Session:
    s = requests.Session()
    s.trust_env = False
    return s


def wait_http(session: requests.Session, url: str, timeout: float = 20.0) -> None:
    deadline = time.time() + timeout
    last_err = None
    while time.time() < deadline:
        try:
            r = session.get(url, timeout=2)
            if r.status_code == 200:
                return
            last_err = f"HTTP {r.status_code}: {r.text[:120]}"
        except Exception as exc:
            last_err = exc
        time.sleep(0.4)
    raise RuntimeError(f"Service {url} did not start in time: {last_err}")


def main() -> None:
    ai_proc = subprocess.Popen(
        [sys.executable, "-m", "uvicorn", "app:app", "--host", "127.0.0.1", "--port", str(AI_PORT)],
        cwd=str(ROOT / "ai"),
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )
    php_env = os.environ.copy()
    php_env["AI_SERVICE_URL"] = f"http://127.0.0.1:{AI_PORT}"
    php_env["NO_PROXY"] = "127.0.0.1,localhost"
    php_env["no_proxy"] = "127.0.0.1,localhost"
    php_proc = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{WEB_PORT}", "-t", "web"],
        cwd=str(ROOT),
        env=php_env,
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )

    session = make_session()
    try:
        wait_http(session, f"http://127.0.0.1:{AI_PORT}/health")
        wait_http(session, f"http://127.0.0.1:{WEB_PORT}/api/locations.php")

        # 1. AI health
        h = session.get(f"http://127.0.0.1:{AI_PORT}/health", timeout=5).json()
        assert h["ok"] and h["model_loaded"], f"Unexpected health: {h}"
        print("[PASS] AI /health:", h["model_version"])

        # 2. PHP /api/locations.php
        locs = session.get(f"http://127.0.0.1:{WEB_PORT}/api/locations.php", timeout=5).json()
        assert locs["ok"] and len(locs["data"]["locations"]) >= 3, f"Unexpected locations: {locs}"
        print("[PASS] PHP /api/locations.php:", len(locs["data"]["locations"]), "locations")

        # 3. PHP /api/recognize.php -> calls Python AI /predict
        sample_img = ROOT / "web" / "samples" / "chai_nhua.jpg"
        with sample_img.open("rb") as f:
            rec = session.post(
                f"http://127.0.0.1:{WEB_PORT}/api/recognize.php",
                data={"location_id": "1", "image_source": "taco_sample"},
                files={"image": ("chai_nhua.jpg", f, "image/jpeg")},
                timeout=10,
            ).json()
        assert rec["ok"], f"Recognize failed: {rec}"
        ai_info = rec["data"]["ai"]
        assert ai_info["waste_group"] == "tai_che", f"Expected tai_che, got: {ai_info}"
        print(
            f"[PASS] PHP /api/recognize.php -> {ai_info['waste_label']} "
            f"({ai_info['waste_group']}, conf={ai_info['confidence']})"
        )

        # 4. PHP /api/confirm.php at Toa A vs Cang tin
        c1 = session.post(
            f"http://127.0.0.1:{WEB_PORT}/api/confirm.php",
            json={
                "request_id": rec["data"]["request_id"],
                "location_id": 1,
                "waste_group": ai_info["waste_group"],
                "waste_label": ai_info["waste_label"],
            },
            timeout=5,
        ).json()
        c2 = session.post(
            f"http://127.0.0.1:{WEB_PORT}/api/confirm.php",
            json={
                "request_id": rec["data"]["request_id"],
                "location_id": 2,
                "waste_group": ai_info["waste_group"],
                "waste_label": ai_info["waste_label"],
            },
            timeout=5,
        ).json()
        assert c1["ok"] and c2["ok"]
        assert c1["data"]["bin"]["code"] != c2["data"]["bin"]["code"]
        print(f"[PASS] PHP /api/confirm.php (Tòa A): {c1['data']['bin']['name']}")
        print(f"[PASS] PHP /api/confirm.php (Căng tin): {c2['data']['bin']['name']}")

        # 5. Hazardous glass test -> alerts missing rule at Toa A
        haz_img = ROOT / "web" / "samples" / "thuy_tinh_vo.jpg"
        with haz_img.open("rb") as f:
            rec_haz = session.post(
                f"http://127.0.0.1:{WEB_PORT}/api/recognize.php",
                data={"location_id": "1", "image_source": "taco_sample"},
                files={"image": ("thuy_tinh_vo.jpg", f, "image/jpeg")},
                timeout=10,
            ).json()
        assert rec_haz["ok"] and rec_haz["data"]["ai"]["waste_group"] == "nguy_hai"
        print(
            f"[PASS] Hazardous sample -> {rec_haz['data']['ai']['waste_label']} "
            f"({rec_haz['data']['ai']['waste_group']}, conf={rec_haz['data']['ai']['confidence']})"
        )

        # 6. TACO Scene #1208 Inspector + raw image stream
        s1208 = session.get(f"http://127.0.0.1:{WEB_PORT}/api/random_taco.php?taco_id=1208", timeout=8).json()
        assert s1208["ok"], f"Scene 1208 failed: {s1208}"
        ana1208 = s1208["data"]["analysis"]
        assert ana1208["title"] == "Ảnh #1208" and ana1208["object_count"] == 11, f"Bad #1208: {ana1208}"
        img_bytes = session.get(f"http://127.0.0.1:{WEB_PORT}{s1208['data']['image_url']}", timeout=5)
        assert img_bytes.status_code == 200 and len(img_bytes.content) > 1000
        print(
            f"[PASS] Scene #1208 -> {ana1208['width']}x{ana1208['height']} | {ana1208['environment']} | "
            f"{ana1208['object_count']} objects"
        )

        # 7. Custom uploaded image -> /api/analyze.php (Mask + Box + Area)
        with sample_img.open("rb") as f:
            up_ana = session.post(
                f"http://127.0.0.1:{WEB_PORT}/api/analyze.php",
                data={"location_id": "1"},
                files={"image": ("custom_bottle.jpg", f, "image/jpeg")},
                timeout=10,
            ).json()
        assert up_ana["ok"] and up_ana["data"]["analysis"]["object_count"] >= 1, f"Analyze failed: {up_ana}"
        first_obj = up_ana["data"]["analysis"]["objects"][0]
        assert len(first_obj["segmentation"][0]) >= 6 and first_obj["area_px2"] > 0
        print(
            f"[PASS] Custom /api/analyze.php -> {first_obj['name_detail']} "
            f"({first_obj['area_px2']} px², mask_pts={len(first_obj['segmentation'][0])//2})"
        )

        # 8. Coordinate Dijkstra Routing (/api/route.php) with full-bin avoidance at Canteen (736, 175)
        rt = session.post(
            f"http://127.0.0.1:{WEB_PORT}/api/route.php",
            json={"x": 736, "y": 175, "waste_group": "rac_con_lai", "waste_label": "Vỏ bao bì nhựa khác"},
            timeout=5,
        ).json()
        assert rt["ok"] and rt["data"]["found"], f"Route failed: {rt}"
        rd = rt["data"]
        assert rd["target_bin"]["id"] != "B09", "Should avoid full bin B09 at Canteen"
        assert any(s["id"] == "B09" and s["reason_code"] == "full" for s in rd["skipped_nearby"])
        assert len(rd["path_points"]) >= 2
        print(
            f"[PASS] Dijkstra /api/route.php (736,175 rac_con_lai) -> avoided full B09, routed to "
            f"{rd['target_bin']['id']} (~{rd['target_bin']['distance_m']}m)"
        )

        print("\nALL END-TO-END INTEGRATION TESTS PASSED!")
    finally:
        ai_proc.terminate()
        php_proc.terminate()
        try:
            ai_proc.wait(timeout=3)
            php_proc.wait(timeout=3)
        except Exception:
            ai_proc.kill()
            php_proc.kill()


if __name__ == "__main__":
    main()
