import hmac
import io
import json
import os
import subprocess
import warnings
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

from PIL import Image, UnidentifiedImageError

MAX_BYTES = 5 * 1024 * 1024
MAX_PIXELS = 12_000_000
FORMATS = {"image/jpeg": "JPEG", "image/png": "PNG", "image/webp": "WEBP"}
Image.MAX_IMAGE_PIXELS = MAX_PIXELS


class Scanner(HTTPServer):
    request_queue_size = 1

    def handle_error(self, request, client_address):
        # Never include headers, OCR output or image data in worker logs.
        return


class Handler(BaseHTTPRequestHandler):
    def setup(self):
        self.request.settimeout(5)
        super().setup()

    def log_message(self, *_args):
        return

    def reply(self, status, data):
        body = json.dumps(data).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def authorized(self):
        try:
            presented = self.headers.get("Authorization", "").encode("ascii")
        except UnicodeEncodeError:
            return False
        return hmac.compare_digest(presented, self.server.authorization)

    def do_GET(self):
        if self.path != "/health":
            return self.reply(404, {})
        if not self.authorized():
            return self.reply(403, {})
        metrics = {"status": "ready", "engine": "tesseract", "scan_capacity": 1}
        try:
            metrics["memory_bytes"] = int(Path("/sys/fs/cgroup/memory.current").read_text())
            cpu = dict(line.split() for line in Path("/sys/fs/cgroup/cpu.stat").read_text().splitlines())
            metrics["cpu_seconds"] = int(cpu["usage_usec"]) / 1_000_000
        except (OSError, KeyError, ValueError):
            pass
        return self.reply(200, metrics)

    def do_POST(self):
        if self.path != "/scan":
            return self.reply(404, {})
        if not self.authorized():
            return self.reply(403, {})

        image_type = FORMATS.get(self.headers.get("Content-Type"))
        length = self.headers.get("Content-Length", "")
        if not image_type or self.headers.get("Transfer-Encoding") or not length.isascii() or not length.isdecimal() or len(length) > 7:
            return self.reply(400, {})
        size = int(length)
        if not 0 < size <= MAX_BYTES:
            return self.reply(413, {})

        image_bytes = self.rfile.read(size)
        if len(image_bytes) != size:
            return self.reply(400, {})
        try:
            with warnings.catch_warnings():
                warnings.simplefilter("error", Image.DecompressionBombWarning)
                with Image.open(io.BytesIO(image_bytes), formats=[image_type]) as image:
                    if (image.width * image.height > MAX_PIXELS or max(image.size) > 6000
                            or getattr(image, "n_frames", 1) != 1):
                        return self.reply(422, {})
                    image.verify()
                if image_type == "WEBP":
                    with Image.open(io.BytesIO(image_bytes), formats=["WEBP"]) as image:
                        normalized = io.BytesIO()
                        image.convert("RGB").save(normalized, format="PNG")
                        image_bytes = normalized.getvalue()
        except (Image.DecompressionBombError, Image.DecompressionBombWarning, UnidentifiedImageError, OSError, SyntaxError, ValueError):
            return self.reply(422, {})

        try:
            ocr = subprocess.run(
                ["tesseract", "stdin", "stdout", "-l", "eng", "--oem", "1", "--psm", "11"],
                input=image_bytes, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                check=True, timeout=12,
            )
        except (OSError, subprocess.SubprocessError):
            return self.reply(503, {})
        if len(ocr.stdout) > 32768:
            return self.reply(422, {})
        return self.reply(200, {"text": ocr.stdout.decode("utf-8", errors="replace")})


if __name__ == "__main__":
    token = os.environ.get("KYC_OCR_TOKEN", "")
    if not token.isascii() or len(token) < 32:
        raise SystemExit("Configure a dedicated OCR token before starting the worker.")
    languages = subprocess.check_output(["tesseract", "--list-langs"], stderr=subprocess.DEVNULL, timeout=5)
    if b"eng" not in languages.splitlines():
        raise SystemExit("English OCR model unavailable.")
    with Scanner(("0.0.0.0", 8081), Handler) as server:
        server.authorization = ("Bearer " + token).encode("ascii")
        server.serve_forever()
