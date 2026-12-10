import json
import time
import zlib
import threading
import serial
import pymysql
from flask import Flask, request, jsonify
from flask_sock import Sock
from mqtt_handler import MixingMQTTService

app = Flask(__name__)
sock = Sock(app)

RS485_PORT = "/dev/ttyAMA3"  # Sesuaikan dengan port RS485 CM4 Anda
RS485_BAUD = 115200

DB_CONFIG = {
    "host": "127.0.0.1",
    "user": "mixing_user",
    "password": "mixing_pass123",
    "database": "db_mixing_access",
    "charset": "utf8mb4",
    "cursorclass": pymysql.cursors.DictCursor,
    "autocommit": True,
}

mqtt_service = MixingMQTTService(db_config=DB_CONFIG)
mqtt_service.start(hook_stdout=True)

state_lock = threading.Lock()
ws_clients = set()
ws_lock = threading.Lock()
serial_lock = threading.Lock()
reset_timer = None
ser_conn = None

sync_ack_event = threading.Event()
inv_done_event = threading.Event()
device_inventory = {}  # {emp_id: {"slot": int, "uid": str, "crc": str}}
sync_in_progress = threading.Lock()

reg_context = {
    "active": False,
    "type": None,
    "emp_id": None,
    "slot_id": None,
    "employee": None,
    "done_event": threading.Event(),
    "success": False,
    "message": "",
}

lcd_state = {
    "event_type": "STATE_CHANGE",
    "mode": "WAITING",
    "title": "Please Tap Your Card or Place Your Finger",
    "subtitle": "Tempelkan kartu RFID atau sidik jari Anda untuk membuka pintu Mixing Room",
    "employee": None,
    "method": None,
    "new_log": None,
    "reg_type": None,
    "reg_status": None,
    "sync_progress": "",
    "updated_at": time.time(),
}


def get_db():
    return pymysql.connect(**DB_CONFIG)


def broadcast_state():
    with state_lock:
        payload = json.dumps(lcd_state, default=str)

    dead_clients = []
    with ws_lock:
        for ws in list(ws_clients):
            try:
                ws.send(payload)
            except Exception:
                dead_clients.append(ws)
        for ws in dead_clients:
            ws_clients.discard(ws)


def set_waiting_state():
    with state_lock:
        lcd_state.update({
            "event_type": "STATE_CHANGE",
            "mode": "WAITING",
            "title": "Please Tap Your Card or Place Your Finger",
            "subtitle": "Tempelkan kartu RFID atau sidik jari Anda untuk membuka pintu Mixing Room",
            "employee": None,
            "method": None,
            "new_log": None,
            "reg_type": None,
            "reg_status": None,
            "sync_progress": "",
            "updated_at": time.time(),
        })
    broadcast_state()


def schedule_reset_to_waiting(delay_sec: float):
    global reset_timer
    if reset_timer is not None:
        reset_timer.cancel()
    reset_timer = threading.Timer(delay_sec, set_waiting_state)
    reset_timer.daemon = True
    reset_timer.start()


def send_rs485(cmd: str):
    global ser_conn
    with serial_lock:
        if ser_conn and ser_conn.is_open:
            ser_conn.write((cmd.strip() + "\n").encode("utf-8"))
            ser_conn.flush()
            log_preview = cmd.strip() if len(cmd) < 120 else cmd[:90] + "...[TPL_HEX]"
            print(f"[RS485 >>] {log_preview}")
        else:
            raise RuntimeError("Port RS485 ke RP2350 tidak terbuka.")


def parse_kv_payload(raw_after_colon: str) -> dict:
    result = {}
    for part in raw_after_colon.split(","):
        if "=" in part:
            k, v = part.split("=", 1)
            result[k.strip()] = v.strip()
        else:
            result[part.strip()] = True
    return result


def get_next_available_finger_id(cursor) -> int:
    cursor.execute("SELECT sensor_finger_id FROM fingers ORDER BY sensor_finger_id ASC")
    used_ids = {int(row["sensor_finger_id"]) for row in cursor.fetchall()}
    if len(used_ids) >= 200:
        raise ValueError("Kapasitas fingerprint penuh (maksimal 200 user).")
    for slot in range(1, 201):
        if slot not in used_ids:
            return slot
    raise ValueError("Tidak ada slot finger tersedia.")


# ==========================================
# DELTA / INVENTORY SYNC (HANYA PROSES YANG BERBEDA)
# ==========================================
def upload_single_user_to_device(emp_id: int, slot_id: int, uid: str, raw_blob):
    sync_ack_event.clear()
    send_rs485(f"CMD:SYNC_USER,{emp_id},{uid}")
    if not sync_ack_event.wait(timeout=2.0):
        print(f"[SYNC] Timeout SYNC_USER EMP_ID={emp_id}")
        return False

    if (
        slot_id > 0
        and raw_blob
        and isinstance(raw_blob, (bytes, bytearray))
        and len(raw_blob) >= 512
        and (len(raw_blob) % 128) == 0
    ):
        tpl_hex = raw_blob.hex().upper()
        # Gunakan potongan 384 byte (768 hex char) jika kelipatan 384 (1536B -> 4 chunk), atau 128 byte
        if (len(raw_blob) % 384) == 0:
            num_chunks = len(raw_blob) // 384
            for chunk_idx in range(num_chunks):
                part_hex = tpl_hex[chunk_idx * 768 : (chunk_idx + 1) * 768]
                sync_ack_event.clear()
                send_rs485(f"CMD:SYNC_FP_CHUNK384,{chunk_idx},{part_hex}")
                if not sync_ack_event.wait(timeout=2.0):
                    print(f"[SYNC] Timeout CHUNK384 {chunk_idx} EMP_ID={emp_id}")
                    return False
        else:
            num_chunks = len(raw_blob) // 128
            for chunk_idx in range(num_chunks):
                part_hex = tpl_hex[chunk_idx * 256 : (chunk_idx + 1) * 256]
                sync_ack_event.clear()
                send_rs485(f"CMD:SYNC_FP_CHUNK,{chunk_idx},{part_hex}")
                if not sync_ack_event.wait(timeout=2.0):
                    print(f"[SYNC] Timeout CHUNK {chunk_idx} EMP_ID={emp_id}")
                    return False

        sync_ack_event.clear()
        send_rs485(f"CMD:SYNC_FP_COMMIT,{emp_id},{slot_id}")
        if not sync_ack_event.wait(timeout=2.0):
            print(f"[SYNC] Timeout COMMIT EMP_ID={emp_id}")
            return False

    return True


def run_delta_database_sync(force_full: bool = False):
    if not sync_in_progress.acquire(blocking=False):
        return

    t_start = time.time()
    try:
        with state_lock:
            lcd_state.update({
                "event_type": "STATE_CHANGE",
                "mode": "SYNCHRONIZING",
                "title": "Synchronizing System...",
                "subtitle": "Memeriksa inventaris data sensor & database...",
                "new_log": None,
                "sync_progress": "Membaca data dari sensor...",
                "updated_at": time.time(),
            })
        broadcast_state()

        # Ambil seluruh data aktif dari MariaDB
        conn = get_db()
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT e.id_employee, e.nama_karyawan,
                       f.sensor_finger_id, f.sensor_finger_data,
                       r.sensor_rfid_nuid
                FROM employees e
                LEFT JOIN fingers f ON f.id_employee = e.id_employee
                LEFT JOIN rfids r   ON r.id_employee = e.id_employee
                WHERE f.id_finger IS NOT NULL OR r.id_rfid IS NOT NULL
                ORDER BY e.id_employee ASC
                LIMIT 200
                """
            )
            db_rows = cur.fetchall()
        conn.close()

        # Jika dipaksa full sync lewat tombol Sync Now, reset dulu lalu isi semua
        if force_full:
            sync_ack_event.clear()
            send_rs485("CMD:SYNC_START")
            if not sync_ack_event.wait(timeout=4.0):
                print("[SYNC] Timeout SYNC_START")
                return
            for idx, row in enumerate(db_rows, start=1):
                emp_id = int(row["id_employee"])
                slot_id = int(row["sensor_finger_id"]) if row["sensor_finger_id"] else 0
                uid = str(row["sensor_rfid_nuid"]).strip().upper() if row["sensor_rfid_nuid"] else "NONE"
                upload_single_user_to_device(emp_id, slot_id, uid, row["sensor_finger_data"])
            sync_ack_event.clear()
            send_rs485("CMD:SYNC_END")
            sync_ack_event.wait(timeout=2.0)
            print(f"[SYNC] Full sync selesai ({len(db_rows)} user dalam {time.time() - t_start:.2f} detik).")
            return

        # LANGKAH 1 & 2: Tarik seluruh inventaris user + CRC32 yang ada di RP2350 (slot kosong otomatis di-skip)
        device_inventory.clear()
        inv_done_event.clear()
        send_rs485("CMD:GET_INVENTORY")
        if not inv_done_event.wait(timeout=15.0):
            print("[SYNC] Timeout menunggu INV_END dari RP2350.")
            return

        # Susun peta database {emp_id: {...}}
        db_map = {}
        db_valid_slots = set()
        for row in db_rows:
            emp_id = int(row["id_employee"])
            slot_id = int(row["sensor_finger_id"]) if row["sensor_finger_id"] else 0
            uid = str(row["sensor_rfid_nuid"]).strip().upper() if row["sensor_rfid_nuid"] else "NONE"
            raw_blob = row["sensor_finger_data"]
            if slot_id > 0 and raw_blob and isinstance(raw_blob, (bytes, bytearray)) and len(raw_blob) >= 512:
                crc_hex = f"{zlib.crc32(raw_blob) & 0xFFFFFFFF:08X}"
                db_valid_slots.add(slot_id)
            else:
                slot_id = 0
                crc_hex = "0"

            db_map[emp_id] = {
                "slot": slot_id,
                "uid": uid,
                "crc": crc_hex,
                "blob": raw_blob,
            }

        deleted_count = 0
        updated_count = 0
        skipped_count = 0

        # KONDISI 1: Ada di sensor, tapi tidak ada di database -> Hapus dari sensor
        for dev_emp_id, dev_info in list(device_inventory.items()):
            if dev_emp_id not in db_map:
                sync_ack_event.clear()
                send_rs485(f"CMD:DEL_USER,{dev_emp_id}")
                sync_ack_event.wait(timeout=2.0)
                deleted_count += 1
            elif dev_info["slot"] > 0 and dev_info["slot"] not in db_valid_slots:
                sync_ack_event.clear()
                send_rs485(f"CMD:DEL_SLOT,{dev_info['slot']}")
                sync_ack_event.wait(timeout=2.0)

        # KONDISI 2, 3, & 4: Bandingkan tiap user DB terhadap inventaris sensor
        to_sync_list = []
        for emp_id, db_info in db_map.items():
            dev_info = device_inventory.get(emp_id)
            if (
                dev_info is not None
                and dev_info["slot"] == db_info["slot"]
                and dev_info["uid"] == db_info["uid"]
                and dev_info["crc"] == db_info["crc"]
            ):
                # KONDISI 4: Data sama persis -> Tidak melakukan apapun (SKIP)
                skipped_count += 1
            else:
                # KONDISI 2 (kosong di sensor) & KONDISI 3 (data beda) -> Masukkan antrean update
                to_sync_list.append((emp_id, db_info))

        total_updates = len(to_sync_list)
        for idx, (emp_id, db_info) in enumerate(to_sync_list, start=1):
            with state_lock:
                lcd_state.update({
                    "event_type": "STATE_CHANGE",
                    "mode": "SYNCHRONIZING",
                    "title": "Synchronizing System...",
                    "subtitle": f"Memperbarui selisih data ke sensor ({idx} / {total_updates})...",
                    "new_log": None,
                    "sync_progress": f"{idx} / {total_updates} user diperbarui",
                    "updated_at": time.time(),
                })
            broadcast_state()

            # Jika sebelumnya di sensor ada slot lama yang berbeda, hapus dulu slot lamanya
            dev_info = device_inventory.get(emp_id)
            if dev_info and dev_info["slot"] > 0 and dev_info["slot"] != db_info["slot"]:
                sync_ack_event.clear()
                send_rs485(f"CMD:DEL_SLOT,{dev_info['slot']}")
                sync_ack_event.wait(timeout=2.0)

            if upload_single_user_to_device(emp_id, db_info["slot"], db_info["uid"], db_info["blob"]):
                updated_count += 1

        # Simpan ke LittleFS hanya jika ada perubahan (hapus atau tambah/update)
        if deleted_count > 0 or updated_count > 0:
            sync_ack_event.clear()
            send_rs485("CMD:SYNC_END")
            sync_ack_event.wait(timeout=2.0)

        elapsed = time.time() - t_start
        print(
            f"[SYNC] Delta-Sync selesai dalam {elapsed:.2f} detik "
            f"(Skip identik: {skipped_count}, Update/Baru: {updated_count}, Hapus: {deleted_count})."
        )

    except Exception as exc:
        print(f"[SYNC ERROR] {exc}")
    finally:
        sync_in_progress.release()
        set_waiting_state()


# ==========================================
# HANDLER EVENT DARI RP2350
# ==========================================
def handle_rp2350_access(kv: dict):
    status = kv.get("ACCESS", "").upper()
    method = kv.get("METHOD", "rfid").lower()
    emp_id = int(kv.get("EMP_ID", 0)) if str(kv.get("EMP_ID", "")).isdigit() else 0

    if status == "GRANTED" and emp_id > 0:
        valid_method = method if method in ("rfid", "finger") else "rfid"
        new_log_row = None

        conn = get_db()
        with conn.cursor() as cur:
            cur.execute(
                "SELECT id_employee, nip, nik, nama_karyawan, divisi_karyawan, foto_karyawan "
                "FROM employees WHERE id_employee = %s LIMIT 1",
                (emp_id,),
            )
            emp = cur.fetchone()
            if emp:
                cur.execute(
                    "INSERT INTO logs (id_employee, in_method, in_time) VALUES (%s, %s, NOW())",
                    (emp["id_employee"], valid_method),
                )
                inserted_id = cur.lastrowid
                cur.execute(
                    """
                    SELECT l.id_log, DATE_FORMAT(l.in_time, '%%Y-%%m-%%d %%H:%%i:%%s') AS in_time,
                           l.in_method, e.nip, e.nik, e.nama_karyawan, e.divisi_karyawan, e.foto_karyawan
                    FROM logs l
                    INNER JOIN employees e ON e.id_employee = l.id_employee
                    WHERE l.id_log = %s
                    LIMIT 1
                    """,
                    (inserted_id,),
                )
                new_log_row = cur.fetchone()
        conn.close()

        if emp:
            with state_lock:
                lcd_state.update({
                    "event_type": "LOG_INSERTED",
                    "mode": "GRANTED",
                    "title": "ACCESS GRANTED",
                    "subtitle": "Silakan masuk ke area Mixing Room",
                    "employee": emp,
                    "method": valid_method,
                    "new_log": new_log_row,
                    "updated_at": time.time(),
                })
            broadcast_state()
            schedule_reset_to_waiting(3.0)
        return

    reason = kv.get("REASON", "")
    subtitle = "Kartu RFID atau Sidik Jari tidak terdaftar di sistem."
    if reason == "NOT_FOUND":
        subtitle = "Sidik jari tidak dikenali. Silakan coba lagi."
    elif method == "rfid":
        subtitle = "Kartu RFID belum terdaftar di sistem."

    with state_lock:
        lcd_state.update({
            "event_type": "STATE_CHANGE",
            "mode": "DENIED",
            "title": "ACCESS DENIED",
            "subtitle": subtitle,
            "employee": None,
            "method": method,
            "new_log": None,
            "updated_at": time.time(),
        })
    broadcast_state()
    schedule_reset_to_waiting(2.5)


def handle_rp2350_reg_finger(kv: dict):
    status = kv.get("REG_FINGER", "")
    emp = reg_context.get("employee")

    if status == "STEP1_PLACE_FINGER":
        with state_lock:
            lcd_state.update({
                "event_type": "STATE_CHANGE",
                "mode": "REGISTERING",
                "title": "Registrasi Fingerprint (1/2)",
                "subtitle": "Tempelkan jari Anda pada sensor fingerprint R503...",
                "employee": emp,
                "new_log": None,
                "reg_type": "FINGER",
                "reg_status": "SCANNING",
                "updated_at": time.time(),
            })
        broadcast_state()

    elif status == "STEP2_REMOVE_FINGER":
        with state_lock:
            lcd_state.update({
                "event_type": "STATE_CHANGE",
                "mode": "REGISTERING",
                "title": "Angkat Jari Anda",
                "subtitle": "Lepaskan jari sebentar dari sensor...",
                "employee": emp,
                "new_log": None,
                "reg_type": "FINGER",
                "reg_status": "SCANNING",
                "updated_at": time.time(),
            })
        broadcast_state()

    elif status == "STEP3_PLACE_SAME_FINGER":
        with state_lock:
            lcd_state.update({
                "event_type": "STATE_CHANGE",
                "mode": "REGISTERING",
                "title": "Registrasi Fingerprint (2/2)",
                "subtitle": "Tempelkan kembali jari yang sama untuk konfirmasi...",
                "employee": emp,
                "new_log": None,
                "reg_type": "FINGER",
                "reg_status": "SCANNING",
                "updated_at": time.time(),
            })
        broadcast_state()

    elif status == "OK":
        emp_id = int(kv.get("EMP_ID", reg_context.get("emp_id") or 0))
        slot_id = int(kv.get("SLOT", reg_context.get("slot_id") or 0))
        tpl_hex = kv.get("TPL", "").strip()

        try:
            if len(tpl_hex) >= 1024 and (len(tpl_hex) % 256) == 0:
                tpl_bytes = bytes.fromhex(tpl_hex)
            else:
                tpl_bytes = f"RP2350_R503_SLOT_{slot_id}".encode("utf-8")

            conn = get_db()
            with conn.cursor() as cur:
                cur.execute("DELETE FROM fingers WHERE id_employee = %s", (emp_id,))
                cur.execute(
                    "INSERT INTO fingers (id_employee, sensor_finger_id, sensor_finger_data) "
                    "VALUES (%s, %s, %s)",
                    (emp_id, slot_id, tpl_bytes),
                )
            conn.close()

            msg = f"Fingerprint berhasil disimpan pada Slot #{slot_id} ({len(tpl_bytes)} byte)"
            reg_context["success"] = True
            reg_context["message"] = msg
            reg_context["active"] = False
            reg_context["done_event"].set()

            with state_lock:
                lcd_state.update({
                    "event_type": "STATE_CHANGE",
                    "mode": "REGISTERING",
                    "title": "Registrasi Fingerprint Berhasil",
                    "subtitle": msg,
                    "employee": emp,
                    "new_log": None,
                    "reg_type": "FINGER",
                    "reg_status": "SUCCESS",
                    "updated_at": time.time(),
                })
            broadcast_state()
            schedule_reset_to_waiting(2.5)
        except Exception as exc:
            reg_context["success"] = False
            reg_context["message"] = f"Gagal menyimpan ke DB: {exc}"
            reg_context["active"] = False
            reg_context["done_event"].set()

    elif status == "ERR":
        err_msg = kv.get("MSG", "UNKNOWN_ERROR")
        human_msg = {
            "STEP1_FAIL": "Waktu habis atau pembacaan jari pertama gagal.",
            "STEP3_FAIL": "Waktu habis menunggu konfirmasi jari kedua.",
            "STEP3_CONVERT_FAIL": "Pembacaan sidik jari kedua kurang jelas.",
            "MISMATCH_OR_STORE_FAIL": "Sidik jari tidak cocok atau gagal disimpan.",
            "DOWNLOAD_TPL_FAIL": "Gagal mengunduh template dari sensor R503.",
            "DB_FULL_200": "Kapasitas maksimal 200 user di controller penuh.",
        }.get(err_msg, f"Error sensor: {err_msg}")

        reg_context["success"] = False
        reg_context["message"] = human_msg
        reg_context["active"] = False
        reg_context["done_event"].set()

        with state_lock:
            lcd_state.update({
                "event_type": "STATE_CHANGE",
                "mode": "REGISTERING",
                "title": "Registrasi Fingerprint Gagal",
                "subtitle": human_msg,
                "employee": emp,
                "new_log": None,
                "reg_type": "FINGER",
                "reg_status": "ERROR",
                "updated_at": time.time(),
            })
        broadcast_state()
        schedule_reset_to_waiting(3.0)


def handle_rp2350_reg_rfid(kv: dict):
    status = kv.get("REG_RFID", "")
    emp = reg_context.get("employee")

    if status == "WAITING_CARD":
        with state_lock:
            lcd_state.update({
                "event_type": "STATE_CHANGE",
                "mode": "REGISTERING",
                "title": "Registrasi Kartu RFID",
                "subtitle": "Tempelkan kartu RFID baru pada area reader...",
                "employee": emp,
                "new_log": None,
                "reg_type": "RFID",
                "reg_status": "SCANNING",
                "updated_at": time.time(),
            })
        broadcast_state()

    elif status == "OK":
        emp_id = int(kv.get("EMP_ID", reg_context.get("emp_id") or 0))
        uid = kv.get("UID", "").upper()
        try:
            conn = get_db()
            with conn.cursor() as cur:
                cur.execute("DELETE FROM rfids WHERE id_employee = %s", (emp_id,))
                cur.execute(
                    "INSERT INTO rfids (id_employee, sensor_rfid_nuid) VALUES (%s, %s)",
                    (emp_id, uid),
                )
            conn.close()

            msg = f"Kartu RFID berhasil didaftarkan (UID: {uid})"
            reg_context["success"] = True
            reg_context["message"] = msg
            reg_context["active"] = False
            reg_context["done_event"].set()

            with state_lock:
                lcd_state.update({
                    "event_type": "STATE_CHANGE",
                    "mode": "REGISTERING",
                    "title": "Registrasi Kartu RFID Berhasil",
                    "subtitle": msg,
                    "employee": emp,
                    "new_log": None,
                    "reg_type": "RFID",
                    "reg_status": "SUCCESS",
                    "updated_at": time.time(),
                })
            broadcast_state()
            schedule_reset_to_waiting(2.5)
        except Exception as exc:
            reg_context["success"] = False
            reg_context["message"] = f"Gagal menyimpan UID ke DB: {exc}"
            reg_context["active"] = False
            reg_context["done_event"].set()

    elif status == "ERR":
        err_msg = kv.get("MSG", "UNKNOWN_ERROR")
        human_msg = {
            "TIMEOUT": "Waktu habis (15 detik) menunggu kartu RFID.",
            "CARD_ALREADY_USED": f"Kartu ini ({kv.get('UID', '')}) sudah terdaftar pada karyawan lain.",
            "DB_FULL_200": "Kapasitas maksimal 200 user di controller penuh.",
        }.get(err_msg, f"Error reader: {err_msg}")

        reg_context["success"] = False
        reg_context["message"] = human_msg
        reg_context["active"] = False
        reg_context["done_event"].set()

        with state_lock:
            lcd_state.update({
                "event_type": "STATE_CHANGE",
                "mode": "REGISTERING",
                "title": "Registrasi Kartu RFID Gagal",
                "subtitle": human_msg,
                "employee": emp,
                "new_log": None,
                "reg_type": "RFID",
                "reg_status": "ERROR",
                "updated_at": time.time(),
            })
        broadcast_state()
        schedule_reset_to_waiting(3.0)


def rs485_reader_loop():
    global ser_conn
    initial_sync_done = False

    while True:
        try:
            if ser_conn is None or not ser_conn.is_open:
                ser_conn = serial.Serial(RS485_PORT, RS485_BAUD, timeout=0.005)
                print(f"[RS485] Terhubung ke {RS485_PORT} @ {RS485_BAUD} bps")
                if not initial_sync_done:
                    initial_sync_done = True
                    threading.Thread(target=run_delta_database_sync, args=(False,), daemon=True).start()

            raw = ser_conn.readline().decode("utf-8", errors="replace").strip()
            if not raw:
                continue

            log_line = raw if len(raw) < 120 else raw[:90] + "...[TPL_HEX]"
            print(f"[RS485 <<] {log_line}")

            if not raw.startswith("RP2350:"):
                continue

            body = raw[7:]

            # Tangkap daftar inventaris dari RP2350
            if body.startswith("INV_ITEM,"):
                kv_inv = parse_kv_payload(body[9:])
                e_id = int(kv_inv.get("EMP_ID", 0))
                if e_id > 0:
                    device_inventory[e_id] = {
                        "slot": int(kv_inv.get("SLOT", 0)),
                        "uid": str(kv_inv.get("UID", "NONE")).upper(),
                        "crc": str(kv_inv.get("CRC", "0")).upper(),
                    }
                continue

            if body.startswith("INV_END"):
                inv_done_event.set()
                continue

            if (
                body in ("SYNC_READY", "SYNC_DONE")
                or body.startswith("SYNC_")
                or body.startswith("DEL_USER=")
                or body.startswith("DEL_SLOT_OK")
            ):
                sync_ack_event.set()
                continue

            if body == "REQ_SYNC":
                threading.Thread(target=run_delta_database_sync, args=(False,), daemon=True).start()
                continue

            kv = parse_kv_payload(body)
            if "ACCESS" in kv:
                handle_rp2350_access(kv)
            elif "REG_FINGER" in kv:
                handle_rp2350_reg_finger(kv)
            elif "REG_RFID" in kv:
                handle_rp2350_reg_rfid(kv)

        except Exception as exc:
            print(f"[RS485 ERROR] {exc}")
            time.sleep(2.0)


@sock.route("/ws")
def ws_endpoint(ws):
    with ws_lock:
        ws_clients.add(ws)
    try:
        with state_lock:
            ws.send(json.dumps(lcd_state, default=str))
        while True:
            if ws.receive() is None:
                break
    except Exception:
        pass
    finally:
        with ws_lock:
            ws_clients.discard(ws)


@app.after_request
def add_cors_headers(response):
    response.headers["Access-Control-Allow-Origin"] = "*"
    response.headers["Access-Control-Allow-Headers"] = "Content-Type"
    response.headers["Access-Control-Allow-Methods"] = "GET, POST, OPTIONS"
    return response


@app.route("/api/register", methods=["POST"])
def api_register():
    data = request.get_json(silent=True) or request.form
    id_employee = int(data.get("id_employee", 0))
    reg_type = str(data.get("type", "")).upper()

    if id_employee <= 0 or reg_type not in ("FINGER", "RFID"):
        return jsonify({"ok": False, "message": "Parameter tidak valid."}), 400

    if reg_context["active"] or sync_in_progress.locked():
        return jsonify({"ok": False, "message": "Controller sedang sibuk (registrasi/sinkronisasi)."}), 409

    try:
        conn = get_db()
        with conn.cursor() as cur:
            cur.execute(
                "SELECT id_employee, nip, nik, nama_karyawan, divisi_karyawan, foto_karyawan "
                "FROM employees WHERE id_employee = %s",
                (id_employee,),
            )
            emp = cur.fetchone()
            if not emp:
                conn.close()
                return jsonify({"ok": False, "message": "Data karyawan tidak ditemukan."}), 404

            slot_id = None
            if reg_type == "FINGER":
                cur.execute("SELECT id_finger FROM fingers WHERE id_employee = %s", (id_employee,))
                if cur.fetchone():
                    conn.close()
                    return jsonify({"ok": False, "message": "Karyawan ini sudah terdaftar sidik jarinya."}), 400
                slot_id = get_next_available_finger_id(cur)
            else:
                cur.execute("SELECT id_rfid FROM rfids WHERE id_employee = %s", (id_employee,))
                if cur.fetchone():
                    conn.close()
                    return jsonify({"ok": False, "message": "Karyawan ini sudah terdaftar kartu RFID-nya."}), 400
        conn.close()

        reg_context.update({
            "active": True,
            "type": reg_type,
            "emp_id": id_employee,
            "slot_id": slot_id,
            "employee": emp,
            "success": False,
            "message": "",
        })
        reg_context["done_event"].clear()

        if reg_type == "FINGER":
            send_rs485(f"CMD:REG_FINGER,{id_employee},{slot_id}")
        else:
            send_rs485(f"CMD:REG_RFID,{id_employee}")

        finished = reg_context["done_event"].wait(timeout=22.0)
        if not finished:
            reg_context["active"] = False
            set_waiting_state()
            return jsonify({"ok": False, "message": "Timeout menunggu respons controller RP2350."}), 504

        if reg_context["success"]:
            return jsonify({"ok": True, "message": reg_context["message"]})
        return jsonify({"ok": False, "message": reg_context["message"]}), 400

    except Exception as exc:
        reg_context["active"] = False
        set_waiting_state()
        return jsonify({"ok": False, "message": str(exc)}), 500


@app.route("/api/delete-finger", methods=["POST"])
def api_delete_finger():
    data = request.get_json(silent=True) or request.form
    id_employee = int(data.get("id_employee", 0))
    if id_employee <= 0:
        return jsonify({"ok": False, "message": "ID karyawan tidak valid."}), 400
    try:
        conn = get_db()
        with conn.cursor() as cur:
            cur.execute("DELETE FROM fingers WHERE id_employee = %s", (id_employee,))
        conn.close()

        send_rs485(f"CMD:DEL_FINGER,{id_employee}")
        return jsonify({"ok": True, "message": "Data fingerprint berhasil dihapus. Silakan daftarkan ulang."})
    except Exception as exc:
        return jsonify({"ok": False, "message": str(exc)}), 500


@app.route("/api/delete-rfid", methods=["POST"])
def api_delete_rfid():
    data = request.get_json(silent=True) or request.form
    id_employee = int(data.get("id_employee", 0))
    if id_employee <= 0:
        return jsonify({"ok": False, "message": "ID karyawan tidak valid."}), 400
    try:
        conn = get_db()
        with conn.cursor() as cur:
            cur.execute("DELETE FROM rfids WHERE id_employee = %s", (id_employee,))
        conn.close()

        send_rs485(f"CMD:DEL_RFID,{id_employee}")
        return jsonify({"ok": True, "message": "Data kartu RFID berhasil dihapus. Silakan daftarkan ulang."})
    except Exception as exc:
        return jsonify({"ok": False, "message": str(exc)}), 500


@app.route("/api/sync-now", methods=["POST"])
def api_sync_now():
    threading.Thread(target=run_delta_database_sync, args=(True,), daemon=True).start()
    return jsonify({"ok": True, "message": "Sinkronisasi penuh database ke RP2350 dimulai."})


@app.route("/api/delete-user-hardware", methods=["POST"])
def api_delete_user_hardware():
    data = request.get_json(silent=True) or request.form
    id_employee = int(data.get("id_employee", 0))
    if id_employee <= 0:
        return jsonify({"ok": False, "message": "id_employee tidak valid"}), 400
    try:
        send_rs485(f"CMD:DEL_USER,{id_employee}")
        return jsonify({"ok": True})
    except Exception as exc:
        return jsonify({"ok": False, "message": str(exc)}), 500


@app.route("/api/open-door", methods=["POST"])
def api_open_door():
    try:
        send_rs485("CMD:OPEN_DOOR")
        return jsonify({"ok": True, "message": "Perintah buka pintu dikirim."})
    except Exception as exc:
        return jsonify({"ok": False, "message": str(exc)}), 500


if __name__ == "__main__":
    t_serial = threading.Thread(target=rs485_reader_loop, daemon=True)
    t_serial.start()
    app.run(host="0.0.0.0", port=5000, debug=False)
