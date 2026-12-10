#pragma once
#include <SPI.h>
#include <PN532_SPI.h>
#include <PN532.h>
#include "Config.h"
#include "HardwareIO.h"
#include "LocalStorage.h"
#include "FingerModule.h"

namespace RfidModule {
  inline PN532_SPI pn532spi(SPI, RFID_SS_PIN);
  inline PN532 nfc(pn532spi);
  inline bool readerReady    = false;
  inline uint32_t lastPollMs = 0;

  inline String formatUidHex(const uint8_t* uid, uint8_t uidLen) {
    String hexUid = "";
    for (uint8_t i = 0; i < uidLen; i++) {
      if (uid[i] < 0x10) hexUid += "0";
      hexUid += String(uid[i], HEX);
    }
    hexUid.toUpperCase();
    return hexUid;
  }

  inline bool init() {
    SPI.setSCK(RFID_SCK_PIN);
    SPI.setTX(RFID_MOSI_PIN);
    SPI.setRX(RFID_MISO_PIN);
    nfc.begin();

    uint32_t ver = nfc.getFirmwareVersion();
    if (ver) {
      nfc.SAMConfig();
      readerReady = true;
    } else {
      readerReady = false;
    }
    return readerReady;
  }

  inline void enroll(int empId) {
    if (!readerReady) {
      sendMsg("RP2350:REG_RFID=ERR,MSG=READER_NOT_READY");
      return;
    }

    int idx = LocalStorage::findOrCreateUserIndex(empId);
    if (idx < 0) {
      sendMsg("RP2350:REG_RFID=ERR,MSG=DB_FULL_200");
      HardwareIO::beepDenied();
      return;
    }

    FingerModule::setLedRegisteringPurple();
    sendMsg("RP2350:REG_RFID=WAITING_CARD");

    uint32_t tStart = millis();
    uint8_t uid[7] = {0};
    uint8_t uidLen = 0;

    while (millis() - tStart < 15000) {
      if (nfc.readPassiveTargetID(PN532_MIFARE_ISO14443A, uid, &uidLen) && uidLen > 0) {
        String hexUid = formatUidHex(uid, uidLen);

        int existingEmp = LocalStorage::findEmpByRfidUid(hexUid);
        if (existingEmp > 0 && existingEmp != empId) {
          sendMsg("RP2350:REG_RFID=ERR,MSG=CARD_ALREADY_USED,UID=" + hexUid);
          HardwareIO::beepDenied();
          FingerModule::blinkLedDeniedRed();
          return;
        }

        LocalStorage::clearDuplicateRfid(hexUid, empId);
        hexUid.toCharArray(LocalStorage::userDb[idx].rfid_uid, sizeof(LocalStorage::userDb[idx].rfid_uid));
        LocalStorage::saveToFlash();

        HardwareIO::beepRegSuccess();
        FingerModule::setLedIdleBlue();
        sendMsg("RP2350:REG_RFID=OK,EMP_ID=" + String(empId) + ",UID=" + hexUid);
        delay(600);
        return;
      }
      delay(50);
    }

    sendMsg("RP2350:REG_RFID=ERR,MSG=TIMEOUT");
    HardwareIO::beepDenied();
    FingerModule::setLedIdleBlue();
  }

  inline void poll() {
    if (!readerReady || (millis() - lastPollMs < 200)) return;
    lastPollMs = millis();

    uint8_t uid[7] = {0};
    uint8_t uidLen = 0;
    if (nfc.readPassiveTargetID(PN532_MIFARE_ISO14443A, uid, &uidLen) && uidLen > 0) {
      String hexUid = formatUidHex(uid, uidLen);
      int empId = LocalStorage::findEmpByRfidUid(hexUid);
      if (empId > 0) {
        HardwareIO::beepGranted();
        HardwareIO::triggerUnlockDoor("RFID");
        sendMsg("RP2350:ACCESS=GRANTED,METHOD=RFID,EMP_ID=" + String(empId) + ",UID=" + hexUid);
        delay(800);
      } else {
        HardwareIO::beepDenied();
        sendMsg("RP2350:ACCESS=DENIED,METHOD=RFID,UID=" + hexUid);
        FingerModule::blinkLedDeniedRed();
        delay(200);
      }
    }
  }
}
