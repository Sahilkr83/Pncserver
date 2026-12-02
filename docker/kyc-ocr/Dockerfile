FROM debian:bookworm-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends python3 python3-pil tesseract-ocr tesseract-ocr-eng fonts-dejavu-core \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /worker
COPY server.py smoke.py ./
ENV PYTHONDONTWRITEBYTECODE=1 OMP_THREAD_LIMIT=1
USER 65534:65534
ENTRYPOINT ["python3", "/worker/server.py"]
