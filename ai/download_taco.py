"""
Fast, resilient TACO image downloader.
- Downloads images referenced in TACO/data/annotations.json
- Falls back from flickr_url to flickr_640_url if needed
- Skips dead/404 URLs instead of aborting the whole download
- Supports --limit N for quick testing
"""

import argparse
import concurrent.futures
import json
import os
from pathlib import Path

import requests


def download_one(item: dict, data_dir: Path, timeout: int = 10) -> tuple[str, bool]:
    file_name = item["file_name"]
    dest = data_dir / file_name
    if dest.is_file() and dest.stat().st_size > 0:
        return file_name, True

    dest.parent.mkdir(parents=True, exist_ok=True)
    urls = [u for u in (item.get("flickr_640_url"), item.get("flickr_url")) if u]

    for url in urls:
        try:
            resp = requests.get(url, timeout=timeout)
            if resp.status_code == 200 and len(resp.content) > 0:
                tmp = dest.with_suffix(dest.suffix + ".part")
                tmp.write_bytes(resp.content)
                os.replace(tmp, dest)
                return file_name, True
        except requests.RequestException:
            continue

    return file_name, False


def main() -> None:
    parser = argparse.ArgumentParser(description="Download TACO dataset images.")
    parser.add_argument(
        "--dataset_path",
        default=str(Path(__file__).resolve().parent.parent / "TACO" / "data" / "annotations.json"),
    )
    parser.add_argument("--workers", type=int, default=12)
    parser.add_argument("--limit", type=int, default=0, help="0 = download all")
    args = parser.parse_args()

    ann_path = Path(args.dataset_path)
    data_dir = ann_path.parent
    with ann_path.open("r", encoding="utf-8") as f:
        annotations = json.load(f)

    images = annotations["images"]
    if args.limit > 0:
        images = images[: args.limit]

    ok_count = 0
    fail_count = 0
    total = len(images)
    print(f"Downloading up to {total} TACO images into {data_dir}...")

    with concurrent.futures.ThreadPoolExecutor(max_workers=args.workers) as pool:
        futures = [pool.submit(download_one, img, data_dir) for img in images]
        for idx, fut in enumerate(concurrent.futures.as_completed(futures), 1):
            _, ok = fut.result()
            if ok:
                ok_count += 1
            else:
                fail_count += 1
            if idx % 50 == 0 or idx == total:
                print(f"[{idx}/{total}] ok={ok_count}, failed={fail_count}")

    print(f"Done. Downloaded/available: {ok_count}/{total} (failed: {fail_count})")


if __name__ == "__main__":
    main()
