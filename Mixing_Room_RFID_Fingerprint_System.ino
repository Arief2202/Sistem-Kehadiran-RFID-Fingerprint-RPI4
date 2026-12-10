#include "Config.h"
#include "HardwareIO.h"
#include "LocalStorage.h"
#include "FingerModule.h"
#include "RfidModule.h"
#include "CommandHandler.h"

void setup() {
  Serial.begin(115200);
  delay(1500);

  HardwareIO::beepBoot();
  HardwareIO::init();
  CommandHandler::init();

  bool fsOk   = LocalStorage::init();
  bool fpOk   = FingerModule::init();
  bool rfidOk = RfidModule::init();

  sendMsg("RP2350:BOOT,FS=" + String(fsOk ? 1 : 0) +
          ",FP=" + String(fpOk ? 1 : 0) +
          ",RFID=" + String(rfidOk ? 1 : 0));

  // Minta Python CM4 menyinkronkan database segar (jika CM4 online)
  sendMsg("RP2350:REQ_SYNC");
}

void loop() {
  HardwareIO::updateDoorTimer();
  HardwareIO::pollExitButton();
  CommandHandler::poll();
  FingerModule::poll();
  RfidModule::poll();
}
