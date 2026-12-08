"""
ZKTeco -> TOS attendance bridge.

Runs on a Windows PC on the SAME LOCAL NETWORK as the ZKTeco terminal
(the device only talks Ethernet/LAN + USB, it has no cloud/ADMS push of
its own). This script:

  1. Connects to the device over the LAN (TCP port 4370 by default).
  2. Reads its punch logs.
  3. Sends any punches not sent before to the TOS app's HTTPS API.
  4. Sends the device's enrolled users (PIN + name) whenever that list
     changes, so the app can create/link Employees automatically.
  5. Remembers what it already sent (bridge_state.json) so re-runs don't
     resubmit old punches. The server also de-duplicates by
     device+PIN+timestamp, so it's safe even if this file is lost.

Intended to run every minute via Windows Task Scheduler (install.bat sets
this up). Each run is cheap: it reads the device only when
sync_interval_minutes has passed since the last read, or when someone
pressed "Sync Attendance" in the TOS app (checked via /sync-status).

Requirements (install once):
    pip install pyzk requests
"""

import hashlib
import json
import logging
import os
import sys
import time
from datetime import datetime, timedelta
from pathlib import Path

import requests
from zk import ZK

# ---------------------------------------------------------------------------
# Configuration is loaded from bridge_config.json next to this script.
# Run the script once with no config file present and it will create a
# template for you to fill in.
# ---------------------------------------------------------------------------

SCRIPT_DIR = Path(__file__).resolve().parent
CONFIG_PATH = SCRIPT_DIR / "bridge_config.json"
STATE_PATH = SCRIPT_DIR / "bridge_state.json"
STATE_BACKUP_PATH = SCRIPT_DIR / "bridge_state.backup.json"
LOG_PATH = SCRIPT_DIR / "bridge.log"

DEFAULT_CONFIG = {
    "device_ip": "192.168.1.201",
    "device_port": 4370,
    "device_password": 0,
    "force_udp": False,
    "api_url": "https://tri-e.online/api/zkteco/attendance",
    "api_token": "PASTE_THE_TOKEN_FROM_BIOMETRIC_DEVICES_PAGE_HERE",
    "request_timeout_seconds": 15,
    "sync_interval_minutes": 5,
}

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
    handlers=[
        logging.FileHandler(LOG_PATH, encoding="utf-8"),
        logging.StreamHandler(sys.stdout),
    ],
)
log = logging.getLogger("zkteco_bridge")


def load_config() -> dict:
    if not CONFIG_PATH.exists():
        CONFIG_PATH.write_text(json.dumps(DEFAULT_CONFIG, indent=2), encoding="utf-8")
        log.error(
            "No bridge_config.json found -- created a template at %s. "
            "Fill in device_ip and api_token, then run this script again.",
            CONFIG_PATH,
        )
        sys.exit(1)

    config = json.loads(CONFIG_PATH.read_text(encoding="utf-8-sig"))

    if config.get("api_token", "").startswith("PASTE_THE_TOKEN"):
        log.error("bridge_config.json still has the placeholder api_token. Edit it first.")
        sys.exit(1)

    return config


def read_state_file(path: Path) -> dict:
    """Raises ValueError if the file is damaged (empty, garbage, bad dates)."""
    state = json.loads(path.read_text(encoding="utf-8-sig"))
    if not isinstance(state, dict):
        raise ValueError("not a JSON object")
    for key in ("last_synced_timestamp", "last_device_read_at"):
        value = state.get(key)
        if value is None:
            continue
        if not isinstance(value, str):
            raise ValueError(f"{key} is not a date string")
        datetime.fromisoformat(value)
    return state


def load_state() -> dict:
    """
    A power cut can leave the state file empty or garbled. Fall back to the
    backup, then to a full re-sync (safe: the server ignores duplicates),
    rather than failing on every run until someone notices.
    """
    for path in (STATE_PATH, STATE_BACKUP_PATH):
        try:
            state = read_state_file(path)
        except FileNotFoundError:
            continue
        except ValueError as exc:
            log.warning("%s is damaged (%s), ignoring it.", path.name, exc)
            continue
        if path == STATE_BACKUP_PATH:
            log.warning("Recovered from %s.", path.name)
        return state

    log.warning("No usable sync state found, every punch on the device will be sent.")
    return {"last_synced_timestamp": None}


def write_file_safely(path: Path, content: str) -> None:
    """Write to a temp file, then swap it in, so `path` is never half-written."""
    temp_path = path.with_name(path.name + ".tmp")
    with open(temp_path, "w", encoding="utf-8") as handle:
        handle.write(content)
        handle.flush()
        os.fsync(handle.fileno())

    for attempt in range(5):
        try:
            os.replace(temp_path, path)
            return
        except PermissionError:  # briefly locked by antivirus, a backup tool, ...
            if attempt == 4:
                raise
            time.sleep(0.5)


def save_state(state: dict) -> None:
    content = json.dumps(state, indent=2, default=str)
    write_file_safely(STATE_PATH, content)
    write_file_safely(STATE_BACKUP_PATH, content)


def sync_status_url(config: dict) -> str:
    return config.get("sync_status_url") or config["api_url"].rsplit("/", 1)[0] + "/sync-status"


def sync_requested(config: dict) -> bool:
    """Ask the app whether someone pressed "Sync Attendance" since our last upload."""
    try:
        response = requests.get(
            sync_status_url(config),
            headers={"Authorization": f"Bearer {config['api_token']}", "Accept": "application/json"},
            timeout=config.get("request_timeout_seconds", 15),
        )
        response.raise_for_status()
        return bool(response.json().get("sync_requested"))
    except (requests.RequestException, ValueError) as exc:
        log.warning("Could not check for a sync request: %s", exc)
        return False


def device_read_due(config: dict, state: dict) -> bool:
    last_read = state.get("last_device_read_at")
    if not last_read:
        return True
    interval = timedelta(minutes=config.get("sync_interval_minutes", 5))
    return datetime.now() - datetime.fromisoformat(last_read) >= interval


def sync_users(config: dict, state: dict, users) -> None:
    """Send the device's user list to the app, but only when it changed."""
    payload = sorted(
        ({"pin": str(u.user_id).strip(), "name": (u.name or "").strip()} for u in users if str(u.user_id).strip()),
        key=lambda u: u["pin"],
    )
    digest = hashlib.sha256(json.dumps(payload).encode("utf-8")).hexdigest()

    if digest == state.get("users_hash"):
        return

    try:
        response = requests.post(
            config["api_url"].rsplit("/", 1)[0] + "/users",
            json={"users": payload},
            headers={"Authorization": f"Bearer {config['api_token']}", "Accept": "application/json"},
            timeout=config.get("request_timeout_seconds", 15),
        )
        response.raise_for_status()
    except requests.RequestException as exc:
        # Not fatal: punches still get uploaded, and the next run retries.
        log.warning("Could not send the device user list: %s", exc)
        return

    log.info("Sent %d device user(s): %s", len(payload), response.json())
    state["users_hash"] = digest
    save_state(state)


def post_lines(config: dict, lines: list) -> dict:
    response = requests.post(
        config["api_url"],
        json={"lines": lines},
        headers={"Authorization": f"Bearer {config['api_token']}", "Accept": "application/json"},
        timeout=config.get("request_timeout_seconds", 15),
    )
    response.raise_for_status()
    return response.json()


def fetch_from_device(config: dict):
    """Returns (users, attendance_records) read in one connection."""
    zk = ZK(
        config["device_ip"],
        port=config.get("device_port", 4370),
        timeout=10,
        password=config.get("device_password", 0),
        force_udp=config.get("force_udp", False),
        ommit_ping=False,
    )

    conn = None
    try:
        conn = zk.connect()
        conn.disable_device()  # pause the device's keypad while we read, avoids write races
        users = conn.get_users()
        records = conn.get_attendance()
        return users, records
    finally:
        if conn is not None:
            try:
                conn.enable_device()
                conn.disconnect()
            except Exception:  # noqa: BLE001 - best effort cleanup
                pass


def to_attlog_line(record) -> str:
    # PIN, "Y-m-d H:i:s", punch-type (0 check-in / 1 check-out / ...), verify-method
    ts = record.timestamp
    if isinstance(ts, datetime):
        ts = ts.strftime("%Y-%m-%d %H:%M:%S")
    punch = getattr(record, "punch", 0) or 0
    return f"{record.user_id}\t{ts}\t{punch}\t1"


def main() -> None:
    config = load_config()
    state = load_state()

    forced = False
    if not device_read_due(config, state):
        forced = sync_requested(config)
        if not forced:
            return  # quiet minute: not due yet and nobody pressed Sync
        log.info("Sync requested from the TOS app.")

    last_synced = state.get("last_synced_timestamp")
    last_synced_dt = datetime.fromisoformat(last_synced) if last_synced else None

    log.info("Connecting to device at %s:%s ...", config["device_ip"], config.get("device_port", 4370))

    try:
        users, records = fetch_from_device(config)
    except Exception:
        log.exception("Could not read attendance from the device. Is it powered on and reachable on the LAN?")
        sys.exit(1)

    log.info("Device returned %d user(s) and %d total log entries.", len(users), len(records))

    state["last_device_read_at"] = datetime.now().isoformat(timespec="seconds")
    save_state(state)

    # Before the punches, so a newly enrolled person already has an
    # Employee when their first punches arrive.
    sync_users(config, state, users)

    new_records = [
        r for r in records
        if last_synced_dt is None or r.timestamp > last_synced_dt
    ]

    if not new_records:
        log.info("Nothing new since last sync (%s).", last_synced or "never")
        if forced:
            # An upload is what clears the app's sync request, so send an
            # empty batch to acknowledge it even when there's nothing new.
            try:
                post_lines(config, [])
            except requests.RequestException:
                log.exception("Failed to acknowledge the sync request.")
                sys.exit(1)
        return

    new_records.sort(key=lambda r: r.timestamp)

    # The server caps a single request at 2000 lines (see ZkBridgeController).
    # A device that's never synced before (or was offline a long time) can
    # easily hold more than that, so send it in batches -- and save the
    # watermark after each successful batch, so a failure partway through
    # doesn't force re-sending punches that already made it in.
    # Batches are kept small so a full re-sync can't hit the request timeout.
    BATCH_SIZE = 200
    batches = [new_records[i:i + BATCH_SIZE] for i in range(0, len(new_records), BATCH_SIZE)]

    for batch_num, batch in enumerate(batches, start=1):
        lines = [to_attlog_line(r) for r in batch]

        log.info(
            "Sending batch %d/%d (%d punch(es)) to %s ...",
            batch_num, len(batches), len(lines), config["api_url"],
        )

        try:
            result = post_lines(config, lines)
        except requests.RequestException:
            log.exception(
                "Failed to reach the TOS app on batch %d/%d. Will retry from here on next "
                "scheduled run without losing data already sent.",
                batch_num, len(batches),
            )
            sys.exit(1)

        log.info("Server accepted: %s", result)

        # Only advance the watermark after a confirmed successful upload.
        state["last_synced_timestamp"] = batch[-1].timestamp.isoformat()
        save_state(state)

    log.info("Sync complete. Watermark advanced to %s.", state["last_synced_timestamp"])


if __name__ == "__main__":
    try:
        main()
    except Exception:  # noqa: BLE001 - the scheduled task has no console, so log it or it's lost
        log.exception("The bridge stopped because of an unexpected error.")
        sys.exit(1)
