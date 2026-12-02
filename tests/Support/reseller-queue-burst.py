"""Send 100 admissions concurrently to the queue Lua operation in isolated Redis."""
import asyncio
import json
import sys
import uuid
from pathlib import Path


def command(*arguments):
    encoded = [str(arg).encode() for arg in arguments]
    return b"*%d\r\n" % len(encoded) + b"".join(b"$%d\r\n%s\r\n" % (len(arg), arg) for arg in encoded)


async def request(gate, *arguments):
    reader, writer = await asyncio.open_connection("test-redis", 6379)
    try:
        gate.put_nowait(True)
        await gate.join()
        writer.write(command(*arguments))
        await writer.drain()
        value = await reader.readline()
        if value.startswith(b"$"):
            return json.loads(await reader.readexactly(int(value[1:])))
        if value.startswith(b":"):
            return int(value[1:])
        raise RuntimeError(value.decode().strip())
    finally:
        writer.close()
        await writer.wait_closed()


async def main():
    script = Path(sys.argv[1]).read_text()
    key = f"paymenter-test:reseller-queue-burst:{uuid.uuid4()}"
    gate = asyncio.Queue()
    calls = [asyncio.create_task(request(
        gate, "EVAL", script, 1, key, 1000, "join", customer, "", uuid.uuid4(), 10, 100, 600, 1800, 3600
    )) for customer in range(1, 101)]
    try:
        for _ in calls:
            await asyncio.wait_for(gate.get(), timeout=8)
        for _ in calls:
            gate.task_done()
        results = await asyncio.wait_for(asyncio.gather(*calls), timeout=15)
        if sum(bool(result.get("token")) for result in results) != 10 or max(result["active"] for result in results) != 10:
            raise SystemExit("Queue concurrency limit was not enforced.")
        if sorted(result["position"] for result in results if "position" in result) != list(range(1, 91)):
            raise SystemExit("Waiting positions were duplicated or missing.")
        print("Redis burst passed: 10 active, 90 waiting, 100 simultaneous clients.")
    finally:
        for call in calls:
            call.cancel()
        await asyncio.gather(*calls, return_exceptions=True)
        cleanup = asyncio.Queue()
        task = asyncio.create_task(request(cleanup, "DEL", key))
        await asyncio.wait_for(cleanup.get(), timeout=8)
        cleanup.task_done()
        await task


if __name__ == "__main__":
    asyncio.run(main())
