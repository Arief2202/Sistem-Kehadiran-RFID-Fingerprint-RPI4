#pragma once
#include <Arduino.h>
#include <LittleFS.h>
#include "Config.h"

struct UserRecord {
  bool active;
  int emp_id;
  int finger_slot;
  uint32_t tpl_crc;
  char rfid_uid[24];
};

namespace LocalStorage {
inline UserRecord userDb[MAX_USERS];
inline const char* DB_FILE = "/users_db.bin";

inline void clearMemory() {
  for (int i = 0; i < MAX_USERS; i++) {
    userDb[i].active      = false;
    userDb[i].emp_id      = 0;
    userDb[i].finger_slot = 0;
    userDb[i].tpl_crc     = 0;
    memset(userDb[i].rfid_uid, 0, sizeof(userDb[i].rfid_uid));
  }
}

inline bool saveToFlash() {
  File f = LittleFS.open(DB_FILE, "w");
  if (!f) return false;
  size_t written = f.write((uint8_t*)userDb, sizeof(userDb));
  f.close();
  return (written == sizeof(userDb));
}

inline bool loadFromFlash() {
  clearMemory();
  if (!LittleFS.exists(DB_FILE)) {
    return false;
  }
  File f = LittleFS.open(DB_FILE, "r");
  if (!f) return false;
  if (f.size() != sizeof(userDb)) {
    f.close();
    return false;
  }
  size_t readLen = f.read((uint8_t*)userDb, sizeof(userDb));
  f.close();
  return (readLen == sizeof(userDb));
}

inline bool init() {
  if (!LittleFS.begin()) {
    LittleFS.format();
    if (!LittleFS.begin()) return false;
  }
  loadFromFlash();
  return true;
}

inline int findOrCreateUserIndex(int empId) {
  for (int i = 0; i < MAX_USERS; i++) {
    if (userDb[i].active && userDb[i].emp_id == empId) {
      return i;
    }
  }
  for (int i = 0; i < MAX_USERS; i++) {
    if (!userDb[i].active) {
      userDb[i].active      = true;
      userDb[i].emp_id      = empId;
      userDb[i].finger_slot = 0;
      userDb[i].tpl_crc     = 0;
      memset(userDb[i].rfid_uid, 0, sizeof(userDb[i].rfid_uid));
      return i;
    }
  }
  return -1;
}

inline void clearDuplicateRfid(const String& uid, int exceptEmpId) {
  for (int i = 0; i < MAX_USERS; i++) {
    if (userDb[i].active && userDb[i].emp_id != exceptEmpId) {
      if (uid.equalsIgnoreCase(String(userDb[i].rfid_uid))) {
        memset(userDb[i].rfid_uid, 0, sizeof(userDb[i].rfid_uid));
      }
    }
  }
}

inline void clearDuplicateSlot(int slotId, int exceptEmpId) {
  for (int i = 0; i < MAX_USERS; i++) {
    if (userDb[i].active && userDb[i].emp_id != exceptEmpId) {
      if (userDb[i].finger_slot == slotId) {
        userDb[i].finger_slot = 0;
        userDb[i].tpl_crc     = 0;
      }
    }
  }
}

inline int findEmpByRfid(const String& uid) {
  for (int i = 0; i < MAX_USERS; i++) {
    if (userDb[i].active && userDb[i].rfid_uid[0] != '\0') {
      if (uid.equalsIgnoreCase(String(userDb[i].rfid_uid))) {
        return userDb[i].emp_id;
      }
    }
  }
  return -1;
}

// Alias agar kompatibel dengan pemanggilan findEmpByRfidUid di RfidModule.h
inline int findEmpByRfidUid(const String& uid) {
  return findEmpByRfid(uid);
}

inline int findEmpByFingerSlot(int slotId) {
  for (int i = 0; i < MAX_USERS; i++) {
    if (userDb[i].active && userDb[i].finger_slot == slotId) {
      return userDb[i].emp_id;
    }
  }
  return -1;
}

inline int countActiveUsers() {
  int cnt = 0;
  for (int i = 0; i < MAX_USERS; i++) {
    if (userDb[i].active) cnt++;
  }
  return cnt;
}

inline void printAllUsers() {
  sendMsg("RP2350:LIST_START,COUNT=" + String(countActiveUsers()));
  for (int i = 0; i < MAX_USERS; i++) {
    if (userDb[i].active) {
      String uidStr = (userDb[i].rfid_uid[0] != '\0') ? String(userDb[i].rfid_uid) : "NONE";
      sendMsg("RP2350:USER,EMP_ID=" + String(userDb[i].emp_id) +
              ",SLOT=" + String(userDb[i].finger_slot) +
              ",UID=" + uidStr);
    }
  }
  sendMsg("RP2350:LIST_END");
}
}
