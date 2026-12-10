#pragma once
#include <Arduino.h>

// ==========================================
// KONFIGURASI PIN HARDWARE (RP2350-Relay-6CH)
// ==========================================
// RS485 ke CM4 -> Hardware UART1 (Serial2) pada GPIO24 & GPIO25
constexpr uint8_t RS485_TX_PIN = 24;
constexpr uint8_t RS485_RX_PIN = 25;
constexpr uint32_t RS485_BAUD  = 115200;

// Fingerprint R503 -> Hardware UART0 (Serial1) pada GPIO16 & GPIO17
constexpr uint8_t FP_TX_PIN    = 16;
constexpr uint8_t FP_RX_PIN    = 17;
constexpr uint32_t FP_BAUD     = 57600;

// RFID PN532 -> Hardware SPI0
constexpr uint8_t RFID_SCK_PIN  = 2;
constexpr uint8_t RFID_MOSI_PIN = 3;
constexpr uint8_t RFID_MISO_PIN = 4;
constexpr uint8_t RFID_SS_PIN   = 5;

// Relay CH1, Buzzer, & Optocoupler IN1
constexpr uint8_t RELAY_DOOR_PIN = 26;
constexpr uint8_t BUZZER_PIN     = 23;
constexpr uint8_t OPTO_EXIT_PIN  = 6;

// Kapasitas & Parameter Sistem
constexpr int MAX_USERS           = 200;
constexpr uint32_t DOOR_UNLOCK_MS = 3000;
constexpr const char* DB_FILE     = "/users.csv";

// Helper kirim output sekaligus ke RS485 (Serial2) dan USB Serial (COM12)
inline void sendMsg(const String& msg) {
  Serial2.println(msg);
  Serial.println(msg);
}
