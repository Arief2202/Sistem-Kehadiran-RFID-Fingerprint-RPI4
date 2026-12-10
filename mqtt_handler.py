import sys
import json
import logging
from datetime import datetime
import pymysql
import pymysql.cursors
import paho.mqtt.client as mqtt

MQTT_BROKER = "127.0.0.1"
MQTT_PORT = 1883

TOPIC_REALTIME = "Realtime_Monitoring"
TOPIC_HISTORY_RES = "History"
TOPIC_HISTORY_CMD = "History_Cmd"
TOPIC_SYSTEM_LOG = "system_log"

DB_CONFIG = {
    "host": "127.0.0.1",
    "user": "root",
    "password": "",
    "database": "db_mixing_access",
    "charset": "utf8mb4",
    "cursorclass": pymysql.cursors.DictCursor
}


class _MQTTStreamTee:
    """
    Meneruskan semua output print() / stdout / stderr ke terminal asli
    sekaligus mem-publish tiap barisnya ke topic MQTT system_log dalam format JSON.
    """
    def __init__(self, original_stream, mqtt_service, stream_type="INFO"):
        self.original_stream = original_stream
        self.mqtt_service = mqtt_service
        self.stream_type = stream_type
        self._buffer = ""

    def write(self, text):
        if self.original_stream:
            self.original_stream.write(text)
            self.original_stream.flush()

        self._buffer += text
        while "\n" in self._buffer:
            line, self._buffer = self._buffer.split("\n", 1)
            clean_line = line.strip()
            if clean_line:
                self.mqtt_service.publish_system_log(
                    message=clean_line,
                    level=self.stream_type,
                    category=self._detect_category(clean_line)
                )

    def flush(self):
        if self.original_stream:
            self.original_stream.flush()

    @staticmethod
    def _detect_category(msg: str) -> str:
        upper = msg.upper()
        if "ACCESS=GRANTED" in upper or "ACCESS=DENIED" in upper or "DOOR=" in upper:
            return "ACCESS"
        if any(k in upper for k in ("REG", "DAFTAR", "ENROLL")):
            return "REGISTRATION"
        if any(k in upper for k in ("DEL", "HAPUS", "REMOVE", "PURGE")):
            return "DELETE"
        if any(k in upper for k in ("RS485", "SERIAL", "UART", "SYNC", "WEB", "API", "WS", "HTTP", "TX", "RX")):
            return "DATA_CIRCULATION"
        return "SYSTEM"


class _MQTTLoggingHandler(logging.Handler):
    """Handler standar untuk modul Python `logging` jika script memakainya."""
    def __init__(self, mqtt_service):
        super().__init__()
        self.mqtt_service = mqtt_service

    def emit(self, record):
        try:
            msg = self.format(record)
            self.mqtt_service.publish_system_log(
                message=msg,
                level=record.levelname,
                category=_MQTTStreamTee._detect_category(msg)
            )
        except Exception:
            pass


class MixingMQTTService:
    def __init__(self, db_config=None, broker=MQTT_BROKER, port=MQTT_PORT):
        cfg = dict(db_config or DB_CONFIG)
        cfg["cursorclass"] = pymysql.cursors.DictCursor
        self.db_config = cfg
        self.broker = broker
        self.port = port
        self._connected = False
        self.client = mqtt.Client(client_id="cm4_mixing_controller", clean_session=True)
        self.client.on_connect = self._on_connect
        self.client.on_disconnect = self._on_disconnect
        self.client.on_message = self._on_message

    def start(self, hook_stdout=True):
        self.client.connect_async(self.broker, self.port, keepalive=60)
        self.client.loop_start()
        if hook_stdout:
            self.attach_system_logger()

    def stop(self):
        self.client.loop_stop()
        self.client.disconnect()

    def attach_system_logger(self):
        """
        Menyadap seluruh print(), stdout, stderr, dan logging.getLogger()
        di access_service.py agar otomatis terkirim ke topic system_log.
        """
        if not isinstance(sys.stdout, _MQTTStreamTee):
            sys.stdout = _MQTTStreamTee(sys.stdout, self, stream_type="INFO")
        if not isinstance(sys.stderr, _MQTTStreamTee):
            sys.stderr = _MQTTStreamTee(sys.stderr, self, stream_type="ERROR")

        root_logger = logging.getLogger()
        if not any(isinstance(h, _MQTTLoggingHandler) for h in root_logger.handlers):
            handler = _MQTTLoggingHandler(self)
            handler.setFormatter(logging.Formatter("%(name)s - %(message)s"))
            root_logger.addHandler(handler)

    def publish_system_log(self, message: str, level: str = "INFO", category: str = "SYSTEM", extra: dict = None):
        """
        Mem-publish JSON log ke topic `system_log`.
        """
        if not self._connected:
            return
        payload = {
            "timestamp": datetime.now().strftime("%d-%m-%Y %H:%M:%S.%f")[:-3],
            "level": level,
            "category": category,
            "message": message
        }
        if extra is not None:
            payload["detail"] = extra
        try:
            self.client.publish(TOPIC_SYSTEM_LOG, json.dumps(payload), qos=0)
        except Exception:
            pass

    def _get_db(self):
        return pymysql.connect(**self.db_config)

    def _on_connect(self, client, userdata, flags, rc):
        if rc == 0:
            self._connected = True
            client.subscribe(TOPIC_HISTORY_CMD, qos=1)
            self.publish_system_log(
                "MQTT Broker connected & subscribed to History_Cmd",
                level="INFO",
                category="SYSTEM"
            )
        else:
            self._connected = False

    def _on_disconnect(self, client, userdata, rc):
        self._connected = False

    def publish_realtime_granted(self, employee: dict, method: str):
        """
        Dipanggil tepat saat akses karyawan dinyatakan GRANTED.
        """
        payload = {
            "event": "ACCESS_GRANTED",
            "timestamp": datetime.now().strftime("%d-%m-%Y %H:%M:%S"),
            "nama": str(employee.get("nama_karyawan", "")),
            "nik": str(employee.get("nik", "")),
            "nip": str(employee.get("nip", "")),
            "divisi": str(employee.get("divisi_karyawan", "")),
            "metode_masuk": str(method).upper()
        }
        self.client.publish(TOPIC_REALTIME, json.dumps(payload), qos=1)

    def _on_message(self, client, userdata, msg):
        if msg.topic != TOPIC_HISTORY_CMD:
            return

        raw_cmd = msg.payload.decode("utf-8", errors="replace")
        self.publish_system_log(
            f"[MQTT RX History_Cmd] {raw_cmd}",
            level="INFO",
            category="DATA_CIRCULATION"
        )

        try:
            cmd = json.loads(raw_cmd)
        except Exception as e:
            self._publish_history_error(f"Invalid JSON payload: {e}")
            return

        method = str(cmd.get("method", "")).strip().lower()
        data = cmd.get("data")

        if method not in ("nik", "nip", "range", "all"):
            self._publish_history_error("Method tidak valid. Gunakan: 'nik', 'nip', 'range', atau 'all'.")
            return

        try:
            records = self._query_history(method, data)
            response = {
                "status": "OK",
                "method": method,
                "query": data if data is not None else {},
                "total": len(records),
                "generated_at": datetime.now().strftime("%d-%m-%Y %H:%M:%S"),
                "records": records
            }
            self.client.publish(TOPIC_HISTORY_RES, json.dumps(response), qos=1)
            self.publish_system_log(
                f"[MQTT TX History] Sent {len(records)} records (method={method})",
                level="INFO",
                category="DATA_CIRCULATION"
            )
        except Exception as e:
            self._publish_history_error(f"Query gagal: {e}")

    def _publish_history_error(self, message: str):
        err_payload = {
            "status": "ERROR",
            "message": message,
            "generated_at": datetime.now().strftime("%d-%m-%Y %H:%M:%S"),
            "records": []
        }
        self.client.publish(TOPIC_HISTORY_RES, json.dumps(err_payload), qos=1)
        self.publish_system_log(f"[MQTT History Error] {message}", level="ERROR", category="DATA_CIRCULATION")

    def _parse_dt(self, dt_str: str) -> datetime:
        for fmt in ("%d-%m-%Y %H:%M:%S", "%Y-%m-%d %H:%M:%S"):
            try:
                return datetime.strptime(dt_str.strip(), fmt)
            except ValueError:
                continue
        raise ValueError(f"Format tanggal tidak valid: '{dt_str}'. Gunakan DD-MM-YYYY HH:MM:SS")

    def _parse_limit(self, raw_limit):
        if raw_limit is None or str(raw_limit).strip() == "":
            return None
        try:
            val = int(str(raw_limit).strip())
            if val <= 0:
                raise ValueError("Limit harus angka positif (> 0)")
            return val
        except ValueError:
            raise ValueError(f"Nilai limit tidak valid: '{raw_limit}'")

    def _query_history(self, method: str, data):
        conn = self._get_db()
        try:
            with conn.cursor() as cur:
                cur.execute("SHOW COLUMNS FROM employees")
                emp_cols = [c["Field"] for c in cur.fetchall()]
                emp_pk = "id_employee" if "id_employee" in emp_cols else "id"

                sql = f"""
                    SELECT 
                        l.id_log,
                        COALESCE(e.nama_karyawan, '-') AS nama,
                        COALESCE(e.nik, '-') AS nik,
                        COALESCE(e.nip, '-') AS nip,
                        COALESCE(e.divisi_karyawan, '-') AS divisi,
                        l.in_method,
                        l.in_time,
                        l.created_at
                    FROM logs l
                    LEFT JOIN employees e ON l.id_employee = e.{emp_pk}
                    ORDER BY COALESCE(l.in_time, l.created_at) DESC, l.id_log DESC
                """
                cur.execute(sql)
                rows = cur.fetchall()
        finally:
            conn.close()

        # Ekstraksi parameter opsional (number, from, to, limit)
        target_number = None
        dt_from = None
        dt_to = None
        limit = None

        if method in ("nik", "nip"):
            if isinstance(data, dict):
                raw_num = data.get("number")
                if raw_num is None or str(raw_num).strip() == "":
                    raise ValueError(f"Field 'number' wajib diisi untuk method '{method}'.")
                target_number = str(raw_num).strip()
                if data.get("from") and data.get("to"):
                    dt_from = self._parse_dt(str(data["from"]))
                    dt_to = self._parse_dt(str(data["to"]))
                elif data.get("from") or data.get("to"):
                    raise ValueError("Jika menggunakan filter waktu, 'from' dan 'to' harus diisi keduanya.")
                limit = self._parse_limit(data.get("limit"))
            elif data is not None and str(data).strip() != "":
                target_number = str(data).strip()
            else:
                raise ValueError(f"Data '{method}' tidak boleh kosong.")

        elif method == "range":
            if isinstance(data, dict):
                if data.get("from") and data.get("to"):
                    dt_from = self._parse_dt(str(data["from"]))
                    dt_to = self._parse_dt(str(data["to"]))
                elif data.get("from") or data.get("to"):
                    raise ValueError("Jika menggunakan range tanggal, 'from' dan 'to' harus diisi keduanya.")
                limit = self._parse_limit(data.get("limit"))
            elif data is not None:
                raise ValueError("Field 'data' untuk method 'range' harus berupa objek JSON atau dikosongkan.")

        elif method == "all":
            if isinstance(data, dict):
                limit = self._parse_limit(data.get("limit"))

        # Penyaringan data (sudah terurut dari yang paling baru)
        results = []
        for r in rows:
            if method == "nik" and str(r.get("nik", "")).strip() != target_number:
                continue
            if method == "nip" and str(r.get("nip", "")).strip() != target_number:
                continue

            if dt_from is not None and dt_to is not None:
                raw_ts = r.get("in_time") or r.get("created_at")
                if not raw_ts:
                    continue
                if isinstance(raw_ts, datetime):
                    row_dt = raw_ts
                else:
                    try:
                        row_dt = self._parse_dt(str(raw_ts))
                    except ValueError:
                        continue
                if not (dt_from <= row_dt <= dt_to):
                    continue

            results.append(r)
            if limit is not None and len(results) >= limit:
                break

        # Format output tanpa id_log dan id_employee (level operator / pencatatan)
        formatted = []
        for r in results:
            ts = r.get("in_time") or r.get("created_at")
            ts_str = ts.strftime("%d-%m-%Y %H:%M:%S") if isinstance(ts, datetime) else str(ts)
            formatted.append({
                "nama": str(r.get("nama", "")),
                "nik": str(r.get("nik", "")),
                "nip": str(r.get("nip", "")),
                "divisi": str(r.get("divisi", "")),
                "metode_masuk": str(r.get("in_method", "")).upper(),
                "waktu_masuk": ts_str
            })
        return formatted
