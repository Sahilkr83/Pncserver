"""Exercise the packaged worker and OCR model with synthetic documents."""
import hashlib
import http.client
import io
import json
import os
import secrets
import socket
import subprocess
import sys
import time
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont


def post(token, content_type, body):
    connection = http.client.HTTPConnection("127.0.0.1", 8081, timeout=18)
    try:
        connection.request("POST", "/scan", body, {
            "Authorization": "Bearer " + token,
            "Content-Type": content_type,
        })
        response = connection.getresponse()
        return response.status, json.loads(response.read())
    finally:
        connection.close()


def run(token):
    for _ in range(50):
        try:
            with socket.create_connection(("127.0.0.1", 8081), timeout=0.1):
                break
        except OSError:
            time.sleep(0.1)
    else:
        raise SystemExit("OCR worker startup failed.")

    if post("incorrect", "image/png", b"invalid")[0] != 403:
        raise SystemExit("OCR worker accepted an unauthorized request.")
    if post(token, "image/png", b"invalid")[0] != 422:
        raise SystemExit("OCR worker did not reject an invalid image.")
    if post(token, "application/pdf", b"%PDF-")[0] != 400:
        raise SystemExit("OCR worker did not reject an unsupported format.")

    for expected, image_format in (("SYNTHETIC1234", "PNG"), ("TEST9876543", "JPEG")):
        font = ImageFont.truetype("/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf", 48)
        image = Image.new("RGB", (900, 180), "white")
        ImageDraw.Draw(image).text((35, 55), expected, fill="black", font=font)
        buffer = io.BytesIO()
        image.save(buffer, format=image_format)
        start = time.monotonic()
        status, result = post(token, "image/" + image_format.lower(), buffer.getvalue())
        if status != 200 or result.get("text", "").strip() != expected:
            raise SystemExit("Synthetic OCR accuracy check failed.")
        print(f"{image_format}: exact synthetic OCR match in {time.monotonic() - start:.2f}s")


if __name__ == "__main__":
    print(subprocess.check_output(["tesseract", "--version"], text=True).splitlines()[0])
    installed_files = subprocess.check_output(["dpkg", "-L", "tesseract-ocr-eng"], text=True)
    model = next(Path(path) for path in installed_files.splitlines() if path.endswith("/eng.traineddata"))
    print(f"English model SHA-256: {hashlib.sha256(model.read_bytes()).hexdigest()}")
    token = secrets.token_hex(32)
    with subprocess.Popen(
        [sys.executable, "/worker/server.py"],
        env=dict(os.environ, KYC_OCR_TOKEN=token),
    ) as worker:
        try:
            run(token)
        finally:
            worker.terminate()

    memory_peak = Path("/sys/fs/cgroup/memory.peak")
    if memory_peak.is_file():
        print(f"Container peak memory: {int(memory_peak.read_text()) / (1024 * 1024):.1f} MiB")
