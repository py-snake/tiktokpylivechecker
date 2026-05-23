from fastapi import FastAPI
from TikTokLive import TikTokLiveClient
import asyncio
import logging
import uvicorn

# Ne szemetelje tele a logot
logging.getLogger("TikTokLive").setLevel(logging.CRITICAL)

app = FastAPI(title="TikTokLive Proxy API")

@app.get("/")
def read_root():
    return {"status": "ok", "message": "TikTokLive Proxy is running"}

@app.get("/check/{username}")
async def check_live(username: str):
    """
    Visszaadja, hogy az adott felhasználó élőben van-e.
    """
    try:
        # A TikTokLive unique_id '@' jellel kezdődik
        target = f"@{username}" if not username.startswith("@") else username
        
        client = TikTokLiveClient(unique_id=target)
        # Timeout védelem (10 másodperc alatt döntse el)
        result = await asyncio.wait_for(client.is_live(), timeout=10.0)
        
        return {"live": bool(result), "error": None}
    
    except asyncio.TimeoutError:
        return {"live": False, "error": "Timeout - TikTok API nem valaszol"}
    except Exception as e:
        return {"live": False, "error": str(e)}

if __name__ == "__main__":
    # A 8000-es porton fog futni.
    uvicorn.run(app, host="0.0.0.0", port=8000)
