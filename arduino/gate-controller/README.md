/*
 * IETI SEVS gate controller - Arduino UNO R4 WiFi
 * (USB SERIAL-ONLY + optional ETHERNET / Wi-Fi / GSM)
 *
 * Per tap: read UID -> hand it to the local PC bridge over USB Serial ->
 * the bridge posts it to Laravel /api/rfid-scan and sends the JSON answer
 * back -> beep if Laravel says beep=true -> send SMS via A7670C if an
 * "sms" object is returned.
 *
 * USB Serial protocol (115200 baud, one line per message):
 *   Arduino -> PC : SCAN:<UID>:<SCAN_ID>
 *   PC -> Arduino : RESULT:<SCAN_ID>:<json>
 * The JSON is the exact body returned by POST /api/rfid-scan. The PC side is
 * ops/serial-bridge.ps1; it ignores every other serial line (boot log, etc.).
 *
 * Set USE_SERIAL_ONLY to false to use the original network transport:
 * Ethernet (W5500) first, Wi-Fi backup second, USB Serial fallback last.
 *
 * Laravel request (sent by the PC bridge):
 *   {"uid":"A1B2C3D4","sms_channel":"gsm","scan_id":"12345-a1b2c3"}
 *
 * Expected response, e.g.:
 *   {"beep":false,"sms":{"phone":"+639171234567","message":"Juan entered at 7:45 AM"}}
 *
 * A7670C wiring: modem TX -> UNO pin 0 (RX), modem RX -> UNO pin 1 (TX), common GND.
 * The sketch folder MUST be named "gate-controller".
 */

#include <SPI.h>
#include <WiFiS3.h>
#include <Ethernet.h>
#include <MFRC522.h>

// ---------------------------------------------------------------------------
// Transport
// ---------------------------------------------------------------------------
// true  = USB Serial only. The Arduino never touches Ethernet/Wi-Fi; the PC
//         bridge (ops/serial-bridge.ps1) forwards taps to Laravel.
// false = original network mode: Ethernet first, Wi-Fi backup, serial fallback.
constexpr bool USE_SERIAL_ONLY = true;

// How long to wait for the PC bridge to answer a SCAN line. Keep this above
// the bridge's HTTP timeout (10 s) so a slow Laravel request can still reply.
constexpr unsigned long SERIAL_RESULT_TIMEOUT_MS = 12000;

// ---------------------------------------------------------------------------
// Network settings (only used when USE_SERIAL_ONLY is false)
// ---------------------------------------------------------------------------
const char *SERVER_HOST = "192.168.100.71";
const char *SERVER_HOST_WIFI = "192.168.100.71";
const uint16_t SERVER_PORT = 8000;
const char *SERVER_PATH = "/api/rfid-scan";

// Wi-Fi backup (2.4 GHz networks only)
constexpr bool USE_WIFI_BACKUP = true;
const char *WIFI_SSID = "HUAWEI-2.4G-2b8E";
const char *WIFI_PASS = "Karma101718";
constexpr unsigned long WIFI_RETRY_MS = 60000;

// USB Serial fallback when Ethernet and Wi-Fi are unavailable
constexpr bool USE_SERIAL_FALLBACK = true;

constexpr unsigned long GSM_BAUD = 115200;

// ---------------------------------------------------------------------------
// Pins
// ---------------------------------------------------------------------------
constexpr uint8_t ETH_CS_PIN = 10;
constexpr uint8_t ETH_RST_PIN = 9;
constexpr uint8_t RFID_SS_PIN = 8;
constexpr uint8_t RFID_RST_PIN = 7;
constexpr uint8_t BUZZER_PIN = 6;
constexpr bool BUZZER_ACTIVE_HIGH = true;

// Ethernet identity
// The Arduino needs its own free address on the same network as the Laravel
// PC. Never use the same address as SERVER_HOST.
constexpr bool ETH_USE_DHCP = false;
byte ethMac[] = { 0xDE, 0xAD, 0xBE, 0xEF, 0xFE, 0xED };
IPAddress ethFixedIp(192, 168, 100, 72);
IPAddress ethDns(192, 168, 100, 1);
IPAddress ethGateway(192, 168, 100, 1);
IPAddress ethSubnet(255, 255, 255, 0);

constexpr unsigned long HTTP_TIMEOUT_MS = 8000;
constexpr unsigned long SAME_CARD_COOLDOWN_MS = 2000;

MFRC522 rfid(RFID_SS_PIN, RFID_RST_PIN);
EthernetClient ethClient;
WiFiClient wifiClient;

IPAddress serverIpEth;
IPAddress serverIpWifi;
bool ethernetReady = false;
bool rfidReady = false;
bool wifiTried = false;
unsigned long lastWifiTryMs = 0;

bool gsmReady = false;
String lastUid = "";
unsigned long lastScanMs = 0;

// ---------------------------------------------------------------------------
// Logging
// ---------------------------------------------------------------------------
void logStep(const char *msg)
{
  Serial.println(msg);
  Serial.flush();
}

void logValue(const char *label, const String &value)
{
  Serial.print(label);
  Serial.println(value);
  Serial.flush();
}

// Never leave two SPI devices selected at the same time.
void setSpiChipSelectsIdle()
{
  digitalWrite(ETH_CS_PIN, HIGH);
  digitalWrite(RFID_SS_PIN, HIGH);
}

// ---------------------------------------------------------------------------
// Tiny JSON helpers
// ---------------------------------------------------------------------------
bool jsonBool(const String &json, const char *key, bool &out)
{
  const String needle = String("\"") + key + "\"";
  int pos = json.indexOf(needle);
  if (pos < 0) return false;

  pos = json.indexOf(':', pos + needle.length());
  if (pos < 0) return false;

  pos++;
  while (pos < (int)json.length() && (json[pos] == ' ' || json[pos] == '\t' || json[pos] == '\n' || json[pos] == '\r')) {
    pos++;
  }

  if (json.substring(pos, pos + 4) == "true") { out = true; return true; }
  if (json.substring(pos, pos + 5) == "false") { out = false; return true; }
  return false;
}

bool jsonString(const String &json, const char *key, String &out)
{
  const String needle = String("\"") + key + "\"";
  int pos = json.indexOf(needle);
  if (pos < 0) return false;

  pos = json.indexOf(':', pos + needle.length());
  if (pos < 0) return false;

  pos++;
  while (pos < (int)json.length() && (json[pos] == ' ' || json[pos] == '\t' || json[pos] == '\n' || json[pos] == '\r')) {
    pos++;
  }

  if (pos >= (int)json.length() || json[pos] != '"') return false;

  pos++;
  out = "";

  while (pos < (int)json.length()) {
    char c = json[pos++];

    if (c == '"') return true;

    if (c == '\\' && pos < (int)json.length()) {
      const char escaped = json[pos++];
      switch (escaped) {
        case 'n': c = '\n'; break;
        case 'r': c = '\r'; break;
        case 't': c = '\t'; break;
        case '"': c = '"'; break;
        case '\\': c = '\\'; break;
        case 'u': {
          // Laravel escapes names like "Peña" as "Pe\u00f1a". Decode the
          // 4 hex digits into UTF-8 bytes so the modem sends the real text.
          if (pos + 4 <= (int)json.length()) {
            unsigned int code = 0;
            bool valid = true;

            for (byte i = 0; i < 4; i++) {
              const char h = json[pos++];
              code <<= 4;
              if (h >= '0' && h <= '9') code |= (h - '0');
              else if (h >= 'a' && h <= 'f') code |= (h - 'a' + 10);
              else if (h >= 'A' && h <= 'F') code |= (h - 'A' + 10);
              else valid = false;
            }

            if (valid) {
              if (code < 0x80) {
                out += (char)code;
              } else if (code < 0x800) {
                out += (char)(0xC0 | (code >> 6));
                out += (char)(0x80 | (code & 0x3F));
              } else {
                out += (char)(0xE0 | (code >> 12));
                out += (char)(0x80 | ((code >> 6) & 0x3F));
                out += (char)(0x80 | (code & 0x3F));
              }
            }
            continue;
          }
          c = escaped;
          break;
        }
        default: c = escaped; break;
      }
    }
    out += c;
  }
  return false;
}

bool jsonSubObject(const String &json, const char *key, String &outObj)
{
  const String needle = String("\"") + key + "\"";
  int pos = json.indexOf(needle);
  if (pos < 0) return false;

  pos = json.indexOf(':', pos + needle.length());
  if (pos < 0) return false;

  pos++;
  while (pos < (int)json.length() && (json[pos] == ' ' || json[pos] == '\t' || json[pos] == '\n' || json[pos] == '\r')) {
    pos++;
  }

  if (pos >= (int)json.length() || json[pos] != '{') return false;

  int depth = 0;
  bool inString = false;
  int start = pos;

  for (int i = pos; i < (int)json.length(); i++) {
    char c = json[i];
    if (c == '"' && (i == 0 || json[i - 1] != '\\')) {
      inString = !inString;
    } else if (!inString) {
      if (c == '{') depth++;
      else if (c == '}') {
        depth--;
        if (depth == 0) {
          outObj = json.substring(start, i + 1);
          return true;
        }
      }
    }
  }
  return false;
}

// ---------------------------------------------------------------------------
// Buzzer
// ---------------------------------------------------------------------------
void setBuzzer(bool on)
{
  digitalWrite(BUZZER_PIN, BUZZER_ACTIVE_HIGH ? on : !on);
}

void beepInvalidScan()
{
  for (int i = 0; i < 2; i++) {
    setBuzzer(true);
    delay(120);
    setBuzzer(false);
    delay(100);
  }
}

// ---------------------------------------------------------------------------
// Ethernet
// ---------------------------------------------------------------------------
void startEthernet()
{
  pinMode(ETH_RST_PIN, OUTPUT);
  digitalWrite(ETH_RST_PIN, LOW);
  delay(50);
  digitalWrite(ETH_RST_PIN, HIGH);
  delay(300);

  setSpiChipSelectsIdle();
  Ethernet.init(ETH_CS_PIN);

  if (ETH_USE_DHCP) {
    logStep("Starting Ethernet (DHCP)...");
    if (Ethernet.begin(ethMac, 5000) == 0) {
      logStep("DHCP failed, using fixed IP");
      Ethernet.begin(ethMac, ethFixedIp, ethDns, ethGateway, ethSubnet);
    }
  } else {
    logStep("Starting Ethernet (fixed IP)...");
    Ethernet.begin(ethMac, ethFixedIp, ethDns, ethGateway, ethSubnet);
  }
  delay(1000);
  setSpiChipSelectsIdle();

  if (Ethernet.hardwareStatus() == EthernetNoHardware) {
    logStep("ERROR: W5500 not detected - check wiring/CS pin");
    ethernetReady = false;
  } else {
    ethernetReady = true;
  }
  if (Ethernet.linkStatus() == LinkOFF) {
    logStep("WARNING: Ethernet cable not connected");
  }

  logValue("Arduino IP: ", Ethernet.localIP().toString());
}

bool ethernetUsable()
{
  return ethernetReady && Ethernet.linkStatus() != LinkOFF;
}

// ---------------------------------------------------------------------------
// Wi-Fi backup
// ---------------------------------------------------------------------------
bool wifiUp()
{
  return USE_WIFI_BACKUP && WiFi.status() == WL_CONNECTED && WiFi.localIP() != IPAddress(0, 0, 0, 0);
}

bool connectWifi()
{
  if (!USE_WIFI_BACKUP) return false;

  logValue("Connecting to Wi-Fi: ", WIFI_SSID);
  WiFi.begin(WIFI_SSID, WIFI_PASS);

  const unsigned long start = millis();
  while (!wifiUp() && millis() - start < 8000) {
    delay(250);
  }

  if (wifiUp()) {
    logValue("Wi-Fi IP: ", WiFi.localIP().toString());
    return true;
  }

  logStep("Wi-Fi not available");
  return false;
}

bool ensureWifi()
{
  if (!USE_WIFI_BACKUP) return false;
  if (wifiUp()) return true;

  if (wifiTried && millis() - lastWifiTryMs < WIFI_RETRY_MS) {
    return false;
  }
  wifiTried = true;
  lastWifiTryMs = millis();
  return connectWifi();
}

// ---------------------------------------------------------------------------
// USB Serial transport (PC bridge)
// ---------------------------------------------------------------------------
// The PC bridge reads "SCAN:<UID>:<SCAN_ID>" and answers with
// "RESULT:<SCAN_ID>:<json>". Other lines (our own log messages, PING, etc.)
// are ignored so the protocol can share the USB port with debug output.
bool postViaSerial(const String &uid, String &body)
{
  body = "";

  const String scanId = String(millis()) + "-" + String(random(0, 0xFFFFFF), HEX);
  const String prefix = String("RESULT:") + scanId + ":";

  // Throw away anything left over from a previous scan or boot message.
  while (Serial.available()) Serial.read();

  Serial.print("SCAN:");
  Serial.print(uid);
  Serial.print(":");
  Serial.println(scanId);
  Serial.flush();

  logStep("Waiting for PC bridge...");

  String line = "";
  const unsigned long start = millis();

  while (millis() - start < SERIAL_RESULT_TIMEOUT_MS) {
    while (Serial.available()) {
      const char c = (char)Serial.read();

      if (c == '\n') {
        line.trim();

        if (line == "PING") {
          Serial.println("PONG");
          Serial.flush();
        } else if (line.startsWith(prefix)) {
          body = line.substring(prefix.length());
          return body.length() > 0;
        }
        // Any other line is a log message or a late reply for an older scan.

        line = "";
      } else if (c != '\r') {
        line += c;

        // Protect the small UNO RAM against a bridge that never sends a newline.
        if (line.length() > 2000) line = "";
      }
    }
  }

  logStep("USB Serial: no bridge reply (timeout)");
  return false;
}

// ---------------------------------------------------------------------------
// HTTP
// ---------------------------------------------------------------------------
bool postVia(Client &c, const IPAddress &ip, const char *hostHeader, const String &payload, String &body)
{
  body = "";
  setSpiChipSelectsIdle();

  if (!c.connect(ip, SERVER_PORT)) {
    logStep("HTTP: connect failed");
    setSpiChipSelectsIdle();
    return false;
  }

  c.print(String("POST ") + SERVER_PATH + " HTTP/1.1\r\n");
  c.print(String("Host: ") + hostHeader + ":" + SERVER_PORT + "\r\n");
  c.print("Content-Type: application/json\r\n");
  c.print("Accept: application/json\r\n");
  c.print(String("Content-Length: ") + payload.length() + "\r\n");
  c.print("Connection: close\r\n\r\n");
  c.print(payload);

  String raw = "";
  const unsigned long start = millis();

  while ((c.connected() || c.available()) && millis() - start < HTTP_TIMEOUT_MS) {
    while (c.available()) {
      raw += (char)c.read();
      if (raw.length() > 1500) break;
    }
    if (raw.length() > 1500) break;
  }
  c.stop();
  setSpiChipSelectsIdle();

  if (raw.length() == 0) {
    logStep("HTTP: no response (timeout)");
    return false;
  }

  const int first = raw.indexOf('{');
  const int last = raw.lastIndexOf('}');
  if (first < 0 || last <= first) {
    logValue("HTTP: no JSON in response: ", raw.substring(0, 80));
    return false;
  }

  body = raw.substring(first, last + 1);
  return true;
}

bool postScan(const String &uid, String &body)
{
  body = "";

  if (USE_SERIAL_ONLY) {
    return postViaSerial(uid, body);
  }

  const String scanId = String(millis()) + "-" + String(random(0, 0xFFFFFF), HEX);
  const String payload = String("{\"uid\":\"") + uid
                         + "\",\"sms_channel\":\"gsm\",\"scan_id\":\"" + scanId + "\"}";

  if (ethernetUsable()) {
    setSpiChipSelectsIdle();
    Ethernet.maintain();
    setSpiChipSelectsIdle();

    logStep("Sending via Ethernet...");
    if (postVia(ethClient, serverIpEth, SERVER_HOST, payload, body)) {
      return true;
    }
    logStep("Ethernet send failed");
  } else {
    logStep("No Ethernet link");
  }

  if (ensureWifi()) {
    logStep("Sending via Wi-Fi...");
    if (postVia(wifiClient, serverIpWifi, SERVER_HOST_WIFI, payload, body)) {
      return true;
    }
    logStep("Wi-Fi send failed");
  }

  if (USE_SERIAL_FALLBACK) {
    Serial.println(String("SCAN:") + uid + ":" + scanId);
    Serial.flush();
    logStep("Queued over USB Serial for local bridge");
  }

  return false;
}

// ---------------------------------------------------------------------------
// GSM (A7670C on hardware Serial1 = pins 0/1)
// ---------------------------------------------------------------------------
bool gsmWaitFor(const char *token, unsigned long timeoutMs)
{
  String buf = "";
  const unsigned long start = millis();
  while (millis() - start < timeoutMs) {
    while (Serial1.available()) {
      buf += (char)Serial1.read();
      if (buf.indexOf(token) >= 0) return true;
      if (buf.length() > 200) buf.remove(0, 100);
    }
  }
  return false;
}

bool gsmCommand(const char *cmd, const char *expect, unsigned long timeoutMs)
{
  while (Serial1.available()) Serial1.read();
  Serial1.println(cmd);
  return gsmWaitFor(expect, timeoutMs);
}

String gsmQuery(const char *cmd, unsigned long timeoutMs)
{
  while (Serial1.available()) Serial1.read();
  Serial1.println(cmd);

  String buf = "";
  const unsigned long start = millis();
  while (millis() - start < timeoutMs) {
    while (Serial1.available()) {
      buf += (char)Serial1.read();
      if (buf.indexOf("OK") >= 0 || buf.indexOf("ERROR") >= 0) {
        buf.trim();
        return buf;
      }
    }
  }
  buf.trim();
  return buf;
}

void startGsm()
{
  Serial1.begin(GSM_BAUD);
  delay(500);

  for (int i = 0; i < 5 && !gsmReady; i++) {
    gsmReady = gsmCommand("AT", "OK", 1000);
  }

  if (gsmReady) {
    gsmCommand("ATE0", "OK", 1000);
    gsmCommand("AT+CMGF=1", "OK", 1000);
    logStep("GSM modem ready");
  } else {
    logStep("WARNING: GSM modem not responding (SMS disabled)");
  }
}

bool sendSms(const String &number, const String &message)
{
  if (!gsmReady) {
    logStep("SMS skipped: modem not ready");
    return false;
  }

  while (Serial1.available()) Serial1.read();
  Serial1.print("AT+CMGS=\"");
  Serial1.print(number);
  Serial1.println("\"");

  if (!gsmWaitFor(">", 5000)) {
    logStep("SMS: no prompt");
    return false;
  }

  Serial1.print(message);
  Serial1.write(26);

  const bool ok = gsmWaitFor("+CMGS:", 30000);
  logStep(ok ? "SMS sent" : "SMS failed");
  return ok;
}

// ---------------------------------------------------------------------------
// Hardware Self-Check
// ---------------------------------------------------------------------------
void checkRfidHardware()
{
  setSpiChipSelectsIdle();
  rfid.PCD_Init();
  delay(50);

  const byte ver = rfid.PCD_ReadRegister(MFRC522::VersionReg);
  setSpiChipSelectsIdle();

  Serial.print("[CHECK] RFID (MFRC522): ");
  if (ver == 0x91 || ver == 0x92) {
    rfidReady = true;
    Serial.print("[OK] Version 0x");
    Serial.println(ver, HEX);
  } else if (ver == 0x00 || ver == 0xFF) {
    rfidReady = false;
    Serial.print("[FAIL] No SPI response (0x");
    Serial.print(ver, HEX);
    Serial.println(") - check 3.3V, GND, SCK/MISO/MOSI, SS=8, RST=7");
  } else {
    rfidReady = true;
    Serial.print("[WARN] Unexpected version 0x");
    Serial.println(ver, HEX);
  }
  Serial.flush();
}

void runHardwareSelfCheck()
{
  logStep("========== HARDWARE SELF-CHECK ==========");

  // 1. Buzzer
  Serial.print("[CHECK] Buzzer (Pin ");
  Serial.print(BUZZER_PIN);
  Serial.println("): [OK] Pulse test");
  setBuzzer(true);
  delay(60);
  setBuzzer(false);

  // 2. RFID
  checkRfidHardware();

  // 3-4. Network (skipped when the sketch talks only over USB Serial)
  if (USE_SERIAL_ONLY) {
    Serial.println("[CHECK] Transport: [OK] USB Serial only (PC bridge)");
  } else {
    // 3. Ethernet (W5500)
    Serial.print("[CHECK] Ethernet (W5500, CS=");
    Serial.print(ETH_CS_PIN);
    Serial.print("): ");
    if (Ethernet.hardwareStatus() == EthernetNoHardware) {
      Serial.println("[FAIL] Hardware not found");
    } else if (Ethernet.linkStatus() == LinkOFF) {
      Serial.println("[WARN] W5500 found, cable disconnected");
    } else {
      Serial.print("[OK] Link UP, IP=");
      Serial.println(Ethernet.localIP());
    }

    // 4. Wi-Fi
    Serial.print("[CHECK] Wi-Fi Backup: ");
    if (!USE_WIFI_BACKUP) {
      Serial.println("[OFF] Disabled");
    } else if (wifiUp()) {
      Serial.print("[OK] Connected, IP=");
      Serial.println(WiFi.localIP());
    } else {
      Serial.println("[WARN] Enabled, not connected yet");
    }
  }

  // 5. GSM (A7670C)
  Serial.println("[CHECK] GSM (A7670C on Serial1 pins 0/1):");
  if (!gsmReady) {
    Serial.println("  -> [FAIL] No AT response - check TX/RX, power, common GND");
  } else {
    Serial.println("  -> [OK] AT responsive");
    String csq = gsmQuery("AT+CSQ", 1500);
    if (csq.length() > 0) {
      Serial.print("  -> Signal: ");
      Serial.println(csq);
    }
  }

  logStep("=========================================");
}

// ---------------------------------------------------------------------------
// Arduino entry points
// ---------------------------------------------------------------------------
void setup()
{
  Serial.begin(115200);
  const unsigned long t = millis();
  while (!Serial && millis() - t < 3000) {}

  randomSeed(micros());

  logStep("IETI SEVS gate controller booting");

  pinMode(ETH_CS_PIN, OUTPUT);
  pinMode(RFID_SS_PIN, OUTPUT);
  setSpiChipSelectsIdle();

  pinMode(BUZZER_PIN, OUTPUT);
  setBuzzer(false);

  SPI.begin();

  if (USE_SERIAL_ONLY) {
    logStep("Transport: USB Serial only");
  } else {
    if (!serverIpEth.fromString(SERVER_HOST)) {
      logStep("ERROR: SERVER_HOST is not a valid IP address");
    }
    if (!serverIpWifi.fromString(SERVER_HOST_WIFI)) {
      logStep("ERROR: SERVER_HOST_WIFI is not a valid IP address");
    }

    startEthernet();
    setSpiChipSelectsIdle();

    // Wi-Fi at start-up only when there is no wired link
    if (USE_WIFI_BACKUP && !ethernetUsable()) {
      wifiTried = true;
      lastWifiTryMs = millis();
      connectWifi();
    }
  }

  startGsm();
  runHardwareSelfCheck();

  if (USE_SERIAL_ONLY) {
    Serial.println("READY:SERIAL");
    Serial.flush();
  } else {
    logValue("Laravel server: ", String(SERVER_HOST) + ":" + SERVER_PORT);
  }

  logStep("Ready - tap a card");
}

void loop()
{
  setSpiChipSelectsIdle();

  if (!rfid.PICC_IsNewCardPresent() || !rfid.PICC_ReadCardSerial()) {
    setSpiChipSelectsIdle();
    return;
  }

  String uid = "";
  for (byte i = 0; i < rfid.uid.size; i++) {
    if (rfid.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(rfid.uid.uidByte[i], HEX);
  }
  uid.toUpperCase();

  rfid.PICC_HaltA();
  rfid.PCD_StopCrypto1();
  setSpiChipSelectsIdle();

  if (uid == lastUid && millis() - lastScanMs < SAME_CARD_COOLDOWN_MS) {
    return;
  }
  lastUid = uid;
  lastScanMs = millis();

  logValue("Card UID: ", uid);

  String body;
  if (!postScan(uid, body)) {
    beepInvalidScan();
    return;
  }

  // Decide and beep before printing the response, so USB/serial logging never
  // delays the guard's feedback.
  bool beep = false;
  jsonBool(body, "beep", beep);
  if (beep) {
    beepInvalidScan();
  }

  logValue("Response: ", body);

  String smsObj;
  if (jsonSubObject(body, "sms", smsObj)) {
    String to, message;
    const bool hasNumber = jsonString(smsObj, "phone", to) || jsonString(smsObj, "to", to);

    if (hasNumber && jsonString(smsObj, "message", message)) {
      sendSms(to, message);
    } else {
      logStep("SMS object missing number or message");
    }
  }
}