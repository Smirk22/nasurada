# IETI SEVS gate controller (UNO R4 WiFi)

Firmware for the RFID gate: MFRC522 reader + buzzer, with an optional A7670C GSM modem, W5500 Ethernet and Wi-Fi backup. It talks to the Laravel app at `POST /api/rfid-scan`.

By default the sketch is **USB Serial only** (`USE_SERIAL_ONLY = true`). The Arduino is connected to the PC with a USB cable and `ops\serial-bridge.ps1` forwards each tap to Laravel. No Ethernet or Wi-Fi is required for this mode. Set `USE_SERIAL_ONLY = false` to use the original Ethernet-first / Wi-Fi-backup transport.

## Quick start (USB Serial only)

1. Wire the MFRC522 and buzzer (see [Wiring](#wiring)). The GSM modem is optional.
2. Upload the sketch with `USE_SERIAL_ONLY = true` (the default).
3. **Close the Arduino IDE Serial Monitor.** It locks the COM port, so the bridge cannot open it.
4. On the PC run `ops\start-gate.bat` to start SEVS and the bridge together, or run `ops\start-serial-bridge.bat` if SEVS is already running.
5. Open `storage\logs\serial-bridge.log`. Tap a card: the bridge logs `Card <UID>` and Laravel records the entry.

The bridge auto-detects the Arduino COM port. If it picks the wrong device, pass the port explicitly:

```bat
ops\start-serial-bridge.bat -Port COM5
ops\start-serial-bridge.bat -ListPorts
```

> The bridge and the Arduino IDE Serial Monitor cannot use the same COM port at the same time. Stop the bridge before opening the monitor, and close the monitor before starting the bridge.

## USB Serial protocol

The sketch and the bridge share the USB port with normal debug output. Only these
lines are part of the protocol:

| Direction | Line | Meaning |
|---|---|---|
| Arduino → PC | `SCAN:<UID>:<SCAN_ID>` | A card was tapped |
| PC → Arduino | `RESULT:<SCAN_ID>:<json>` | Laravel's response body |

The JSON is the exact body returned by `POST /api/rfid-scan`, so the sketch reuses its existing `beep` and `sms` parser. If the bridge cannot reach Laravel, it answers with `{"beep":true,...}` so the buzzer warns the guard instead of silently accepting the tap.

The bridge posts `sms_channel: "gsm"` by default, so Laravel returns the SMS text and the Arduino's A7670C sends it. If the Arduino has no modem, set the channel to `api` and let Laravel call UniSMS instead:

```bat
ops\start-serial-bridge.bat -SmsChannel api
```

## Network addresses (only when `USE_SERIAL_ONLY = false`)

| Device | Address | Where it is set |
|---|---|---|
| Laravel PC (this project) | the PC's LAN IP on the Arduino's network | `SERVER_HOST` in the sketch (currently `192.168.100.71`) |
| Arduino gate controller | a **free** address on the same network | `ethFixedIp` in the sketch (currently `192.168.100.72`) |

`SERVER_HOST` is the **Laravel PC**, not the Arduino. The Arduino opens the HTTP connection to Laravel, so Laravel does not need to know the Arduino's IP. `ethFixedIp` and `SERVER_HOST` must never be the same address.

Find the PC's current IP with `ipconfig` (look at the adapter on the same `192.168.100.x` network as the Arduino). The PC may have a second address on another subnet, such as `192.168.0.100`; the Arduino cannot use it.

If the Laravel PC is moved or gets a new LAN IP, update `SERVER_HOST` (and `SERVER_HOST_WIFI` if its Wi-Fi IP differs) before uploading the sketch. The serial-only default needs none of this.

## What happens on every tap

1. The RC522 UID is read.
2. **USB Serial only (default):** the sketch prints `SCAN:<UID>:<SCAN_ID>` and waits up to 12 seconds for the PC bridge to answer with `RESULT:<SCAN_ID>:<json>`.
3. The bridge posts the tap to Laravel as JSON. Laravel checks enrollment, validity, and the entry log, then answers with a `beep` flag and (for a valid **time-in**) an SMS payload.
4. The bridge returns that JSON to the Arduino; the buzzer sounds **only** when `beep` is `true` (rejected/unknown card), or twice when the bridge/Laravel cannot be reached.
5. If the answer contains `sms`, the A7670C sends that exact text to the student's phone number. Laravel does **not** call the UniSMS API for device scans that use `sms_channel: "gsm"`.
6. **Network mode (`USE_SERIAL_ONLY = false`):** Ethernet is tried first. If the cable is unplugged or the request fails, the sketch retries over Wi-Fi, then falls back to one-way `SCAN:` output. `scan_id` is sent so a retry cannot toggle the entry twice.

Laravel request:

```http
POST /api/rfid-scan HTTP/1.1
Content-Type: application/json

{"uid":"A1B2C3D4","sms_channel":"gsm","scan_id":"12345-a1b2c3"}
```

```json
{
  "status": "success",
  "action": "time_in",
  "student": "Ana Reyes",
  "beep": false,
  "sms": {
    "student_id": 12,
    "phone": "+639171234567",
    "to": "+639171234567",
    "message": "Hi Ana, your RFID was scanned at 8:15 AM on November 27, 2026. Entry granted."
  }
}
```

Rejected scans answer `4xx` with `"beep": true` and no `sms`, so the modem never texts anyone for an invalid card.

## Wiring

| Module | Module pin | UNO R4 WiFi pin |
|---|---|---|
| **MFRC522** | VCC | 3.3 V (never 5 V) |
| | GND | GND |
| | SDA / SS | **D8** (`RFID_SS_PIN`) |
| | RST | D7 (`RFID_RST_PIN`) |
| | MOSI | D11 |
| | MISO | D12 |
| | SCK | D13 |
| **Buzzer driver** | IN | D6 |
| | VCC / GND | As required by the module |
| **PC (serial-only)** | USB cable | USB port on the UNO R4 WiFi |
| **W5500** *(network mode only)* | VCC / GND | 5 V / GND (follow your module) |
| | CS / SS | D10 (`ETH_CS_PIN`) |
| | RST | **D9** (`ETH_RST_PIN`) |
| | MOSI / MISO / SCK | D11 / D12 / D13 |
| **A7670C** *(optional)* | TX | Level shifter → **D0 (Serial1 RX)** |
| | RX | Level shifter ← **D1 (Serial1 TX)** |
| | VCC | External 3.8–4.2 V supply, **≥ 2 A peak** |
| | GND | Same ground as the Arduino |

Notes:

- The MFRC522 and W5500 share the SPI bus (D11/D12/D13); each has its own CS pin.
- On the UNO R4 WiFi, USB debug is `Serial` and GSM is `Serial1` on D0/D1.
- In serial-only mode the W5500 and Wi-Fi are not used at all.
- The A7670C is not 5 V tolerant. Use a logic-level shifter on both UART lines and a separate supply (the Arduino 5 V pin cannot deliver the transmit current spikes).
- If your buzzer module triggers on LOW, change `BUZZER_ACTIVE_HIGH` to `false`.

## Setup

1. Install Arduino IDE 2.x and the **Arduino UNO R4 Boards** core.
2. In Library Manager install **MFRC522** (Miguel Balboa) and **Ethernet** (Arduino). The sketch includes both even in serial-only mode, so both must be present to compile. No JSON library is required.
3. Edit the settings at the top of `gate-controller.ino`:
   - `USE_SERIAL_ONLY` — `true` (default) for the USB cable bridge; `false` for network mode.
   - **Serial-only mode:** no network settings are needed. `GSM_BAUD` is only needed if an A7670C is attached.
   - **Network mode:** set `SERVER_HOST` and `SERVER_PORT` (the Laravel PC, matching `APP_URL` in `.env`), `SERVER_HOST_WIFI`, `WIFI_SSID` / `WIFI_PASS`, and `ethFixedIp` (currently `192.168.100.72`, must differ from `SERVER_HOST`).
4. Upload the sketch.
5. **Close the Arduino IDE Serial Monitor**, then start the PC bridge:
   - `ops\start-gate.bat` — starts SEVS and the bridge together, or
   - `ops\start-serial-bridge.bat` — if SEVS is already running.
6. Tap a registered card. `storage\logs\serial-bridge.log` should show `Card <UID>` and the response, and Laravel should record the entry.

For network mode, also run `ops\allow-lan-access.bat` as administrator on the Windows PC so the Arduino can reach port 8000, and confirm `http://<Laravel-PC>:8000/up` opens from another device on the LAN.

## Laravel requirements

- Students need a `phone_number` and a current RFID tag in the registrar page. Laravel normalizes numbers like `09171234567` to `+639171234567` before handing them to the modem.
- The gate sketch sends `sms_channel=gsm`, so Laravel returns the SMS payload instead of calling the UniSMS API.
- A first tap of the day is a `time_in` and produces an SMS. The next tap is a `time_out` and produces no SMS.
- Unenrolled/expired/unknown cards are logged as denied entries and make the buzzer beep twice.
- The existing UniSMS API flow is unchanged for callers that omit `sms_channel` (browser/tests).

## Troubleshooting

| Symptom | Check |
|---|---|
| `No Arduino serial port found` | Use a data-capable USB cable, check Device Manager, close the Arduino IDE Serial Monitor, then run `ops\start-serial-bridge.bat -ListPorts` |
| `Cannot open COMx` | The port is busy (Serial Monitor or a second bridge) or the wrong port; close the other program or pass `-Port COMx` |
| `USB Serial: no bridge reply (timeout)` | Start `ops\start-serial-bridge.bat`; check the COM port and that Laravel is running on port 8000 |
| Buzzer beeps twice on every tap | The bridge is not running or Laravel is unreachable; check `storage\logs\serial-bridge.log` |
| Bridge logs `bridge_unreachable` | Laravel is not running, or `-ServerUrl` points to the wrong host/port |
| `HTTP: connect failed` (network mode) | Wrong `SERVER_HOST`, Windows Firewall (`allow-lan-access.bat`), or Laravel not running on port 8000 |
| `HTTP: no response (timeout)` (network mode) | Laravel is listening but not answering; check the `php artisan serve` window and `/up` |
| `No Ethernet link` (network mode) | Cable/link LED, CS/RST wiring, `ethFixedIp`/DHCP conflict |
| `Wi-Fi not available` (network mode) | Wrong SSID/password, 5 GHz-only network, or out of range |
| `GSM modem not responding` | TX/RX crossed correctly, level shifter, external ≥2 A supply, common ground, or change `GSM_BAUD` |
| `SMS skipped: modem not ready` | SIM inserted/unlocked, antenna connected, network registration |
| Buzzer never sounds | `BUZZER_ACTIVE_HIGH` polarity, module IN pin, rejected-card test (unknown tag) |
| Buzzer sounds on valid taps | Laravel returned `beep: true` — check the student's enrollment/school year in the registrar page |
| No SMS on a valid tap | Check `storage\logs\serial-bridge.log` for the response; Laravel only returns `sms` on `time_in`, and only when the student has a phone number. In network mode, use the Serial Monitor instead (stop the bridge first) |
