"""
B7 - Tùy biến chức năng hữu ích: Tự động đồng bộ Hồ sơ Bảo hành Camera & Nhắc gia hạn CSKH
Sử dụng chuẩn Odoo 20 JSON-2 API (đọc thông số kết nối từ file .env, hỗ trợ --dry-run).
Lưu ý: Số Serial thiết bị được sinh theo quy tắc mô phỏng từ mã đơn bán xác nhận.
"""

import argparse
import os
from datetime import date, datetime, timedelta
from typing import Any

import requests
from dotenv import load_dotenv


class OdooJSON2:
    """Client gọi Odoo 20 JSON-2 API qua Bearer API Key với xử lý lỗi HTTP."""

    def __init__(self, url: str, api_key: str) -> None:
        self.base_url = url.rstrip("/")
        self.session = requests.Session()
        self.session.headers.update(
            {
                "Authorization": f"bearer {api_key}",
                "Content-Type": "application/json",
            }
        )

    def call(self, model: str, method: str, payload: dict[str, Any]) -> Any:
        # Gửi HTTP POST tới endpoint chuẩn JSON-2 của Odoo 20
        endpoint = f"{self.base_url}/json/2/{model}/{method}"
        try:
            resp = self.session.post(endpoint, json=payload, timeout=30)
            resp.raise_for_status()
        except requests.RequestException as exc:
            raise RuntimeError(f"Lỗi kết nối HTTP khi gọi {model}/{method}: {exc}") from exc

        data = resp.json()
        if isinstance(data, dict) and "error" in data:
            raise RuntimeError(f"Lỗi Odoo JSON-2 tại {model}/{method}: {data['error']}")
        return data

    def search_read(
        self, model: str, domain: list[Any], fields: list[str], limit: int = 0
    ) -> list[dict[str, Any]]:
        payload: dict[str, Any] = {"domain": domain, "fields": fields}
        if limit:
            payload["limit"] = limit
        return self.call(model, "search_read", payload)

    def create_batch(self, model: str, vals_list: list[dict[str, Any]]) -> list[int]:
        if not vals_list:
            return []
        return self.call(model, "create", {"vals_list": vals_list})


def discover_warranty_model_and_fields(client: OdooJSON2) -> tuple[int, str, dict[str, str]]:
    """Tìm động model Studio x_* (Hồ sơ bảo hành) và ánh xạ các field tùy biến."""
    models = client.search_read(
        "ir.model",
        [("model", "=like", "x_%"), ("state", "=", "manual")],
        ["id", "model", "name"],
    )
    target = next((m for m in models if "warranty" in m["model"] or "bảo hành" in m["name"].lower()), None)
    if not target:
        raise RuntimeError("Không tìm thấy model Studio bảo hành (x_*) trên Odoo.")

    fields = client.search_read(
        "ir.model.fields",
        [("model_id", "=", target["id"]), ("state", "=", "manual")],
        ["name", "ttype", "relation"],
    )
    fmap: dict[str, str] = {}
    for f in fields:
        fn, ft, rel = f["name"], f["ttype"], f.get("relation")
        if ft == "char" and "serial" in fn:
            fmap["serial"] = fn
        elif ft == "many2one" and rel == "res.partner":
            fmap["partner"] = fn
        elif ft == "many2one" and rel == "sale.order":
            fmap["order"] = fn
        elif ft == "date" and "install" in fn:
            fmap["install_date"] = fn
        elif ft == "date" and ("end" in fn or "warranty" in fn):
            fmap["warranty_end"] = fn
        elif ft == "selection":
            fmap["status"] = fn

    required_keys = {"serial", "partner", "order", "install_date", "warranty_end", "status"}
    if not required_keys.issubset(fmap.keys()):
        raise RuntimeError(f"Thiếu field trên {target['model']}: tìm thấy {fmap}")
    return target["id"], target["model"], fmap


def compute_warranty_status(warranty_end: date, today: date) -> str:
    """Phân loại trạng thái bảo hành: quá hạn -> het_han, còn <= 60 ngày -> sap_het_han, còn lại -> con_han."""
    days_left = (warranty_end - today).days
    if days_left < 0:
        return "het_han"
    if days_left <= 60:
        return "sap_het_han"
    return "con_han"


def sync_warranties(dry_run: bool = False) -> dict[str, int]:
    """Đồng bộ đơn bán xác nhận sang model Studio và nhắc CSKH các hồ sơ sắp hết hạn."""
    base_dir = os.path.dirname(os.path.abspath(__file__))
    env_path = os.path.join(base_dir, ".env")
    if not os.path.exists(env_path):
        env_path = os.path.abspath(os.path.join(base_dir, "..", "docker", ".env"))
    load_dotenv(env_path)

    odoo_url = os.getenv("ODOO_URL", "").strip()
    api_key = os.getenv("ODOO_API_KEY", "").strip()
    deadline_str = os.getenv("DEADLINE", "2026-12-17").strip()
    if not odoo_url or not api_key:
        raise ValueError("Thiếu ODOO_URL hoặc ODOO_API_KEY trong file .env")

    client = OdooJSON2(odoo_url, api_key)
    model_id, model_name, fmap = discover_warranty_model_and_fields(client)

    # Lấy tất cả đơn bán đã xác nhận (sale/done) và các hồ sơ bảo hành hiện có để tránh tạo trùng
    confirmed_orders = client.search_read(
        "sale.order",
        [("state", "in", ["sale", "done"])],
        ["id", "name", "partner_id", "date_order", "order_line"],
    )
    existing_records = client.search_read(
        model_name,
        [],
        ["id", fmap["order"], fmap["serial"], fmap["warranty_end"], fmap["status"]],
    )
    synced_order_ids = {rec[fmap["order"]][0] for rec in existing_records if rec.get(fmap["order"])}

    today = date.today()
    dl_date = datetime.strptime(deadline_str, "%Y-%m-%d").date()
    safe_due = max(today + timedelta(days=7), dl_date + timedelta(days=5)).isoformat()

    # Với đơn chưa có hồ sơ bảo hành: sinh mã Serial mô phỏng, tính hạn 2 năm (730 ngày)
    to_create: list[dict[str, Any]] = []
    for order in confirmed_orders:
        order_id = order["id"]
        if order_id in synced_order_ids:
            continue
        partner_id = order["partner_id"][0] if order.get("partner_id") else False
        raw_dt = (order.get("date_order") or "")[:10]
        install_dt = datetime.strptime(raw_dt, "%Y-%m-%d").date() if raw_dt else today
        warranty_end = install_dt + timedelta(days=730)
        status = compute_warranty_status(warranty_end, today)
        line_count = len(order.get("order_line") or []) or 1
        serial_code = f"VV-CAM-{order_id:04d}-{line_count:02d}"

        to_create.append(
            {
                fmap["serial"]: serial_code,
                fmap["partner"]: partner_id,
                fmap["order"]: order_id,
                fmap["install_date"]: install_dt.isoformat(),
                fmap["warranty_end"]: warranty_end.isoformat(),
                fmap["status"]: status,
            }
        )

    created_ids: list[int] = []
    if not dry_run and to_create:
        created_ids = client.create_batch(model_name, to_create)

    # Tự động tạo Activity (nhắc việc) cho nhân viên CSKH với các hồ sơ sắp hết hạn (chống tạo trùng)
    expiring = [r for r in existing_records if r.get(fmap["status"]) == "sap_het_han"]
    activities_created = 0
    if expiring and not dry_run:
        cskh_user = client.search_read(
            "res.users", [("login", "=", "24521167@gm.uit.edu.vn")], ["id"], limit=1
        )
        cskh_uid = cskh_user[0]["id"] if cskh_user else 2
        existing_acts = client.search_read(
            "mail.activity",
            [("res_model", "=", model_name), ("res_id", "in", [r["id"] for r in expiring])],
            ["res_id"],
        )
        has_act_ids = {a["res_id"] for a in existing_acts}
        act_vals = [
            {
                "res_model_id": model_id,
                "res_id": rec["id"],
                "summary": f"CSKH: Tư vấn gia hạn gói bảo trì 12 tháng ({rec[fmap['serial']]})",
                "date_deadline": safe_due,
                "user_id": cskh_uid,
            }
            for rec in expiring
            if rec["id"] not in has_act_ids
        ]
        if act_vals:
            activities_created = len(client.create_batch("mail.activity", act_vals))

    summary = {
        "model": model_name,
        "dry_run": dry_run,
        "confirmed_orders": len(confirmed_orders),
        "already_synced": len(synced_order_ids),
        "newly_created": len(created_ids) if not dry_run else len(to_create),
        "activities_created": activities_created,
    }
    print(f"[B7 SYNC] {summary}")
    return summary


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Đồng bộ Hồ sơ Bảo hành Camera sang Odoo Studio")
    parser.add_argument("--dry-run", action="store_true", help="Chạy thử không ghi dữ liệu")
    args = parser.parse_args()
    sync_warranties(dry_run=args.dry_run)
