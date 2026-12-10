#pragma once
#include "Config.h"

namespace HardwareIO {
  inline uint32_t doorUnlockEnd = 0;
  inline bool isDoorUnlocked    = false;
  inline uint32_t lastExitPress = 0;

  inline void init() {
    pinMode(RELAY_DOOR_PIN, OUTPUT);
    digitalWrite(RELAY_DOOR_PIN, LOW);

    pinMode(BUZZER_PIN, OUTPUT);
    noTone(BUZZER_PIN);

    pinMode(OPTO_EXIT_PIN, INPUT_PULLUP);
  }

  inline void beepBoot() {
    tone(BUZZER_PIN, 2200, 100);
    delay(120);
    noTone(BUZZER_PIN);
  }

  inline void beepStep() {
    tone(BUZZER_PIN, 2500, 90);
    delay(110);
    noTone(BUZZER_PIN);
  }

  // Nada khusus akses masuk diterima (2 nada cepat)
  inline void beepGranted() {
    tone(BUZZER_PIN, 2000, 110);
    delay(130);
    tone(BUZZER_PIN, 2700, 160);
    delay(180);
    noTone(BUZZER_PIN);
  }

  // Nada khusus registrasi berhasil (3 nada naik berbeda dari Access Granted)
  inline void beepRegSuccess() {
    tone(BUZZER_PIN, 1800, 90);
    delay(110);
    tone(BUZZER_PIN, 2300, 90);
    delay(110);
    tone(BUZZER_PIN, 3000, 180);
    delay(200);
    noTone(BUZZER_PIN);
  }

  inline void beepDenied() {
    tone(BUZZER_PIN, 850, 220);
    delay(250);
    tone(BUZZER_PIN, 650, 280);
    delay(300);
    noTone(BUZZER_PIN);
  }

  inline void triggerUnlockDoor(const char* reason) {
    digitalWrite(RELAY_DOOR_PIN, HIGH);
    isDoorUnlocked = true;
    doorUnlockEnd = millis() + DOOR_UNLOCK_MS;
    sendMsg("RP2350:DOOR=UNLOCKED,REASON=" + String(reason));
  }

  inline void updateDoorTimer() {
    if (isDoorUnlocked && millis() >= doorUnlockEnd) {
      digitalWrite(RELAY_DOOR_PIN, LOW);
      isDoorUnlocked = false;
      sendMsg("RP2350:DOOR=LOCKED");
    }
  }

  inline void pollExitButton() {
    if (digitalRead(OPTO_EXIT_PIN) == LOW && (millis() - lastExitPress > 1500)) {
      lastExitPress = millis();
      beepGranted();
      triggerUnlockDoor("EXIT_BUTTON");
    }
  }
}
