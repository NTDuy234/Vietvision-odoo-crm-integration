import os
from typing import Any
import requests
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry
from dotenv import load_dotenv


class OdooJSON2Error(RuntimeError):
    """Lỗi phát sinh khi gọi Odoo JSON-2 API thất bại."""


class OdooJSON2Client:
    """Thư viện dùng chung cho các script Python: gọi Odoo 20 JSON-2 API, tự đọc thông số từ .env."""

    def __init__(self, env_path: str | None = None) -> None:
        load_dotenv(env_path)
        self.url = (os.getenv("ODOO_URL") or "").rstrip("/")
        self.api_key = os.getenv("ODOO_API_KEY") or ""
        self.user = os.getenv("ODOO_USER") or ""
        self.password = os.getenv("ODOO_PASSWORD") or ""
        if not self.url or not self.api_key:
            raise OdooJSON2Error("Missing ODOO_URL or ODOO_API_KEY in .env")
        self.session = requests.Session()
        # Tự động thử lại tối đa 3 lần nếu mạng chập chờn khi gọi Odoo Cloud
        retry = Retry(total=3, connect=3, read=3, backoff_factor=1.5, allowed_methods=["POST", "GET"])
        self.session.mount("https://", HTTPAdapter(max_retries=retry))
        self.session.headers.update(
            {
                "Authorization": f"bearer {self.api_key}",
                "Content-Type": "application/json",
            }
        )

    def call(
        self,
        model: str,
        method: str,
        payload: dict[str, Any] | None = None,
        timeout: int = 30,
    ) -> Any:
        """Gửi HTTP POST tới /json/2/<model>/<method> kèm Bearer API key."""
        endpoint = f"{self.url}/json/2/{model}/{method}"
        resp = self.session.post(endpoint, json=payload or {}, timeout=timeout)
        if resp.status_code >= 400:
            raise OdooJSON2Error(
                f"JSON-2 {model}/{method} failed ({resp.status_code}): {resp.text[:600]}"
            )
        data = resp.json()
        if isinstance(data, dict) and "error" in data:
            raise OdooJSON2Error(f"JSON-2 {model}/{method} error: {data['error']}")
        return data

    def search_read(
        self,
        model: str,
        domain: list[Any] | None = None,
        fields: list[str] | None = None,
        limit: int = 0,
        order: str | None = None,
        context: dict[str, Any] | None = None,
    ) -> list[dict[str, Any]]:
        """Tìm kiếm và đọc danh sách bản ghi theo điều kiện lọc (domain)."""
        payload: dict[str, Any] = {
            "domain": domain or [],
            "fields": fields or ["id", "name"],
        }
        if limit:
            payload["limit"] = limit
        if order:
            payload["order"] = order
        if context:
            payload["context"] = context
        return self.call(model, "search_read", payload)

    def search_count(
        self,
        model: str,
        domain: list[Any] | None = None,
        context: dict[str, Any] | None = None,
    ) -> int:
        """Đếm số lượng bản ghi thỏa điều kiện lọc (domain)."""
        payload: dict[str, Any] = {"domain": domain or []}
        if context:
            payload["context"] = context
        return int(self.call(model, "search_count", payload))

    def create(
        self,
        model: str,
        vals: dict[str, Any] | list[dict[str, Any]],
        context: dict[str, Any] | None = None,
    ) -> Any:
        """Tạo mới 1 hoặc nhiều bản ghi trên Odoo (hàm create nhận mảng vals_list)."""
        vals_list = vals if isinstance(vals, list) else [vals]
        payload: dict[str, Any] = {"vals_list": vals_list}
        if context:
            payload["context"] = context
        res = self.call(model, "create", payload)
        if not isinstance(vals, list) and isinstance(res, list) and len(res) == 1:
            return res[0]
        return res

    def write(
        self,
        model: str,
        ids: int | list[int],
        vals: dict[str, Any],
        context: dict[str, Any] | None = None,
    ) -> Any:
        """Cập nhật dữ liệu (vals) cho các bản ghi có ID nằm trong danh sách ids."""
        id_list = ids if isinstance(ids, list) else [ids]
        payload: dict[str, Any] = {"ids": id_list, "vals": vals}
        if context:
            payload["context"] = context
        return self.call(model, "write", payload)

    def fields_get(self, model: str, attributes: list[str] | None = None) -> dict[str, Any]:
        """Lấy danh sách định nghĩa các trường (fields) của một model trên Odoo."""
        payload: dict[str, Any] = {}
        if attributes:
            payload["attributes"] = attributes
        return self.call(model, "fields_get", payload)
