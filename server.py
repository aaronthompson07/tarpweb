#!/usr/bin/env python3
"""Serve The Academy Roleplay site and proxy live FiveM stats."""

from __future__ import annotations

import json
import threading
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlparse

ROOT = Path(__file__).resolve().parent
HOST = "127.0.0.1"
PORT = 8080
CACHE_SECONDS = 10
USER_AGENT = "TARP-Website/1.0"

SERVERS = [
    {
        "id": "partnered",
        "name": "Partnered",
        "code": "xlzaylm",
        "fallback": "http://143.20.58.21:30120/",
        "defaultMax": 310,
    },
    {
        "id": "ambassador",
        "name": "Ambassador",
        "code": "y9vd5d9",
        "fallback": "http://178.239.199.82:30120/",
        "defaultMax": 310,
    },
    {
        "id": "outbreak",
        "name": "Outbreak",
        "code": "3ygaoj8",
        "fallback": "http://178.239.199.133:30120/",
        "defaultMax": 280,
    },
]

STREAMERS_FILE = ROOT / "streamers.json"
TWITCH_CLIENT_ID = "kimne78kx3ncx6brgo4mv6wki5h1ko"
STREAMER_CACHE_SECONDS = 30

_cache_lock = threading.Lock()
_cache = {"expires": 0.0, "payload": None}
_streamer_cache = {"expires": 0.0, "payload": None}
_messer_cache = {"expires": 0.0, "payload": None}
MESSER_LOGIN = "officermesser"


def fetch(url: str, timeout: float = 8.0):
    request = urllib.request.Request(url, headers={"User-Agent": USER_AGENT})
    return urllib.request.urlopen(request, timeout=timeout)


def resolve_endpoint(code: str, fallback: str) -> str:
    try:
        with fetch(f"https://cfx.re/join/{code}", timeout=8.0) as response:
            endpoint = response.headers.get("x-citizenfx-url") or fallback
    except (urllib.error.URLError, TimeoutError, ValueError):
        endpoint = fallback

    host = urlparse(endpoint).hostname or ""
    if host in {"127.0.0.1", "localhost", "0.0.0.0"}:
        return fallback
    if not endpoint.endswith("/"):
        endpoint += "/"
    return endpoint


def read_dynamic(endpoint: str) -> dict:
    with fetch(endpoint + "dynamic.json", timeout=6.0) as response:
        return json.loads(response.read().decode("utf-8"))


def collect_server(server: dict) -> dict:
    endpoint = resolve_endpoint(server["code"], server["fallback"])
    result = {
        "id": server["id"],
        "name": server["name"],
        "code": server["code"],
        "online": False,
        "clients": 0,
        "maxClients": server["defaultMax"],
        "hostname": "",
        "gametype": "",
        "mapname": "",
        "endpoint": endpoint.rstrip("/"),
    }
    try:
        data = read_dynamic(endpoint)
    except (urllib.error.URLError, TimeoutError, ValueError, json.JSONDecodeError):
        if endpoint.rstrip("/") != server["fallback"].rstrip("/"):
            try:
                data = read_dynamic(server["fallback"])
                result["endpoint"] = server["fallback"].rstrip("/")
            except (urllib.error.URLError, TimeoutError, ValueError, json.JSONDecodeError):
                return result
        else:
            return result

    result.update(
        {
            "online": True,
            "clients": int(data.get("clients") or 0),
            "maxClients": int(data.get("sv_maxclients") or server["defaultMax"]),
            "hostname": data.get("hostname") or "",
            "gametype": data.get("gametype") or "",
            "mapname": data.get("mapname") or "",
        }
    )
    return result


def build_payload() -> dict:
    servers = [collect_server(server) for server in SERVERS]
    return {
        "updatedAt": datetime.now(timezone.utc).isoformat(),
        "servers": servers,
    }


def load_streamer_roster() -> list[dict]:
    return json.loads(STREAMERS_FILE.read_text(encoding="utf-8"))


def fetch_twitch_status(roster: list[dict]) -> dict[str, dict]:
    results = {}
    chunk_size = 5
    for start in range(0, len(roster), chunk_size):
        chunk = roster[start : start + chunk_size]
        fields = []
        for index, streamer in enumerate(chunk):
            login = streamer["login"].replace('"', "")
            fields.append(
                f'u{index}: user(login: "{login}") {{ login displayName stream {{ title viewersCount game {{ name }} }} }}'
            )
        query = "query { " + " ".join(fields) + " }"
        request = urllib.request.Request(
            "https://gql.twitch.tv/gql",
            data=json.dumps({"query": query}).encode("utf-8"),
            headers={
                "Client-ID": TWITCH_CLIENT_ID,
                "Content-Type": "application/json",
                "User-Agent": USER_AGENT,
            },
            method="POST",
        )
        with urllib.request.urlopen(request, timeout=12.0) as response:
            payload = json.loads(response.read().decode("utf-8"))

        data = payload.get("data") or {}
        for index, streamer in enumerate(chunk):
            user = data.get(f"u{index}") or {}
            stream = user.get("stream") or {}
            results[streamer["login"].lower()] = {
                "displayName": user.get("displayName") or streamer["name"],
                "live": bool(stream),
                "title": stream.get("title") or "",
                "viewers": int(stream.get("viewersCount") or 0),
                "game": ((stream.get("game") or {}).get("name") or ""),
            }
    return results


def build_streamer_payload() -> dict:
    roster = load_streamer_roster()
    try:
        status = fetch_twitch_status(roster)
    except (urllib.error.URLError, TimeoutError, ValueError, json.JSONDecodeError, KeyError):
        status = {}

    streamers = []
    for streamer in roster:
        live = status.get(streamer["login"].lower(), {})
        streamers.append(
            {
                "name": streamer["name"],
                "login": streamer["login"],
                "live": bool(live.get("live")),
                "title": live.get("title") or "",
                "viewers": int(live.get("viewers") or 0),
                "game": live.get("game") or "",
            }
        )

    streamers.sort(key=lambda item: (not item["live"], item["name"].lower()))
    return {
        "updatedAt": datetime.now(timezone.utc).isoformat(),
        "streamers": streamers,
    }


def build_messer_payload() -> dict:
    roster = [{"name": "Officer Messer", "login": MESSER_LOGIN}]
    try:
        status = fetch_twitch_status(roster)
    except (urllib.error.URLError, TimeoutError, ValueError, json.JSONDecodeError, KeyError):
        status = {}

    live = status.get(MESSER_LOGIN, {})
    return {
        "updatedAt": datetime.now(timezone.utc).isoformat(),
        "name": "Officer Messer",
        "login": MESSER_LOGIN,
        "url": f"https://www.twitch.tv/{MESSER_LOGIN}",
        "live": bool(live.get("live")),
        "title": live.get("title") or "",
        "viewers": int(live.get("viewers") or 0),
        "game": live.get("game") or "",
    }


def get_messer() -> dict:
    now = time.time()
    with _cache_lock:
        if _messer_cache["payload"] is not None and now < _messer_cache["expires"]:
            return _messer_cache["payload"]
    payload = build_messer_payload()
    with _cache_lock:
        _messer_cache["payload"] = payload
        _messer_cache["expires"] = time.time() + STREAMER_CACHE_SECONDS
    return payload


def get_streamers() -> dict:
    now = time.time()
    with _cache_lock:
        if _streamer_cache["payload"] is not None and now < _streamer_cache["expires"]:
            return _streamer_cache["payload"]
    payload = build_streamer_payload()
    with _cache_lock:
        _streamer_cache["payload"] = payload
        _streamer_cache["expires"] = time.time() + STREAMER_CACHE_SECONDS
    return payload


def get_stats() -> dict:
    now = time.time()
    with _cache_lock:
        if _cache["payload"] is not None and now < _cache["expires"]:
            return _cache["payload"]
    payload = build_payload()
    with _cache_lock:
        _cache["payload"] = payload
        _cache["expires"] = time.time() + CACHE_SECONDS
    return payload


class TarpHandler(SimpleHTTPRequestHandler):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=str(ROOT), **kwargs)

    def do_GET(self):
        path = self.path.split("?", 1)[0]
        if path == "/api/stats":
            self.send_json(get_stats())
            return
        if path == "/api/streamers":
            self.send_json(get_streamers())
            return
        if path == "/api/messer":
            self.send_json(get_messer())
            return
        super().do_GET()

    def send_json(self, data: dict):
        payload = json.dumps(data).encode("utf-8")
        self.send_response(200)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    def log_message(self, format, *args):
        print("[%s] %s" % (self.log_date_time_string(), format % args))


def main():
    server = ThreadingHTTPServer((HOST, PORT), TarpHandler)
    print(f"The Academy Roleplay site: http://{HOST}:{PORT}")
    print("Press Ctrl+C to stop.")
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        print("\nStopped.")
        server.server_close()


if __name__ == "__main__":
    main()
