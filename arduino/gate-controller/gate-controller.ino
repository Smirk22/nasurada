/*
 * IETI SEVS gate controller - Arduino UNO R4 WiFi (ETHERNET + Wi-Fi BACKUP)
 *
 * Per tap: read UID -> POST to Laravel /api/rfid-scan -> beep if Laravel says
 * beep=true -> send SMS via A7670C if an "sms" object is returned.
 *
 * Network: Ethernet (W5500) is used first. If the cable is unplugged, or the
 * send over Ethernet fails, the sketch sends over Wi-Fi instead. Set
 * USE_WIFI_BACKUP to false to turn the Wi-Fi backup off.
 *
 * Laravel request:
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
// Network settings
// ---------------------------------------------------------------------------
// IP of the PC running Laravel. Check it with "ipconfig" on that PC and make
// sure it matches APP_URL in .env. This is NOT the Arduino's own address.
// The Laravel PC is on Wi-Fi 192.168.100.2 (same subnet as the Arduino).
const char *SERVER_HOST = "192.168.100.2";
// Only change this if the Laravel PC's Wi-Fi adapter has a different IP.
const char *SERVER_HOST_WIFI = "192.168.100.2";
const uint16_t SERVER_PORT = 8000;
const char *SERVER_PATH = "/api/rfid-scan";

// Wi-Fi backup (2.4 GHz networks only)
constexpr bool USE_WIFI_BACKUP = true;
const char *WIFI_SSID = "HUAWEI-2.4G-d8UN";
const char *WIFI_PASS = "ntKmj8Vj";
constexpr unsigned long WIFI_RETRY_MS = 60000;  // try to reconnect at most once a minute

constexpr unsigned long GSM_BAUD = 115200;

// ---------------------------------------------------------------------------
// Pins
// ---------------------------------------------------------------------------
constexpr uint8_t ETH_CS_PIN = 10;
constexpr uint8_t ETH_RST_PIN = 8;
constexpr uint8_t RFID_SS_PIN = 9;
constexpr uint8_t RFID_RST_PIN = 7;
constexpr uint8_t BUZZER_PIN = 6;
constexpr bool BUZZER_ACTIVE_HIGH = true;

// Ethernet identity. This is the Arduino's own LAN address, not the Laravel
// server. Set ETH_USE_DHCP to true if the router should assign it instead.
constexpr bool ETH_USE_DHCP = false;
byte ethMac[] = { 0xDE, 0xAD, 0xBE, 0xEF, 0xFE, 0xED };
IPAddress ethFixedIp(192, 168, 100, 71);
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
  pinMode(ETH_CS_PIN, OUTPUT);
  pinMode(RFID_SS_PIN, OUTPUT);
  digitalWrite(ETH_CS_PIN, HIGH);
  digitalWrite(RFID_SS_PIN, HIGH);
}

// ---------------------------------------------------------------------------
// Tiny JSON helpers (enough for the Laravel response, no library needed)
// ---------------------------------------------------------------------------
bool jsonBool(const String &json, const char *key, bool &out)
{
  const String needle = String("\"") + key + "\"";
  int pos = json.indexOf(needle);
  if (pos < 0) return false;

  pos = json.indexOf(':', pos + needle.length());
  if (pos < 0) return false;

  pos++;
  while (pos < (int)json.length() && json[pos] == ' ') pos++;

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
  while (pos < (int)json.length() && json[pos] == ' ') pos++;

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
        default: c = escaped; break;
      }
    }
    out += c;
  }
  return false;
}

bool jsonObjectExists(const String &json, const char *key)
{
  const String needle = String("\"") + key + "\"";
  int pos = json.indexOf(needle);
  if (pos < 0) return false;

  pos = json.indexOf(':', pos + needle.length());
  if (pos < 0) return false;

  pos++;
  while (pos < (int)json.length() && json[pos] == ' ') pos++;

  return pos < (int)json.length() && json[pos] == '{';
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
  // Hardware reset the W5500
  pinMode(ETH_RST_PIN, OUTPUT);
  digitalWrite(ETH_RST_PIN, LOW);
  delay(50);
  digitalWrite(ETH_RST_PIN, HIGH);
  delay(300);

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

// True when the W5500 was found and a cable is plugged in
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

// Connects when needed, but never retries more than once per WIFI_RETRY_MS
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
// HTTP
// ---------------------------------------------------------------------------
// POSTs the payload over the given connection (Ethernet or Wi-Fi).
// Returns true and fills body with the JSON response.
bool postVia(Client &c, const IPAddress &ip, const char *hostHeader, const String &payload, String &body)
{
  body = "";

  if (!c.connect(ip, SERVER_PORT)) {
    logStep("HTTP: connect failed");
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
      if (raw.length() > 1500) break;  // protect RAM
    }
    if (raw.length() > 1500) break;
  }
  c.stop();

  if (raw.length() == 0) {
    logStep("HTTP: no response (timeout)");
    return false;
  }

  // Works with both Content-Length and chunked replies: take outermost {...}
  const int first = raw.indexOf('{');
  const int last = raw.lastIndexOf('}');
  if (first < 0 || last <= first) {
    logValue("HTTP: no JSON in response: ", raw.substring(0, 80));
    return false;
  }

  body = raw.substring(first, last + 1);
  return true;
}

// Ethernet first, Wi-Fi as the backup. Returns true when Laravel answered.
bool postScan(const String &uid, String &body)
{
  body = "";

  // scan_id makes a retry idempotent, so one tap cannot toggle time-in/time-out
  // twice. sms_channel=gsm tells Laravel to return the SMS text for the A7670C
  // instead of calling its own UniSMS API.
  const String scanId = String(millis()) + "-" + String(random(0, 0xFFFFFF), HEX);
  const String payload = String("{\"uid\":\"") + uid
                         + "\",\"sms_channel\":\"gsm\",\"scan_id\":\"" + scanId + "\"}";

  if (ethernetUsable()) {
    Ethernet.maintain();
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

void startGsm()
{
  Serial1.begin(GSM_BAUD);
  delay(500);

  for (int i = 0; i < 5 && !gsmReady; i++) {
    gsmReady = gsmCommand("AT", "OK", 1000);
  }

  if (gsmReady) {
    gsmCommand("ATE0", "OK", 1000);
    gsmCommand("AT+CMGF=1", "OK", 1000);  // text mode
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
  Serial1.write(26);  // Ctrl+Z

  const bool ok = gsmWaitFor("+CMGS:", 30000);
  logStep(ok ? "SMS sent" : "SMS failed");
  return ok;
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

  setSpiChipSelectsIdle();

  pinMode(BUZZER_PIN, OUTPUT);
  setBuzzer(false);

  if (!serverIpEth.fromString(SERVER_HOST)) {
    logStep("ERROR: SERVER_HOST is not a valid IP address");
  }
  if (!serverIpWifi.fromString(SERVER_HOST_WIFI)) {
    logStep("ERROR: SERVER_HOST_WIFI is not a valid IP address");
  }

  SPI.begin();
  startEthernet();
  setSpiChipSelectsIdle();

  rfid.PCD_Init();
  delay(50);
  logStep("RFID reader ready");

  // Wi-Fi at start-up only when there is no wired link
  if (USE_WIFI_BACKUP && !ethernetUsable()) {
    wifiTried = true;
    lastWifiTryMs = millis();
    connectWifi();
  }

  startGsm();

  logValue("Laravel server: ", String(SERVER_HOST) + ":" + SERVER_PORT);
  logStep("Ready - tap a card");
}

void loop()
{
  setSpiChipSelectsIdle();

  if (!rfid.PICC_IsNewCardPresent() || !rfid.PICC_ReadCardSerial()) {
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

  // Ignore the same card being read repeatedly while held on the reader
  if (uid == lastUid && millis() - lastScanMs < SAME_CARD_COOLDOWN_MS) {
    return;
  }
  lastUid = uid;
  lastScanMs = millis();

  logValue("Card UID: ", uid);

  String body;
  if (!postScan(uid, body)) {
    beepInvalidScan();  // server unreachable: signal a problem
    return;
  }

  logValue("Response: ", body);

  bool beep = false;
  jsonBool(body, "beep", beep);
  if (beep) {
    beepInvalidScan();
  }

  if (jsonObjectExists(body, "sms")) {
    String to, message;

    // Laravel sends "phone"; accept "to" too so older/newer payloads both work.
    const bool hasNumber = jsonString(body, "phone", to) || jsonString(body, "to", to);

    if (hasNumber && jsonString(body, "message", message)) {
      sendSms(to, message);
    } else {
      logStep("SMS object missing number or message");
    }
  }
}
