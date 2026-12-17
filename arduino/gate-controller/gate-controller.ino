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

// GSM gateway reporting / automatic SIM load detection
const char *GSM_CARRIER_NAME = "Globe"; // Globe, Smart, DITO, TNT, or GOMO
const char *GSM_BALANCE_USSD = "*143#"; // carrier balance code (e.g. Globe *143#, Smart *123#)
constexpr bool GSM_BALANCE_QUERY_ENABLED = false; // set true once the USSD code works on this SIM
constexpr unsigned long GSM_STATUS_INTERVAL_MS = 60000;
constexpr unsigned long GSM_OUTBOX_INTERVAL_MS = 20000;
constexpr unsigned long GSM_BALANCE_INTERVAL_MS = 600000;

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

// GSM background task state
unsigned long lastGsmStatusMs = 0;
unsigned long lastGsmOutboxMs = 0;
unsigned long lastGsmBalanceMs = 0;
bool gsmBalanceValid = false;
float gsmBalance = 0;
String gsmLineBuffer = "";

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

bool jsonInt(const String &json, const char *key, long &out)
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

  const int start = pos;
  if (pos < (int)json.length() && json[pos] == '-') pos++;
  while (pos < (int)json.length() && json[pos] >= '0' && json[pos] <= '9') pos++;

  if (pos == start) return false;

  out = json.substring(start, pos).toInt();
  return true;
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
bool postVia(Client &c, const IPAddress &ip, const char *hostHeader, const String &payload, String &body, const char *path = SERVER_PATH, const char *method = "POST")
{
  body = "";
  setSpiChipSelectsIdle();

  if (!c.connect(ip, SERVER_PORT)) {
    logStep("HTTP: connect failed");
    setSpiChipSelectsIdle();
    return false;
  }

  c.print(String(method) + " " + path + " HTTP/1.1\r\n");
  c.print(String("Host: ") + hostHeader + ":" + SERVER_PORT + "\r\n");
  c.print("Accept: application/json\r\n");
  if (String(method) != "GET") {
    c.print("Content-Type: application/json\r\n");
    c.print(String("Content-Length: ") + payload.length() + "\r\n");
  }
  c.print("Connection: close\r\n\r\n");
  if (payload.length() > 0) c.print(payload);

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
    gsmCommand("AT+CNMI=2,1,0,0,0", "OK", 1000);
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
// GSM reporting: delivery status, health heartbeat, automatic SIM loads,
// incoming carrier SMS, and outbox polling for resent messages.
// ---------------------------------------------------------------------------
String escapeJsonText(const String &value)
{
  String out = "";
  for (unsigned int i = 0; i < value.length(); i++) {
    const char c = value[i];
    if (c == '\\' || c == '"') {
      out += '\\';
      out += c;
    } else if (c == '\r' || c == '\n' || c == '\t') {
      out += ' ';
    } else {
      out += c;
    }
  }
  return out;
}

// Network mode (USE_SERIAL_ONLY = false) generic request. Returns false in
// serial-only mode because the PC bridge performs those requests instead.
bool sendApiRequest(const char *method, const char *path, const String &payload, String &body)
{
  body = "";

  if (ethernetUsable()) {
    setSpiChipSelectsIdle();
    Ethernet.maintain();
    setSpiChipSelectsIdle();

    if (postVia(ethClient, serverIpEth, SERVER_HOST, payload, body, path, method)) {
      return true;
    }
  }

  if (ensureWifi()) {
    if (postVia(wifiClient, serverIpWifi, SERVER_HOST_WIFI, payload, body, path, method)) {
      return true;
    }
  }

  return false;
}

// Reports a JSON payload to an /api/gsm/... endpoint. In USB Serial mode the
// report is printed as "GSM:<path>:<json>" and the PC bridge posts it.
bool postGsmReport(const char *path, const String &payload)
{
  if (USE_SERIAL_ONLY) {
    Serial.print("GSM:");
    Serial.print(path);
    Serial.print(":");
    Serial.println(payload);
    Serial.flush();
    return true;
  }

  String body;
  return sendApiRequest("POST", path, payload, body);
}

void reportSmsStatus(long smsLogId, bool ok)
{
  if (smsLogId <= 0) return;

  String payload = String("{\"log_id\":") + String(smsLogId)
                 + ",\"status\":\"" + (ok ? "sent" : "failed") + "\"";

  if (!ok) {
    payload += ",\"error\":\"SMS failed on GSM modem\"";
  }

  payload += "}";
  postGsmReport("/api/gsm/sms-status", payload);
}

bool containsTextCI(const String &haystack, const char *needle)
{
  String lower = haystack;
  lower.toLowerCase();
  return lower.indexOf(String(needle)) >= 0;
}

bool parseNumberAfterMarker(const String &s, int start, float &out)
{
  int i = start;
  while (i < (int)s.length() && (s[i] == ' ' || s[i] == '\t')) i++;

  const int begin = i;
  while (i < (int)s.length() && ((s[i] >= '0' && s[i] <= '9') || s[i] == '.' || s[i] == ',')) i++;

  if (i == begin) return false;

  String token = s.substring(begin, i);
  token.replace(",", "");
  out = token.toFloat();
  return out > 0;
}

// Extract a peso amount such as "P100.00", "PHP100", or "₱100".
bool parsePesoAmount(const String &text, float &out)
{
  String lower = text;
  lower.toLowerCase();

  int bal = lower.indexOf("balance");
  if (bal < 0) bal = lower.indexOf("bal ");
  if (bal >= 0) {
    int p = lower.indexOf('p', bal);
    if (p >= 0 && parseNumberAfterMarker(text, p + 1, out)) return true;
  }

  for (int i = 0; i < (int)text.length(); i++) {
    const char c = text[i];

    if (c == 'P' || c == 'p') {
      int j = i + 1;
      if (j + 1 < (int)text.length()
          && (text[j] == 'H' || text[j] == 'h')
          && (text[j + 1] == 'P' || text[j + 1] == 'p')) {
        j += 2;
      }
      if (parseNumberAfterMarker(text, j, out)) return true;
    } else if ((byte)c == 0xB1) { // last byte of the UTF-8 peso sign
      if (parseNumberAfterMarker(text, i + 1, out)) return true;
    }
  }

  return false;
}

void processSmsText(const String &text)
{
  float amount = 0;

  if (parsePesoAmount(text, amount)) {
    const bool looksLikeLoad = containsTextCI(text, "load")
        || containsTextCI(text, "top up")
        || containsTextCI(text, "top-up")
        || containsTextCI(text, "reload");
    const bool looksLikeDebit = containsTextCI(text, "deduct")
        || containsTextCI(text, "consumed")
        || containsTextCI(text, "expired")
        || containsTextCI(text, "expire");

    if (looksLikeLoad && !looksLikeDebit) {
      // Stable reference from the message text so a retried report cannot
      // create a duplicate SIM load record.
      unsigned long hash = 5381;
      for (unsigned int i = 0; i < text.length(); i++) {
        hash = ((hash << 5) + hash) + (byte)text[i];
      }

      String description = text;
      if (description.length() > 120) description = description.substring(0, 120);

      String payload = String("{\"amount\":") + String(amount, 2)
                     + ",\"carrier\":\"" + escapeJsonText(GSM_CARRIER_NAME) + "\""
                     + ",\"description\":\"" + escapeJsonText(description) + "\""
                     + ",\"source\":\"sms\""
                     + ",\"reference\":\"sms-" + String(hash, HEX) + "\"}";
      postGsmReport("/api/gsm/load", payload);
      return;
    }
  }

  if (containsTextCI(text, "balance") || containsTextCI(text, "bal ") || containsTextCI(text, "remaining")) {
    if (parsePesoAmount(text, amount)) {
      gsmBalance = amount;
      gsmBalanceValid = true;
    }
  }
}

// Reads unread SMS from the modem. Carrier load confirmations are reported to
// Laravel so the Load History fills in automatically.
void processIncomingSms()
{
  if (!gsmReady) return;

  String raw = gsmQuery("AT+CMGL=\"REC UNREAD\"", 3000);
  int cursor = raw.indexOf("+CMGL:");

  while (cursor >= 0) {
    int lineEnd = raw.indexOf('\n', cursor);
    if (lineEnd < 0) break;

    String header = raw.substring(cursor, lineEnd);
    header.trim();

    int firstComma = header.indexOf(',');
    String idxStr = firstComma > 6 ? header.substring(6, firstComma) : "";
    idxStr.trim();
    const int idx = idxStr.toInt();

    const int bodyStart = lineEnd + 1;
    const int next = raw.indexOf("+CMGL:", bodyStart);
    const int okPos = raw.indexOf("OK", bodyStart);

    int bodyEnd;
    if (next >= 0 && (okPos < 0 || next < okPos)) {
      bodyEnd = next;
    } else if (okPos >= 0) {
      bodyEnd = okPos;
    } else {
      bodyEnd = raw.length();
    }

    String text = raw.substring(bodyStart, bodyEnd);
    text.replace("\r", " ");
    text.replace("\n", " ");
    text.trim();

    if (text.length() > 0) {
      processSmsText(text);
    }

    if (idx > 0) {
      const String deleteCommand = String("AT+CMGD=") + String(idx);
      gsmCommand(deleteCommand.c_str(), "OK", 1000);
    }

    cursor = next;
  }
}

bool queryGsmBalance()
{
  if (!gsmReady || !GSM_BALANCE_QUERY_ENABLED) return false;

  while (Serial1.available()) Serial1.read();
  Serial1.print("AT+CUSD=1,\"");
  Serial1.print(GSM_BALANCE_USSD);
  Serial1.println("\",15");

  String buf = "";
  const unsigned long start = millis();

  while (millis() - start < 8000) {
    while (Serial1.available()) {
      buf += (char)Serial1.read();
    }

    const int pos = buf.indexOf("+CUSD:");
    if (pos >= 0 && buf.indexOf('\n', pos) >= 0) break;
  }

  const int pos = buf.indexOf("+CUSD:");
  if (pos < 6) return false;

  const int q1 = buf.indexOf('"', pos);
  const int q2 = q1 >= 0 ? buf.indexOf('"', q1 + 1) : -1;
  if (q1 < 0 || q2 < 0) return false;

  String text = buf.substring(q1 + 1, q2);
  float amount = 0;

  if (!parsePesoAmount(text, amount)) return false;

  gsmBalance = amount;
  gsmBalanceValid = true;
  return true;
}

void reportGsmStatus()
{
  const bool modemReady = gsmReady;
  String simStatus = "";
  int signal = -1;
  String carrier = GSM_CARRIER_NAME;

  if (gsmReady) {
    String cpin = gsmQuery("AT+CPIN?", 1500);
    const int cp = cpin.indexOf("+CPIN:");
    if (cp >= 0) {
      String rest = cpin.substring(cp + 6);
      int cut = rest.indexOf('\r');
      if (cut < 0) cut = rest.indexOf('\n');
      if (cut >= 0) rest = rest.substring(0, cut);
      rest.trim();
      if (rest.length() > 0) simStatus = rest;
    } else if (cpin.indexOf("ERROR") >= 0) {
      simStatus = "NOT READY";
    }

    String csq = gsmQuery("AT+CSQ", 1500);
    const int cq = csq.indexOf("+CSQ:");
    if (cq >= 0) {
      String rest = csq.substring(cq + 5);
      rest.trim();
      const int comma = rest.indexOf(',');
      if (comma > 0) signal = rest.substring(0, comma).toInt();
    }

    String cops = gsmQuery("AT+COPS?", 1500);
    const int q1 = cops.indexOf('"');
    if (q1 >= 0) {
      const int q2 = cops.indexOf('"', q1 + 1);
      if (q2 > q1) {
        String op = cops.substring(q1 + 1, q2);
        op.trim();
        if (op.length() > 0) carrier = op;
      }
    }
  }

  const String signalValue = (signal >= 0 && signal <= 31) ? String(signal) : String(99);

  String payload = String("{\"modem_ready\":") + (modemReady ? "true" : "false")
                 + ",\"sim_status\":\"" + escapeJsonText(simStatus) + "\""
                 + ",\"signal\":" + signalValue
                 + ",\"carrier\":\"" + escapeJsonText(carrier) + "\"";
  if (gsmBalanceValid) {
    payload += ",\"balance\":" + String(gsmBalance, 2);
  }
  payload += "}";

  postGsmReport("/api/gsm/status", payload);
}

void pollGsmOutbox()
{
  if (USE_SERIAL_ONLY) {
    // The PC bridge answers by writing SENDSMS:<logId>|<to>|<message> lines.
    Serial.println("GSMPOLL");
    Serial.flush();
    return;
  }

  String body;
  if (!sendApiRequest("GET", "/api/gsm/outbox", "", body)) return;

  const int messagesPos = body.indexOf("\"messages\"");
  if (messagesPos < 0) return;

  int cursor = body.indexOf('[', messagesPos);
  if (cursor < 0) return;

  while (true) {
    const int start = body.indexOf('{', cursor);
    if (start < 0) break;

    int depth = 0;
    bool inString = false;
    int end = -1;
    for (int i = start; i < (int)body.length(); i++) {
      const char c = body[i];
      if (c == '"' && (i == 0 || body[i - 1] != '\\')) {
        inString = !inString;
      } else if (!inString) {
        if (c == '{') depth++;
        else if (c == '}') {
          depth--;
          if (depth == 0) {
            end = i;
            break;
          }
        }
      }
    }
    if (end < 0) break;

    String obj = body.substring(start, end + 1);
    String to = "";
    String message = "";
    long logId = 0;
    jsonString(obj, "to", to);
    if (to.length() == 0) jsonString(obj, "phone", to);
    const bool hasMessage = jsonString(obj, "message", message);
    jsonInt(obj, "log_id", logId);

    if (to.length() > 0 && hasMessage) {
      const bool ok = sendSms(to, message);
      reportSmsStatus(logId, ok);
    }

    cursor = end + 1;
  }
}

void processBridgeLine(const String &line)
{
  if (line.startsWith("SENDSMS:")) {
    String payload = line.substring(8);
    const int first = payload.indexOf('|');
    const int second = first >= 0 ? payload.indexOf('|', first + 1) : -1;

    if (first > 0 && second > first) {
      const long logId = payload.substring(0, first).toInt();
      const String to = payload.substring(first + 1, second);
      const String message = payload.substring(second + 1);
      const bool ok = sendSms(to, message);
      reportSmsStatus(logId, ok);
    }
  }
}

void handleSerialInput()
{
  while (Serial.available()) {
    const char c = (char)Serial.read();
    if (c == '\r') continue;

    if (c == '\n') {
      gsmLineBuffer.trim();
      if (gsmLineBuffer.length() > 0) {
        processBridgeLine(gsmLineBuffer);
      }
      gsmLineBuffer = "";
    } else if (gsmLineBuffer.length() < 600) {
      gsmLineBuffer += c;
    }
  }
}

void runGsmBackground()
{
  handleSerialInput();

  const unsigned long nowMs = millis();

  if (nowMs - lastGsmStatusMs >= GSM_STATUS_INTERVAL_MS) {
    lastGsmStatusMs = nowMs;

    if (GSM_BALANCE_QUERY_ENABLED && (lastGsmBalanceMs == 0 || nowMs - lastGsmBalanceMs >= GSM_BALANCE_INTERVAL_MS)) {
      lastGsmBalanceMs = nowMs;
      queryGsmBalance();
    }

    reportGsmStatus();
    processIncomingSms();
  }

  if (nowMs - lastGsmOutboxMs >= GSM_OUTBOX_INTERVAL_MS) {
    lastGsmOutboxMs = nowMs;
    pollGsmOutbox();
  }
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

  // Run the first GSM background pass right away (health, loads, outbox).
  lastGsmStatusMs = millis() - GSM_STATUS_INTERVAL_MS;
  lastGsmOutboxMs = millis() - GSM_OUTBOX_INTERVAL_MS;
  lastGsmBalanceMs = millis() - GSM_BALANCE_INTERVAL_MS;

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
  runGsmBackground();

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
    long smsLogId = 0;
    const bool hasNumber = jsonString(smsObj, "phone", to) || jsonString(smsObj, "to", to);
    jsonInt(smsObj, "log_id", smsLogId);

    if (hasNumber && jsonString(smsObj, "message", message)) {
      const bool ok = sendSms(to, message);
      reportSmsStatus(smsLogId, ok);
    } else {
      logStep("SMS object missing number or message");
    }
  }
}