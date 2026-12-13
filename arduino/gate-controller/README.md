# IETI SEVS gate controller (UNO R4 WiFi)

Firmware for the RFID gate: MFRC522 reader + buzzer + A7670C GSM modem + W5500 Ethernet, with Wi-Fi as a backup link. It talks to the Laravel app at `POST /api/rfid-scan`.

## Network addresses

| Device | Address | Where it is set |
|---|---|---|
| Laravel PC (this project) | `192.168.100.2:8000` | `SERVER_HOST` in the sketch, `APP_URL` in `.env` |
| Arduino gate controller | `192.168.100.71` | `ethFixedIp` in the sketch |

`SERVER_HOST` is the **Laravel PC**, not the Arduino. The Arduino opens the HTTP connection to Laravel, so Laravel does not need to know the Arduino's IP.

The Laravel PC may also have a second Ethernet address such as `192.168.0.100`. That is a different subnet, so the Arduino cannot use it. Use the address on the same `192.168.100.x` network as the Arduino — in this setup that is the PC's Wi-Fi address, `192.168.100.2`.

If the Laravel PC is moved or gets a new LAN IP, update `SERVER_HOST` (and `SERVER_HOST_WIFI` if its Wi-Fi IP differs) before uploading the sketch.

## What happens on every tap

1. The RC522 UID is read and posted to Laravel as JSON.
2. Laravel checks enrollment, validity, and the entry log, then answers with a `beep` flag and (for a valid **time-in**) an SMS payload.
3. The buzzer sounds **only** when `beep` is `true` (rejected/unknown card), or twice when Laravel cannot be reached at all.
4. If the answer contains `sms`, the A7670C sends that exact text to the student's phone number. Laravel does **not** call the UniSMS API for these device scans.
5. Ethernet is tried first. If the cable is unplugged or the request fails, the sketch retries over Wi-Fi. `scan_id` is sent so a retry cannot toggle the entry twice.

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
| | SDA / SS | D9 |
| | RST | D7 |
| | MOSI | D11 |
| | MISO | D12 |
| | SCK | D13 |
| **W5500** | VCC / GND | 5 V / GND (follow your module) |
| | CS / SS | D10 |
| | RST | D8 |
| | MOSI / MISO / SCK | D11 / D12 / D13 |
| **Buzzer driver** | IN | D6 |
| | VCC / GND | As required by the module |
| **A7670C** | TX | Level shifter → **D0 (Serial1 RX)** |
| | RX | Level shifter ← **D1 (Serial1 TX)** |
| | VCC | External 3.8–4.2 V supply, **≥ 2 A peak** |
| | GND | Same ground as the Arduino |

Notes:

- On the UNO R4 WiFi, USB debug is `Serial` and GSM is `Serial1` on D0/D1.
- Wi-Fi is the backup link only. Ethernet is always preferred while the cable is connected.
- The A7670C is not 5 V tolerant. Use a logic-level shifter on both UART lines and a separate supply (the Arduino 5 V pin cannot deliver the transmit current spikes).
- If your buzzer module triggers on LOW, change `BUZZER_ACTIVE_HIGH` to `false`.

## Setup

1. Install Arduino IDE 2.x and the **Arduino UNO R4 Boards** core.
2. In Library Manager install **Ethernet** (Arduino) and **MFRC522** (Miguel Balboa). No JSON library is required.
3. Edit the settings at the top of `gate-controller.ino`:
   - `SERVER_HOST` and `SERVER_PORT` — the Laravel PC, matching `APP_URL` in `.env` (currently `192.168.100.2:8000`).
   - `SERVER_HOST_WIFI` — the Laravel PC as seen over Wi-Fi; leave the same unless its Wi-Fi adapter has another IP.
   - `WIFI_SSID` / `WIFI_PASS` — a 2.4 GHz network reachable by both the PC and the Arduino.
   - `ethFixedIp` — the Arduino's own address (currently `192.168.100.71`). `ETH_USE_DHCP` is `false`, so this address is always used; set it to `true` if the router should assign one.
   - `GSM_BAUD` — the sketch uses `115200`; change it if your A7670C uses another rate.
4. On the Windows PC run `ops\allow-lan-access.bat` as administrator so the Arduino can reach port 8000. Confirm `http://192.168.100.2:8000/up` opens from another device on the LAN.
5. Upload the sketch and open Serial Monitor at 115200. You should see the Ethernet IP, `Laravel server: 192.168.100.2:8000`, and `GSM modem ready` (or a warning when no modem is attached).
6. Tap a registered card. The Serial Monitor should show `Response: ...` and Laravel should record the entry.

## Laravel requirements

- Students need a `phone_number` and a current RFID tag in the registrar page. Laravel normalizes numbers like `09171234567` to `+639171234567` before handing them to the modem.
- The gate sketch sends `sms_channel=gsm`, so Laravel returns the SMS payload instead of calling the UniSMS API.
- A first tap of the day is a `time_in` and produces an SMS. The next tap is a `time_out` and produces no SMS.
- Unenrolled/expired/unknown cards are logged as denied entries and make the buzzer beep twice.
- The existing UniSMS API flow is unchanged for callers that omit `sms_channel` (browser/tests).

## Troubleshooting

| Symptom | Check |
|---|---|
| `HTTP: connect failed` | Wrong `SERVER_HOST`, Windows Firewall (`allow-lan-access.bat`), or Laravel not running on port 8000 |
| `HTTP: no response (timeout)` | Laravel is listening but not answering; check the `php artisan serve` window and `http://192.168.100.2:8000/up` |
| `No Ethernet link` | Cable/link LED, CS/RST wiring, `ethFixedIp`/DHCP conflict |
| `Wi-Fi not available` | Wrong SSID/password, 5 GHz-only network, or out of range |
| `GSM modem not responding` | TX/RX crossed correctly, level shifter, external ≥2 A supply, common ground, or change `GSM_BAUD` |
| `SMS skipped: modem not ready` | SIM inserted/unlocked, antenna connected, network registration |
| Buzzer never sounds | `BUZZER_ACTIVE_HIGH` polarity, module IN pin, rejected-card test (unknown tag) |
| Buzzer sounds on valid taps | Laravel returned `beep: true` — check the student's enrollment/school year in the registrar page |
| No SMS on a valid tap | Look for `Response:` in Serial Monitor; Laravel only returns `sms` on `time_in`, and only when the student has a phone number |
