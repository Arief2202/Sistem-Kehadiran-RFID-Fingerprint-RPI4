#pragma once
#include "Config.h"
#include "HardwareIO.h"
#include "LocalStorage.h"
#include "FingerModule.h"
#include "RfidModule.h"

namespace CommandHandler {
  inline String rs485Buf = "";
  inline String usbBuf   = "";

  inline void init() {
    Serial2.setTX(RS485_TX_PIN);
    Serial2.setRX(RS485_RX_PIN);
    Serial2.setFIFOSize(2048);
    Serial2.begin(RS485_BAUD);
    rs485Buf.reserve(1024);
  }

  inline void execute(const String& cmd) {
    if (cmd == "CMD:PING") {
      sendMsg("RP2350:PONG");
    }
    else if (cmd == "CMD:LIST") {
      LocalStorage::printAllUsers();
    }
    else if (cmd == "CMD:GET_INVENTORY") {
      FingerModule::setLedSyncCyan();
      int count = 0;
      for (int i = 0; i < MAX_USERS; i++) {
        if (LocalStorage::userDb[i].active && LocalStorage::userDb[i].emp_id > 0) {
          int empId  = LocalStorage::userDb[i].emp_id;
          int slotId = LocalStorage::userDb[i].finger_slot;
          String uid = String(LocalStorage::userDb[i].rfid_uid);
          if (uid.length() == 0) uid = "NONE";

          String crcHex = "0";
          if (slotId > 0) {
            // Pastikan slot di R503 masih eksis (tidak kosong), lalu kirim CRC32 asli yang tersimpan
            if (FingerModule::isSlotPopulated(slotId) && LocalStorage::userDb[i].tpl_crc != 0) {
              char buf[12];
              snprintf(buf, sizeof(buf), "%08lX", (unsigned long)LocalStorage::userDb[i].tpl_crc);
              crcHex = String(buf);
            } else {
              // Slot di sensor R503 ternyata kosong -> laporkan SLOT=0 agar diisi ulang dari DB
              slotId = 0;
              crcHex = "0";
            }
          }

          sendMsg("RP2350:INV_ITEM,EMP_ID=" + String(empId) +
                  ",SLOT=" + String(slotId) +
                  ",UID=" + uid +
                  ",CRC=" + crcHex);
          count++;
        }
      }
      sendMsg("RP2350:INV_END,COUNT=" + String(count));
    }
    else if (cmd == "CMD:SYNC_START") {
      FingerModule::setLedSyncCyan();
      FingerModule::resetSyncBuffer();
      FingerModule::clearAll();
      LocalStorage::clearMemory();
      LocalStorage::saveToFlash();
      sendMsg("RP2350:SYNC_READY");
    }
    else if (cmd.startsWith("CMD:DEL_SLOT,")) {
      int slotId = cmd.substring(13).toInt();
      if (slotId > 0) {
        FingerModule::deleteSlot(slotId);
        for (int i = 0; i < MAX_USERS; i++) {
          if (LocalStorage::userDb[i].active && LocalStorage::userDb[i].finger_slot == slotId) {
            LocalStorage::userDb[i].finger_slot = 0;
            LocalStorage::userDb[i].tpl_crc     = 0;
            if (LocalStorage::userDb[i].rfid_uid[0] == '\0') {
              LocalStorage::userDb[i].active = false;
              LocalStorage::userDb[i].emp_id = 0;
            }
          }
        }
      }
      sendMsg("RP2350:DEL_SLOT_OK,SLOT=" + String(slotId));
    }
    else if (cmd.startsWith("CMD:SYNC_USER,")) {
      int c1 = cmd.indexOf(',');
      int c2 = cmd.indexOf(',', c1 + 1);
      if (c1 > 0 && c2 > c1) {
        int empId  = cmd.substring(c1 + 1, c2).toInt();
        String uid = cmd.substring(c2 + 1);
        uid.trim();

        FingerModule::resetSyncBuffer();
        int idx = LocalStorage::findOrCreateUserIndex(empId);
        if (idx >= 0) {
          if (uid != "NONE" && uid.length() > 0) {
            LocalStorage::clearDuplicateRfid(uid, empId);
            uid.toCharArray(LocalStorage::userDb[idx].rfid_uid, sizeof(LocalStorage::userDb[idx].rfid_uid));
          } else {
            LocalStorage::userDb[idx].rfid_uid[0] = '\0';
          }
        }
        sendMsg("RP2350:SYNC_USER_OK,EMP_ID=" + String(empId));
      } else {
        sendMsg("RP2350:SYNC_USER_ERR");
      }
    }
    else if (cmd.startsWith("CMD:SYNC_FP_CHUNK384,")) {
      int c1 = cmd.indexOf(',');
      int c2 = cmd.indexOf(',', c1 + 1);
      if (c1 > 0 && c2 > c1) {
        int chunkIdx   = cmd.substring(c1 + 1, c2).toInt();
        String hexPart = cmd.substring(c2 + 1);
        hexPart.trim();
        bool ok = FingerModule::stageTemplateChunk(chunkIdx, 384, hexPart);
        sendMsg("RP2350:SYNC_CHUNK_OK,IDX=" + String(chunkIdx) + ",OK=" + String(ok ? 1 : 0));
      } else {
        sendMsg("RP2350:SYNC_CHUNK_ERR");
      }
    }
    else if (cmd.startsWith("CMD:SYNC_FP_CHUNK,")) {
      int c1 = cmd.indexOf(',');
      int c2 = cmd.indexOf(',', c1 + 1);
      if (c1 > 0 && c2 > c1) {
        int chunkIdx   = cmd.substring(c1 + 1, c2).toInt();
        String hexPart = cmd.substring(c2 + 1);
        hexPart.trim();
        bool ok = FingerModule::stageTemplateChunk(chunkIdx, 128, hexPart);
        sendMsg("RP2350:SYNC_CHUNK_OK,IDX=" + String(chunkIdx) + ",OK=" + String(ok ? 1 : 0));
      } else {
        sendMsg("RP2350:SYNC_CHUNK_ERR");
      }
    }
    else if (cmd.startsWith("CMD:SYNC_FP_COMMIT,")) {
      int c1 = cmd.indexOf(',');
      int c2 = cmd.indexOf(',', c1 + 1);
      if (c1 > 0 && c2 > c1) {
        int empId  = cmd.substring(c1 + 1, c2).toInt();
        int slotId = cmd.substring(c2 + 1).toInt();
        uint32_t committedCrc = 0;
        bool ok = FingerModule::commitStagedTemplate(slotId, &committedCrc);
        if (ok) {
          int idx = LocalStorage::findOrCreateUserIndex(empId);
          if (idx >= 0) {
            LocalStorage::clearDuplicateSlot(slotId, empId);
            LocalStorage::userDb[idx].finger_slot = slotId;
            LocalStorage::userDb[idx].tpl_crc     = committedCrc;
          }
        }
        sendMsg("RP2350:SYNC_COMMIT_OK,EMP_ID=" + String(empId) + ",FP_SYNC=" + String(ok ? 1 : 0));
      } else {
        sendMsg("RP2350:SYNC_COMMIT_ERR");
      }
    }
    else if (cmd == "CMD:SYNC_END") {
      LocalStorage::saveToFlash();
      FingerModule::setLedIdleBlue();
      HardwareIO::beepBoot();
      sendMsg("RP2350:SYNC_DONE");
    }
    else if (cmd.startsWith("CMD:REG_FINGER,")) {
      int c1 = cmd.indexOf(',');
      int c2 = cmd.indexOf(',', c1 + 1);
      if (c1 > 0 && c2 > c1) {
        int empId  = cmd.substring(c1 + 1, c2).toInt();
        int slotId = cmd.substring(c2 + 1).toInt();
        FingerModule::enroll(empId, slotId);
      } else {
        sendMsg("RP2350:ERR=FORMAT_CMD:REG_FINGER,<EMP_ID>,<SLOT_ID>");
      }
    }
    else if (cmd.startsWith("CMD:REG_RFID,")) {
      int c1 = cmd.indexOf(',');
      if (c1 > 0) {
        int empId = cmd.substring(c1 + 1).toInt();
        RfidModule::enroll(empId);
      } else {
        sendMsg("RP2350:ERR=FORMAT_CMD:REG_RFID,<EMP_ID>");
      }
    }
    else if (cmd.startsWith("CMD:DEL_FINGER,")) {
      int empId = cmd.substring(15).toInt();
      for (int i = 0; i < MAX_USERS; i++) {
        if (LocalStorage::userDb[i].active && LocalStorage::userDb[i].emp_id == empId) {
          if (LocalStorage::userDb[i].finger_slot > 0) {
            FingerModule::deleteSlot(LocalStorage::userDb[i].finger_slot);
            LocalStorage::userDb[i].finger_slot = 0;
            LocalStorage::userDb[i].tpl_crc     = 0;
          }
          if (LocalStorage::userDb[i].rfid_uid[0] == '\0') {
            LocalStorage::userDb[i].active = false;
            LocalStorage::userDb[i].emp_id = 0;
          }
        }
      }
      LocalStorage::saveToFlash();
      sendMsg("RP2350:DEL_FINGER=OK,EMP_ID=" + String(empId));
    }
    else if (cmd.startsWith("CMD:DEL_RFID,")) {
      int empId = cmd.substring(13).toInt();
      for (int i = 0; i < MAX_USERS; i++) {
        if (LocalStorage::userDb[i].active && LocalStorage::userDb[i].emp_id == empId) {
          LocalStorage::userDb[i].rfid_uid[0] = '\0';
          if (LocalStorage::userDb[i].finger_slot == 0) {
            LocalStorage::userDb[i].active = false;
            LocalStorage::userDb[i].emp_id = 0;
          }
        }
      }
      LocalStorage::saveToFlash();
      sendMsg("RP2350:DEL_RFID=OK,EMP_ID=" + String(empId));
    }
    else if (cmd.startsWith("CMD:DEL_USER,")) {
      int empId = cmd.substring(13).toInt();
      for (int i = 0; i < MAX_USERS; i++) {
        if (LocalStorage::userDb[i].active && LocalStorage::userDb[i].emp_id == empId) {
          FingerModule::deleteSlot(LocalStorage::userDb[i].finger_slot);
          LocalStorage::userDb[i].active      = false;
          LocalStorage::userDb[i].emp_id      = 0;
          LocalStorage::userDb[i].finger_slot = 0;
          LocalStorage::userDb[i].tpl_crc     = 0;
          LocalStorage::userDb[i].rfid_uid[0] = '\0';
        }
      }
      LocalStorage::saveToFlash();
      sendMsg("RP2350:DEL_USER=OK,EMP_ID=" + String(empId));
    }
    else if (cmd == "CMD:CLEAR_ALL") {
      FingerModule::clearAll();
      LocalStorage::clearMemory();
      LocalStorage::saveToFlash();
      sendMsg("RP2350:CLEAR_ALL=OK");
    }
    else if (cmd == "CMD:OPEN_DOOR") {
      HardwareIO::beepGranted();
      HardwareIO::triggerUnlockDoor("REMOTE_CM4");
    }
    else {
      sendMsg("RP2350:ERR=UNKNOWN_CMD," + cmd);
    }
  }

  inline void pollSerialStream(Stream& port, String& buffer) {
    while (port.available() > 0) {
      char c = (char)port.read();
      if (c == '\n') {
        buffer.trim();
        if (buffer.length() > 0) {
          execute(buffer);
        }
        buffer = "";
      } else if (c != '\r') {
        buffer += c;
      }
    }
  }

  inline void poll() {
    pollSerialStream(Serial2, rs485Buf);
    pollSerialStream(Serial, usbBuf);
  }
}
