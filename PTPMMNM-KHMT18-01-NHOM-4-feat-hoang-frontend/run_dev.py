"""
Khởi chạy đồng thời:
1. Dịch vụ AI Python (FastAPI + Faster R-CNN & EfficientNet-B0) tại http://127.0.0.1:8001
2. Máy chủ Web PHP tại http://127.0.0.1:8080 (hỗ trợ cả PHP trên Windows và PHP trong WSL)
"""

import os
from pathlib import Path
import shlex
import shutil
import signal
import socket
import subprocess
import sys
import time

import requests

ROOT = Path(__file__).resolve().parent
AI_PORT = int(os.getenv("AI_PORT", "8001"))
WEB_PORT = int(os.getenv("WEB_PORT", "8080"))


def find_php_binary() -> str | None:
    found = shutil.which("php")
    if found:
        return found
    if os.name == "nt":
        candidates = [
            Path(r"C:\xampp\php\php.exe"),
            Path(r"C:\php\php.exe"),
        ]
        laragon_php = Path(r"C:\laragon\bin\php")
        if laragon_php.is_dir():
            candidates.extend(sorted(laragon_php.glob("*/php.exe"), reverse=True))
        for c in candidates:
            if c.is_file():
                return str(c)
    return None


def find_wsl_php() -> tuple[str, str] | None:
    """Return (wsl_root_path, wsl_gateway_ip) if PHP CLI is available inside WSL."""
    if os.name != "nt" or not shutil.which("wsl"):
        return None
    try:
        res = subprocess.run(["wsl", "php", "-v"], capture_output=True, text=True, timeout=5)
        if res.returncode != 0:
            return None
        wsl_path_res = subprocess.run(
            ["wsl", "wslpath", "-a", str(ROOT)],
            capture_output=True,
            text=True,
            timeout=5,
        )
        gw_res = subprocess.run(
            ["wsl", "bash", "-c", "ip route show default | awk '{print $3; exit}'"],
            capture_output=True,
            text=True,
            timeout=5,
        )
        wsl_root = wsl_path_res.stdout.strip()
        gw_ip = gw_res.stdout.strip() or "127.0.0.1"
        if wsl_root:
            return wsl_root, gw_ip
    except Exception:
        pass
    return None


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
    for needle in (f"127.0.0.1:{port}", f"0.0.0.0:{port}"):
        for line in out.splitlines():
            parts = line.split()
            if len(parts) >= 5 and parts[1] == needle and parts[3].upper() == "LISTENING":
                if parts[4].isdigit() and int(parts[4]) > 0:
                    pids.add(parts[4])
    for pid in pids:
        subprocess.run(["taskkill", "/F", "/PID", pid], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def main() -> None:
    procs: list[subprocess.Popen] = []

    php_bin = find_php_binary()
    wsl_info = None if php_bin is not None else find_wsl_php()
    ai_host = "0.0.0.0" if wsl_info is not None else "127.0.0.1"

    if is_port_open(AI_PORT):
        print(f"Restarting existing AI listener on port {AI_PORT}...")
        stop_listener_on_port(AI_PORT)
        time.sleep(0.6)

    print(f"Starting Waste AI Service (Faster R-CNN + EfficientNet-B0) on http://{ai_host}:{AI_PORT} ...")
    ai_proc = subprocess.Popen(
        [sys.executable, "-m", "uvicorn", "app:app", "--host", ai_host, "--port", str(AI_PORT)],
        cwd=str(ROOT / "ai"),
    )
    procs.append(ai_proc)

    web_started = False
    if is_port_open(WEB_PORT):
        web_started = True
        print(f"PHP Web Server is already active on http://127.0.0.1:{WEB_PORT}")
    elif php_bin is not None:
        web_started = True
        print(f"Starting PHP Web Server ({php_bin}) on http://127.0.0.1:{WEB_PORT} ...")
        php_env = os.environ.copy()
        php_env["AI_SERVICE_URL"] = f"http://127.0.0.1:{AI_PORT}"
        php_proc = subprocess.Popen(
            [php_bin, "-S", f"127.0.0.1:{WEB_PORT}", "-t", "web"],
            cwd=str(ROOT),
            env=php_env,
        )
        procs.append(php_proc)
    elif wsl_info is not None:
        web_started = True
        wsl_root, gw_ip = wsl_info
        ai_url_for_wsl = f"http://{gw_ip}:{AI_PORT}"
        print(f"Starting PHP Web Server via WSL on http://127.0.0.1:{WEB_PORT} (AI_SERVICE_URL={ai_url_for_wsl}) ...")
        bash_cmd = (
            f"cd {shlex.quote(wsl_root)} && "
            f"AI_SERVICE_URL={shlex.quote(ai_url_for_wsl)} php -S 0.0.0.0:{WEB_PORT} -t web"
        )
        php_proc = subprocess.Popen(["wsl", "bash", "-c", bash_cmd])
        procs.append(php_proc)
    else:
        print(
            "[ERROR] Không tìm thấy PHP CLI trên Windows hoặc WSL.\n"
            "        Vui lòng cài PHP 8.1+ (hoặc XAMPP / PHP trong WSL).\n"
            f"        AI Service vẫn đang chạy tại http://127.0.0.1:{AI_PORT}"
        )

    session = requests.Session()
    session.trust_env = False
    for _ in range(30):
        ai_ok = is_port_open(AI_PORT)
        web_ok = is_port_open(WEB_PORT) if web_started else True
        if ai_ok and web_ok:
            break
        time.sleep(0.4)

    try:
        h = session.get(f"http://127.0.0.1:{AI_PORT}/health", timeout=3).json()
        print(
            f"[READY] AI Service: http://127.0.0.1:{AI_PORT}/health -> "
            f"classifier={h.get('classifier_loaded')}, detector={h.get('detector_loaded')}"
        )
        if web_started:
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
