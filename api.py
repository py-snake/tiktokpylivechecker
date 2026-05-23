from TikTokLive import TikTokLiveClient
import httpx
import asyncio
import itertools
import logging

logging.getLogger("TikTokLive").setLevel(logging.CRITICAL)

def ts() -> str:
    from datetime import datetime, timezone, timedelta
    return datetime.now(timezone(timedelta(hours=2))).strftime("%Y%m%d%H%M%S")

from config import PHP_ENDPOINT, MASTER_TOKEN, POLL_DELAY, PROXIES
from config import PROXY_PHP as _PROXY_PHP_URL

PROXY_PHP    = httpx.Proxy(_PROXY_PHP_URL)
_proxy_cycle = itertools.cycle(PROXIES)

def next_proxy() -> httpx.Proxy:
    return httpx.Proxy(next(_proxy_cycle))


async def get_watched_users() -> list[str]:
    params = {"action": "list_users", "token": MASTER_TOKEN}
    try:
        async with httpx.AsyncClient(proxy=PROXY_PHP, timeout=10.0) as client:
            r = await client.get(PHP_ENDPOINT, params=params)
            data = r.json()
            users = list(data.get("users", {}).keys())
            print(f"{ts()} watch list refreshed: {users if users else '(empty)'}")
            return users
    except Exception as e:
        print(f"{ts()} [list_users error] {e}")
        return []


async def push_status(username: str, live: bool, error: str | None) -> None:
    params = {
        "action": "update_status",
        "token":  MASTER_TOKEN,
        "user":   username,
        "live":   "1" if live else "0",
    }
    if error:
        params["error"] = error
    try:
        async with httpx.AsyncClient(proxy=PROXY_PHP, timeout=10.0) as client:
            await client.get(PHP_ENDPOINT, params=params)
    except Exception as e:
        print(f"{ts()} [push_status error] {username}: {e}")


async def send_heartbeat() -> None:
    params = {"action": "heartbeat", "token": MASTER_TOKEN}
    try:
        async with httpx.AsyncClient(proxy=PROXY_PHP, timeout=10.0) as client:
            await client.get(PHP_ENDPOINT, params=params)
    except Exception as e:
        print(f"{ts()} [heartbeat error] {e}")


async def heartbeat_loop() -> None:
    while True:
        await send_heartbeat()
        await asyncio.sleep(30)


async def check_user(username: str) -> None:
    target = f"@{username}"
    proxy  = next_proxy()
    print(f"{ts()} checking {target} via {proxy.url} ...", end=" ")
    try:
        client = TikTokLiveClient(unique_id=target, web_proxy=proxy)
        result = await asyncio.wait_for(client.is_live(), timeout=10.0)
        live, err = bool(result), None
    except asyncio.TimeoutError:
        live, err = False, "Timeout - TikTok API nem valaszol"
    except Exception as e:
        live, err = False, str(e)

    print({"live": live, "error": err})
    await push_status(username, live, err)


async def main() -> None:
    print(f"{ts()} TikTokLive poller started.")
    asyncio.create_task(heartbeat_loop())
    while True:
        users = await get_watched_users()
        if not users:
            print(f"{ts()} No watched users, retrying in 30s...")
            await asyncio.sleep(30)
            continue

        for user in users:
            await check_user(user)
            await asyncio.sleep(POLL_DELAY)


asyncio.run(main())