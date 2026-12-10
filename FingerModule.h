#pragma once
#include <Adafruit_Fingerprint.h>
#include "Config.h"
#include "HardwareIO.h"
#include "LocalStorage.h"

namespace FingerModule {
  inline Adafruit_Fingerprint finger(&Serial1);
  inline bool sensorReady    = false;
  inline uint32_t lastPollMs = 0;

  static constexpr size_t MAX_TPL_BYTES = 2048;
  inline uint8_t syncTplBuffer[MAX_TPL_BYTES];
  inline size_t syncReceivedBytes = 0;

  inline void setLedIdleBlue() {
    if (sensorReady) {
      finger.LEDcontrol(FINGERPRINT_LED_BREATHING, 100, FINGERPRINT_LED_BLUE, 0);
    }
  }

  inline void setLedRegisteringPurple() {
    if (sensorReady) {
      finger.LEDcontrol(FINGERPRINT_LED_FLASHING, 40, FINGERPRINT_LED_PURPLE, 0);
    }
  }

  inline void setLedSyncCyan() {
    if (sensorReady) {
      finger.LEDcontrol(FINGERPRINT_LED_FLASHING, 60, FINGERPRINT_LED_BLUE, 0);
    }
  }

  inline void blinkLedDeniedRed() {
    if (sensorReady) {
      finger.LEDcontrol(FINGERPRINT_LED_FLASHING, 25, FINGERPRINT_LED_RED, 3);
      delay(600);
      setLedIdleBlue();
    }
  }

  inline bool init() {
    Serial1.setTX(FP_TX_PIN);
    Serial1.setRX(FP_RX_PIN);
    Serial1.setFIFOSize(2048);
    Serial1.begin(FP_BAUD);
    finger.begin(FP_BAUD);
    delay(5);

    sensorReady = finger.verifyPassword();
    if (sensorReady) {
      finger.setSecurityLevel(2);
      setLedIdleBlue();
    }
    return sensorReady;
  }

  inline String bytesToHex(const uint8_t* buf, size_t len) {
    String out = "";
    out.reserve(len * 2);
    const char hexChars[] = "0123456789ABCDEF";
    for (size_t i = 0; i < len; i++) {
      out += hexChars[(buf[i] >> 4) & 0x0F];
      out += hexChars[buf[i] & 0x0F];
    }
    return out;
  }

  inline size_t hexToBytes(const String& hex, uint8_t* outBuf, size_t maxLen) {
    size_t len = hex.length() / 2;
    if (len > maxLen) len = maxLen;
    for (size_t i = 0; i < len; i++) {
      char hi = hex[i * 2];
      char lo = hex[i * 2 + 1];
      uint8_t bHi = (hi >= '0' && hi <= '9') ? (hi - '0') : ((hi & ~0x20) - 'A' + 10);
      uint8_t bLo = (lo >= '0' && lo <= '9') ? (lo - '0') : ((lo & ~0x20) - 'A' + 10);
      outBuf[i] = (bHi << 4) | bLo;
    }
    return len;
  }

  inline uint32_t calcCrc32(const uint8_t* data, size_t len) {
    uint32_t crc = 0xFFFFFFFF;
    for (size_t i = 0; i < len; i++) {
      crc ^= data[i];
      for (int j = 0; j < 8; j++) {
        crc = (crc >> 1) ^ (0xEDB88320 & (-(crc & 1)));
      }
    }
    return ~crc;
  }

  // Verifikasi cepat apakah slotId benar-benar terisi template di flash R503 (~5 ms)
  inline bool isSlotPopulated(int slotId) {
    if (!sensorReady || slotId < 1) return false;
    return (finger.loadModel(slotId) == FINGERPRINT_OK);
  }

  // Ambil seluruh paket template R503 secara dinamis sampai PID 0x08 (End Packet)
  inline size_t downloadTemplateRaw(int slotId, uint8_t* outBuf, size_t maxBufSize) {
    if (!sensorReady || slotId < 1) return 0;
    if (finger.loadModel(slotId) != FINGERPRINT_OK) return 0;

    while (Serial1.available()) Serial1.read();
    if (finger.getModel() != FINGERPRINT_OK) return 0;

    size_t totalBytes = 0;
    bool gotEndPacket = false;
    uint32_t tStart = millis();

    while (millis() - tStart < 1500 && !gotEndPacket) {
      if (Serial1.available() < 9) {
        delay(1);
        continue;
      }
      if (Serial1.peek() != 0xEF) {
        Serial1.read();
        continue;
      }

      uint8_t hdr[9];
      Serial1.readBytes(hdr, 9);
      if (hdr[0] != 0xEF || hdr[1] != 0x01) continue;

      uint8_t pid = hdr[6];
      uint16_t pkgLen = ((uint16_t)hdr[7] << 8) | hdr[8];

      uint32_t tWait = millis();
      while (Serial1.available() < pkgLen && (millis() - tWait < 300)) {
        delay(1);
      }
      if (Serial1.available() < pkgLen) break;

      if ((pid == 0x02 || pid == 0x08) && pkgLen >= 3) {
        uint16_t dataLen = pkgLen - 2;
        if (totalBytes + dataLen <= maxBufSize) {
          Serial1.readBytes(&outBuf[totalBytes], dataLen);
          totalBytes += dataLen;
        } else {
          for (uint16_t k = 0; k < dataLen; k++) Serial1.read();
        }
        Serial1.read();
        Serial1.read();

        if (pid == 0x08) {
          gotEndPacket = true;
        }
      } else {
        for (uint16_t rem = 0; rem < pkgLen; rem++) {
          Serial1.read();
        }
      }
    }

    if (!gotEndPacket) return 0;
    return totalBytes;
  }

  // Tulis seluruh byte template ke CharBuffer1 lalu storeModel ke flash R503
  inline bool uploadTemplateBytes(int slotId, const uint8_t* tplData, size_t totalBytes) {
    if (!sensorReady || totalBytes == 0 || (totalBytes % 128) != 0) {
      sendMsg("RP2350:DBG=INVALID_TPL_LEN,BYTES=" + String(totalBytes));
      return false;
    }

    uint8_t cmdDownChar[13] = {
      0xEF, 0x01, 0xFF, 0xFF, 0xFF, 0xFF,
      0x01, 0x00, 0x04, 0x09, 0x01, 0x00, 0x0F
    };
    while (Serial1.available()) Serial1.read();
    Serial1.write(cmdDownChar, 13);
    Serial1.flush();

    uint8_t ack[12];
    size_t r = 0;
    uint32_t t0 = millis();
    while (millis() - t0 < 500 && r < 12) {
      if (Serial1.available()) ack[r++] = (uint8_t)Serial1.read();
    }
    if (r < 12 || ack[9] != 0x00) {
      sendMsg("RP2350:DBG=DOWNCHAR_CMD_FAIL");
      return false;
    }

    size_t numPackets = totalBytes / 128;
    for (size_t pkt = 0; pkt < numPackets; pkt++) {
      uint8_t pid = (pkt == (numPackets - 1)) ? 0x08 : 0x02;
      uint16_t pkgLen = 128 + 2;
      uint16_t sum = pid + (pkgLen >> 8) + (pkgLen & 0xFF);

      uint8_t hdr[9] = {
        0xEF, 0x01, 0xFF, 0xFF, 0xFF, 0xFF,
        pid, (uint8_t)(pkgLen >> 8), (uint8_t)(pkgLen & 0xFF)
      };
      Serial1.write(hdr, 9);

      for (size_t i = 0; i < 128; i++) {
        uint8_t b = tplData[pkt * 128 + i];
        sum += b;
        Serial1.write(b);
      }
      Serial1.write((uint8_t)(sum >> 8));
      Serial1.write((uint8_t)(sum & 0xFF));
      Serial1.flush();
      delay(2);
    }

    delay(15);
    while (Serial1.available()) Serial1.read();

    uint8_t storeRes = finger.storeModel(slotId);
    if (storeRes != FINGERPRINT_OK) {
      sendMsg("RP2350:DBG=STORE_MODEL_FAIL,CODE=" + String(storeRes) + ",BYTES=" + String(totalBytes));
      return false;
    }
    return true;
  }

  inline void resetSyncBuffer() {
    memset(syncTplBuffer, 0, sizeof(syncTplBuffer));
    syncReceivedBytes = 0;
  }

  inline bool stageTemplateChunk(int chunkIdx, size_t chunkUnitBytes, const String& hexPart) {
    size_t byteLen = hexPart.length() / 2;
    size_t offset = (size_t)chunkIdx * chunkUnitBytes;
    if (chunkIdx < 0 || byteLen == 0 || (offset + byteLen) > MAX_TPL_BYTES) return false;
    if (hexToBytes(hexPart, &syncTplBuffer[offset], byteLen) != byteLen) return false;
    if (offset + byteLen > syncReceivedBytes) {
      syncReceivedBytes = offset + byteLen;
    }
    return true;
  }

  inline bool commitStagedTemplate(int slotId, uint32_t* outCrc32) {
    size_t len = syncReceivedBytes;
    if (outCrc32) {
      *outCrc32 = (len > 0) ? calcCrc32(syncTplBuffer, len) : 0;
    }
    bool ok = uploadTemplateBytes(slotId, syncTplBuffer, len);
    resetSyncBuffer();
    return ok;
  }

  inline void enroll(int empId, int slotId) {
    if (!sensorReady) {
      sendMsg("RP2350:REG_FINGER=ERR,MSG=SENSOR_NOT_READY");
      return;
    }
    if (slotId < 1 || slotId > MAX_USERS) {
      sendMsg("RP2350:REG_FINGER=ERR,MSG=INVALID_SLOT");
      HardwareIO::beepDenied();
      return;
    }

    int idx = LocalStorage::findOrCreateUserIndex(empId);
    if (idx < 0) {
      sendMsg("RP2350:REG_FINGER=ERR,MSG=DB_FULL_200");
      HardwareIO::beepDenied();
      return;
    }

    sendMsg("RP2350:REG_FINGER=STEP1_PLACE_FINGER");
    setLedRegisteringPurple();

    uint32_t tStart = millis();
    int p = -1;
    while (millis() - tStart < 15000) {
      p = finger.getImage();
      if (p == FINGERPRINT_OK) break;
      delay(50);
    }
    if (p != FINGERPRINT_OK || finger.image2Tz(1) != FINGERPRINT_OK) {
      sendMsg("RP2350:REG_FINGER=ERR,MSG=STEP1_FAIL");
      HardwareIO::beepDenied();
      setLedIdleBlue();
      return;
    }

    HardwareIO::beepStep();
    sendMsg("RP2350:REG_FINGER=STEP2_REMOVE_FINGER");
    delay(800);
    tStart = millis();
    while (millis() - tStart < 8000) {
      if (finger.getImage() == FINGERPRINT_NOFINGER) break;
      delay(50);
    }

    sendMsg("RP2350:REG_FINGER=STEP3_PLACE_SAME_FINGER");
    tStart = millis();
    p = -1;
    while (millis() - tStart < 15000) {
      p = finger.getImage();
      if (p == FINGERPRINT_OK) break;
      delay(50);
    }
    if (p != FINGERPRINT_OK) {
      sendMsg("RP2350:REG_FINGER=ERR,MSG=STEP3_FAIL");
      HardwareIO::beepDenied();
      setLedIdleBlue();
      return;
    }

    HardwareIO::beepStep();

    if (finger.image2Tz(2) != FINGERPRINT_OK) {
      sendMsg("RP2350:REG_FINGER=ERR,MSG=STEP3_CONVERT_FAIL");
      HardwareIO::beepDenied();
      setLedIdleBlue();
      return;
    }

    if (finger.createModel() != FINGERPRINT_OK || finger.storeModel(slotId) != FINGERPRINT_OK) {
      sendMsg("RP2350:REG_FINGER=ERR,MSG=MISMATCH_OR_STORE_FAIL");
      HardwareIO::beepDenied();
      setLedIdleBlue();
      return;
    }

    uint8_t rawTpl[MAX_TPL_BYTES];
    size_t tplLen = downloadTemplateRaw(slotId, rawTpl, MAX_TPL_BYTES);
    if (tplLen < 512) {
      sendMsg("RP2350:REG_FINGER=ERR,MSG=DOWNLOAD_TPL_FAIL,LEN=" + String(tplLen));
      HardwareIO::beepDenied();
      setLedIdleBlue();
      return;
    }

    String tplHex = bytesToHex(rawTpl, tplLen);
    uint32_t crcVal = calcCrc32(rawTpl, tplLen);

    LocalStorage::clearDuplicateSlot(slotId, empId);
    LocalStorage::userDb[idx].finger_slot = slotId;
    LocalStorage::userDb[idx].tpl_crc     = crcVal;
    LocalStorage::saveToFlash();

    HardwareIO::beepRegSuccess();
    setLedIdleBlue();
    sendMsg("RP2350:REG_FINGER=OK,EMP_ID=" + String(empId) + ",SLOT=" + String(slotId) + ",TPL=" + tplHex);
  }

  inline void deleteSlot(int slotId) {
    if (sensorReady && slotId > 0) {
      finger.deleteModel(slotId);
    }
  }

  inline void clearAll() {
    if (sensorReady) {
      finger.emptyDatabase();
    }
  }

  inline void poll() {
    if (!sensorReady || (millis() - lastPollMs < 150)) return;
    lastPollMs = millis();

    if (finger.getImage() != FINGERPRINT_OK) return;
    if (finger.image2Tz() != FINGERPRINT_OK) return;

    if (finger.fingerSearch() == FINGERPRINT_OK) {
      int slot  = finger.fingerID;
      int empId = LocalStorage::findEmpByFingerSlot(slot);
      if (empId > 0) {
        finger.LEDcontrol(FINGERPRINT_LED_ON, 0, FINGERPRINT_LED_BLUE, 0);
        HardwareIO::beepGranted();
        HardwareIO::triggerUnlockDoor("FINGER");
        sendMsg("RP2350:ACCESS=GRANTED,METHOD=FINGER,EMP_ID=" + String(empId) + ",SLOT=" + String(slot));
        delay(800);
        setLedIdleBlue();
      } else {
        HardwareIO::beepDenied();
        sendMsg("RP2350:ACCESS=DENIED,METHOD=FINGER,REASON=UNMAPPED_SLOT,SLOT=" + String(slot));
        blinkLedDeniedRed();
      }
    } else {
      HardwareIO::beepDenied();
      sendMsg("RP2350:ACCESS=DENIED,METHOD=FINGER,REASON=NOT_FOUND");
      blinkLedDeniedRed();
    }
  }
}
