# USB Serial bridge (IETI SEVS gate controller)

`serial-bridge.ps1` connects the Arduino gate controller to this PC when the
Arduino uses **USB Serial only** (`USE_SERIAL_ONLY = true` in the sketch).

The bridge reads each tap from the COM port, posts it to the same Laravel API
the network firmware used (`POST /api/rfid-scan`), and sends Laravel's JSON
answer back so the Arduino can beep and send SMS.

No Laravel code changes are needed. The endpoint, database, live feed,
registration scan mode and SMS logic are the same.

## Requirements

- Windows 10/11 with Windows PowerShell 5.1 (already installed).
- The Arduino connected by a **data-capable** USB cable.
- The sketch uploaded with `USE_SERIAL_ONLY = true`.
- The **Arduino IDE Serial Monitor closed** — it locks the COM port.

`curl.exe` (included with Windows 10/11) is used for the Laravel request when
available; otherwise the bridge falls back to the built-in .NET client.

## Start it

Use one of these:

| Command | When |
|---|---|
| `ops\start-gate.bat` | Start SEVS and the bridge together (normal gate use) |
| `ops\start-serial-bridge.bat` | SEVS is already running |
| `ops\start-serial-bridge.bat -Port COM5` | Auto-detect picked the wrong port |
| `ops\start-serial-bridge.bat -ListPorts` | See available COM ports |
| `ops\start-serial-bridge.bat -TestScan A1B2C3D4` | Post one UID and exit (no Arduino needed) |

The bridge auto-detects an Arduino/USB-serial port. If more than one device is
plugged in, pass `-Port`.

`start-gate.bat` opens the bridge in its own console window so you can watch
taps. Close that window to stop the bridge. Only one bridge can run at a time;
stop the current one before starting it with a different `-Port`.

## Options

```text
-Port COM5                 COM port (default: auto-detect)
-Baud 115200               Serial speed (must match the sketch)
-ServerUrl <url>           Default: http://127.0.0.1:8000/api/rfid-scan
-SmsChannel gsm            Kept for compatibility; SMS always uses the GSM modem
-ReconnectSeconds 5        Wait before retrying a missing port
-LogFile <path>            Default: storage\logs\serial-bridge.log
-Quiet                     No console output (still writes the log)
```

`SEVS_SERVER_URL` can also be set as an environment variable. It is used only
when `-ServerUrl` is omitted.

### Client PC

If the Arduino is connected to a **client** PC (not the host that owns the
database), point the bridge at the host:

```bat
ops\start-serial-bridge.bat -ServerUrl http://192.168.100.71:8000/api/rfid-scan
```

The host must allow port 8000 through Windows Firewall
(`ops\allow-lan-access.bat`).

Do **not** use `start-gate.bat` on a client: it starts a local server with its
own database. Open the host with the normal **IETI SEVS (Connect to Host)**
shortcut, then run the bridge separately.

## Serial protocol

The bridge and the Arduino share the USB port with normal debug output. Only
these lines matter:

| Direction | Line | Meaning |
|---|---|---|
| Arduino → PC | `SCAN:<UID>:<SCAN_ID>` | A card was tapped |
| PC → Arduino | `RESULT:<SCAN_ID>:<json>` | Laravel's response body (may include an `sms` payload) |
| Arduino → PC | `GSM:<path>:<json>` | GSM report to relay (SMS delivery status, health, automatic SIM load) |
| Arduino → PC | `GSMPOLL` | The Arduino asks for queued/resent SMS messages |
| PC → Arduino | `SENDSMS:<log_id>\|<to>\|<message>` | A queued SMS the modem must send (then report delivery) |

The bridge relays `GSM:` lines to the matching `/api/gsm/...` endpoint and
answers `GSMPOLL` with messages from `/api/gsm/outbox`. The bridge ignores boot
logs, `READY:SERIAL`, `PING` and anything else. The `SCAN_ID` makes retries
idempotent on Laravel's side (`scan_id` cache).

If Laravel cannot be reached, the bridge replies:

```json
{"beep":true,"status":"bridge_unreachable"}
```

so the buzzer warns the guard instead of silently accepting the tap.

## Speed

A healthy tap round-trips in roughly **100 ms**: USB serial (~3 ms), the Laravel
scan (~35 ms) and the reply back to the Arduino.

Two settings keep it that fast:

- **curl, not the .NET client.** The PHP built-in server answers .NET's POST
  around 700 ms late because of the `Expect: 100-continue` round trip; curl
  answers in tens of milliseconds. The bridge pipes the JSON body on stdin and
  reuses one response file, so nothing is created per tap.
- **SQLite WAL.** `config/database.php` runs the database in WAL mode with
  `synchronous=NORMAL`, so the entry-log and live-feed write commits in ~1 ms
  instead of ~200 ms. The `database.sqlite-wal` and `database.sqlite-shm` files
  beside `database.sqlite` are normal; backups use `VACUUM INTO` and restores
  remove stale side files automatically.

## Logs

Everything is written to `storage\logs\serial-bridge.log`:

```text
2026-12-13 14:00:25 [INFO] IETI SEVS serial bridge starting.
2026-12-13 14:00:25 [INFO] Laravel endpoint: http://127.0.0.1:8000/api/rfid-scan
2026-12-13 14:00:25 [INFO] SMS channel: gsm
2026-12-13 14:00:25 [INFO] HTTP transport: curl (fast)
2026-12-13 14:00:31 [INFO] Connected to COM5 at 115200 baud. Waiting for taps...
2026-12-13 14:00:40 [INFO] Card A1B2C3D4 (scan 12345-a1b2c3) [96 ms] -> {"status":"success","action":"time_in",...}
```

The log rotates to `serial-bridge.log.old` at 5 MB.

## Start automatically

Put a shortcut to `ops\start-gate.bat` in:

```text
%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup
```

The bridge is single-instance: launching the shortcut again does not open a
second COM port.

## Troubleshooting

| Symptom | Fix |
|---|---|
| `No Arduino serial port found` | Data-capable USB cable, close Serial Monitor, run `-ListPorts` |
| `Cannot open COMx` | Another program owns the port (Serial Monitor, second bridge), or wrong port |
| `USB Serial: no bridge reply (timeout)` in the sketch | Bridge not running, wrong COM port, or Laravel is down |
| Buzzer beeps twice on every tap | Bridge/Laravel unreachable; check the log |
| `bridge_unreachable` in the log | Laravel is not listening on port 8000, or `-ServerUrl` is wrong |
| Bridge opens the port then nothing happens | The sketch is still in network mode (`USE_SERIAL_ONLY = false`) |

### Upload fails with `No device found on COMx`

The port is listed and the cable is fine, but `bossac` never reaches the board. On the UNO R4 WiFi the USB port belongs to the ESP32-S3 *USB bridge*; if that firmware is old or wedged, the automatic 1200-bps reset never switches USB over to the RA4M1 bootloader. Double-tap RESET makes the "L" LED pulse but the upload still fails.

Fix it by restoring the bridge firmware (Arduino's official procedure):

1. Unplug USB. On the 6-pin header next to USB-C, short **GND** and **Download** (jumper wire or a pointy conductive object).
2. Plug USB in while the pins are shorted, then release. The board appears as an `ESP32-S3` / `USB JTAG/serial debug unit` on a new COM port.
3. Download `unor4wifi-update-windows.zip` from https://github.com/arduino/uno-r4-wifi-usb-bridge/releases/latest and extract it.
4. From that folder run:
   ```
   bin\espflash write-bin -p COMx -b 115200 0x0 firmware\UNOR4-WIFI-S3-*.bin
   ```
5. Unplug and replug USB (the board stays in ESP download mode until power-cycled). Upload the sketch again.

This also registers the board correctly with Arduino IDE 2.2.1+ under **Tools > Firmware Updater** for future updates.
