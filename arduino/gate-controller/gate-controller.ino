#include <SPI.h>
#include <Ethernet.h>
#include <MFRC522.h>

// --- Pin Definitions ---
#define ETH_CS_PIN      10
#define ETH_RST_PIN     9   // W5500 RST -> D9
#define RFID_SS_PIN     8   // RC522 SDA (SS) -> D8
#define RFID_RST_PIN    7   // RC522 RST -> D7
#define BUZZER_PIN      6
#define GSM_RX_PIN      0   // Connects to A7670C TX (Serial1 RX)
#define GSM_TX_PIN      1   // Connects to A7670C RX (Serial1 TX)

const bool BUZZER_ACTIVE_LOW = false;
const bool RUN_RFID_SELF_TEST = true;
const long GSM_BAUD = 115200; // Lower to 9600 or 57600 if needed

byte mac[] = { 0xDE, 0xAD, 0xBE, 0xEF, 0xFE, 0xED };
MFRC522 mfrc522(RFID_SS_PIN, RFID_RST_PIN);

void setBuzzer(bool on) {
  uint8_t state = on ? (BUZZER_ACTIVE_LOW ? LOW : HIGH)
                     : (BUZZER_ACTIVE_LOW ? HIGH : LOW);
  digitalWrite(BUZZER_PIN, state);
}

void prepareSpiPinsAndResetW5500() {
  pinMode(ETH_CS_PIN, OUTPUT);
  pinMode(RFID_SS_PIN, OUTPUT);
  pinMode(ETH_RST_PIN, OUTPUT);

  digitalWrite(ETH_CS_PIN, HIGH);
  digitalWrite(RFID_SS_PIN, HIGH);

  digitalWrite(ETH_RST_PIN, LOW);
  delay(50);
  digitalWrite(ETH_RST_PIN, HIGH);
  delay(200);
}

String sendAT(const __FlashStringHelper* cmd, unsigned long timeoutMs = 1500) {
  while (Serial1.available()) Serial1.read();
  Serial1.println(cmd);

  unsigned long start = millis();
  String resp;
  while (millis() - start < timeoutMs) {
    while (Serial1.available()) {
      resp += (char)Serial1.read();
    }
  }
  return resp;
}

bool checkEthernet() {
  Serial.println(F("\n[1/4] Checking Ethernet Module..."));
  digitalWrite(RFID_SS_PIN, HIGH);
  Ethernet.init(ETH_CS_PIN);

  EthernetHardwareStatus hw = Ethernet.hardwareStatus();
  if (hw == EthernetNoHardware) {
    Serial.println(F("  FAIL: No Ethernet hardware detected on SPI bus."));
    return false;
  }

  Serial.print(F("  PASS: Detected controller -> "));
  switch (hw) {
    case EthernetW5100: Serial.println(F("W5100")); break;
    case EthernetW5200: Serial.println(F("W5200")); break;
    case EthernetW5500: Serial.println(F("W5500")); break;
    default:            Serial.println(F("Unknown Wiznet chip")); break;
  }

  EthernetLinkStatus link = Ethernet.linkStatus();
  if (link == LinkON) {
    Serial.println(F("  INFO: Ethernet cable link is UP."));
  } else if (link == LinkOFF) {
    Serial.println(F("  INFO: Ethernet cable link is DOWN."));
  } else {
    Serial.println(F("  INFO: Link status unavailable on this chip."));
  }
  return true;
}

bool checkMFRC522() {
  Serial.println(F("\n[2/4] Checking MFRC522 Reader..."));
  digitalWrite(ETH_CS_PIN, HIGH);
  mfrc522.PCD_Init();
  delay(50);

  byte ver = mfrc522.PCD_ReadRegister(mfrc522.VersionReg);
  Serial.print(F("  VersionReg: 0x"));
  if (ver < 0x10) Serial.print('0');
  Serial.println(ver, HEX);

  if (ver == 0x00 || ver == 0xFF) {
    Serial.println(F("  FAIL: MFRC522 not responding over SPI."));
    return false;
  }

  Serial.println(F("  PASS: MFRC522 responded over SPI."));
  if (RUN_RFID_SELF_TEST) {
    bool ok = mfrc522.PCD_PerformSelfTest();
    mfrc522.PCD_Init();
    Serial.println(ok ? F("  Self-test: OK") : F("  Self-test: FAILED/UNKNOWN"));
  }
  return true;
}

void checkBuzzerDriver() {
  Serial.println(F("\n[3/4] Checking Active Alarm Buzzer Driver..."));
  pinMode(BUZZER_PIN, OUTPUT);
  setBuzzer(false);
  delay(100);

  for (int i = 0; i < 2; i++) {
    setBuzzer(true);
    delay(150);
    setBuzzer(false);
    delay(150);
  }
  Serial.println(F("  DONE: Pulsed buzzer pin. Confirm audible beep & idle silence."));
}

bool checkA7670C() {
  Serial.println(F("\n[4/4] Checking SIM A7670C GSM/LTE Modem..."));
  Serial1.begin(GSM_BAUD);
  delay(300);

  String atResp = sendAT(F("AT"), 1500);
  if (atResp.indexOf(F("OK")) == -1) {
    Serial.println(F("  FAIL: No 'OK' from A7670C (check power, PWRKEY/boot state, baud rate, TX/RX)."));
    return false;
  }
  Serial.println(F("  PASS: UART responded with OK."));

  String simResp = sendAT(F("AT+CPIN?"), 1500);
  if (simResp.indexOf(F("+CPIN: READY")) != -1) {
    Serial.println(F("  PASS: SIM card status is READY."));
  } else {
    Serial.print(F("  WARN: SIM not READY -> "));
    simResp.trim();
    Serial.println(simResp);
  }

  String csqResp = sendAT(F("AT+CSQ"), 1500);
  csqResp.trim();
  Serial.print(F("  Signal (AT+CSQ): "));
  Serial.println(csqResp);

  return true;
}

void setup() {
  Serial.begin(115200);
  while (!Serial) { ; }

  Serial.println(F("=== Hardware Diagnostic Started ==="));
  prepareSpiPinsAndResetW5500();
  SPI.begin();

  bool ethOk  = checkEthernet();
  bool rfidOk = checkMFRC522();
  checkBuzzerDriver();
  bool gsmOk  = checkA7670C();

  Serial.println(F("\n=== Diagnostic Summary ==="));
  Serial.print(F("Ethernet Module : ")); Serial.println(ethOk  ? F("OK") : F("CHECK WIRING/MODULE"));
  Serial.print(F("MFRC522 Reader  : ")); Serial.println(rfidOk ? F("OK") : F("CHECK WIRING/POWER"));
  Serial.print(F("Buzzer Driver   : ")); Serial.println(F("Pulsed (verify sound & idle silence)"));
  Serial.print(F("SIM A7670C      : ")); Serial.println(gsmOk  ? F("OK") : F("CHECK POWER/UART/BAUD"));
}

void loop() {
}