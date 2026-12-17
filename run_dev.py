"""
Khởi chạy đồng thời:
1. Dịch vụ AI Python (FastAPI + MobileNetV3 TACO) tại http://127.0.0.1:8001
2. Máy chủ Web PHP tại http://127.0.0.1:8080
"""

import os
from pathlib import Path
import signal
import socket
import subprocess
import sys
import time

import requests

ROOT = Path(__file__).resolve().parent
AI_PORT = int(os.getenv("AI_PORT", "8001"))
WEB_PORT = int(os.getenv("WEB_PORT", "8080"))


def is_port_open(port: int) -> bool:
    try:
        with socket.create_connection(("127.0.0.1", port), timeout=0.4):
            return True
    except OSError:
        return False


def stop_listener_on_port(port: int) -> None:
    if os.name != "nt":
        return
    out = subprocess.check_output(["netstat", "-ano"], text=True, errors="ignore")
    pids = set()
    needle = f"127.0.0.1:{port}"
    for line in out.splitlines():
        parts = line.split()
        if len(parts) >= 5 and parts[1] == needle and parts[3].upper() == "LISTENING":
            if parts[4].isdigit() and int(parts[4]) > 0:
                pids.add(parts[4])
    for pid in pids:
        subprocess.run(["taskkill", "/F", "/PID", pid], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def main() -> None:
    procs: list[subprocess.Popen] = []

    # Nếu cổng 8001 đang chạy phiên bản cũ thì khởi động lại để nạp code mới nhất
    if is_port_open(AI_PORT):
        print(f"Restarting existing AI listener on 127.0.0.1:{AI_PORT}...")
        stop_listener_on_port(AI_PORT)
        time.sleep(0.6)

    print(f"Starting TACO AI Service on http://127.0.0.1:{AI_PORT} ...")
    ai_proc = subprocess.Popen(
        [sys.executable, "-m", "uvicorn", "app:app", "--host", "127.0.0.1", "--port", str(AI_PORT)],
        cwd=str(ROOT / "ai"),
    )
    procs.append(ai_proc)

    if is_port_open(WEB_PORT):
        print(f"PHP Web Server is already active on http://127.0.0.1:{WEB_PORT}")
    else:
        print(f"Starting PHP Web Server on http://127.0.0.1:{WEB_PORT} ...")
        php_env = os.environ.copy()
        php_env["AI_SERVICE_URL"] = f"http://127.0.0.1:{AI_PORT}"
        php_proc = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{WEB_PORT}", "-t", "web"],
            cwd=str(ROOT),
            env=php_env,
        )
        procs.append(php_proc)

    session = requests.Session()
    session.trust_env = False
    for _ in range(30):
        if is_port_open(AI_PORT) and is_port_open(WEB_PORT):
            break
        time.sleep(0.4)

    try:
        h = session.get(f"http://127.0.0.1:{AI_PORT}/health", timeout=3).json()
        print(f"[READY] AI Service: http://127.0.0.1:{AI_PORT}/health -> model_loaded={h.get('model_loaded')}")
        r = session.get(f"http://127.0.0.1:{WEB_PORT}/", timeout=3)
        print(f"[READY] Web UI:     http://127.0.0.1:{WEB_PORT}/ (HTTP {r.status_code})")
        print(f"[READY] Admin UI:   http://127.0.0.1:{WEB_PORT}/admin/index.php")
        print(f"[READY] Embed Demo: http://127.0.0.1:{WEB_PORT}/embed_demo.html")
    except Exception as exc:
        print(f"Warning during readiness probe: {exc}")

    def shutdown(*_args):
        for p in procs:
            if p.poll() is None:
                p.terminate()
        sys.exit(0)

    signal.signal(signal.SIGINT, shutdown)
    signal.signal(signal.SIGTERM, shutdown)

    try:
        while True:
            for p in procs:
                if p.poll() is not None:
                    print(f"Child process exited with code {p.returncode}")
                    shutdown()
            time.sleep(1.0)
    except KeyboardInterrupt:
        shutdown()


if __name__ == "__main__":
    main()
