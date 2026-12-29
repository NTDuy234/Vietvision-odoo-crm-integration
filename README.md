# VietVision Security — Tích hợp Odoo CRM, WooCommerce, n8n & Telegram

Dự án tích hợp hệ thống CRM & Bán hàng đa kênh cho doanh nghiệp camera an ninh **VietVision Security** (Học phần Quản trị Quan hệ Khách hàng & Nhà cung cấp – `EC213`, UIT).

Hệ thống kết nối đồng bộ dữ liệu khách hàng, đơn hàng và bảo hành giữa **Website WordPress/WooCommerce**, **Odoo CRM**, **n8n Automation**, **Telegram Bot** và **Postman API**.

---

## Kiến trúc & Luồng tích hợp chính

1. **WordPress / WooCommerce ↔ Odoo CRM (`wordpress-plugin/odoo-sync.php`):**
   - Tự động đẩy thông tin khách hàng từ Form liên hệ & Đơn hàng WooCommerce sang Odoo CRM qua Webhook (`VV-WH1`) và API, chống trùng lặp theo email.
2. **Odoo CRM Automation Rules (`odoo-automation/AUTOMATION_RULES_AND_WEBHOOKS.md`):**
   - Triển khai **5 Automation Rules** (`VV-R1` → `VV-R5`) trên `crm.lead` bao phủ đủ các nhóm trigger (On create, After creation, Stage change, Create/Edit) để tự động phân loại ưu tiên, nhắc gọi 24h, cảnh báo cơ hội lớn >= 30 triệu và bàn giao CSKH khi chốt đơn.
3. **Odoo Won Webhook → n8n → Telegram (`n8n/odoo_won_telegram_4nodes.json`):**
   - Khi cơ hội chuyển sang trạng thái `Won` (`VV-WH2`), Odoo gửi Webhook tới **workflow 4 node trên n8n** (chạy Docker), n8n truy vấn chi tiết cơ hội từ Odoo và bắn thông báo tự động về nhóm Telegram.
4. **Đồng bộ Bảo hành Camera qua Python JSON-RPC (`odoo-automation/b7_sync_warranty_json2.py`):**
   - Script Python kết nối Odoo Studio / Helpdesk để đồng bộ và kiểm tra hồ sơ bảo hành thiết bị (`--dry-run` an toàn).
5. **Kiểm thử API với Postman (`postman/`):**
   - Bộ Postman Collection & Environment chuẩn hóa để kiểm thử tạo Lead, đọc Opportunity và đồng bộ dữ liệu qua Odoo API.

---

## Cấu trúc thư mục

```text
.
├── docker/                    # Docker Compose (WordPress + MySQL + n8n + Cloudflared) & .env.example
├── n8n/                       # Kịch bản workflow 4 node (Odoo Won -> Telegram)
├── wordpress-plugin/          # Plugin PHP đồng bộ WooCommerce/Contact Form <-> Odoo & Việt hóa UI
├── odoo-automation/           # Tài liệu 5 Automation Rules, 2 Webhooks & script Python đồng bộ bảo hành
├── postman/                   # Postman Collection & Environment mẫu kiểm thử Odoo API
└── docs/                      # Sơ đồ quy trình BPMN 2.0, báo cáo PDF & ảnh minh họa giao diện
```

---

## Hướng dẫn khởi chạy nhanh (Local Docker)

1. Tạo file biến môi trường từ bản mẫu (tuyệt đối không commit file `.env` thật):
   ```powershell
   Copy-Item docker/.env.example docker/.env
   ```
2. Điền thông tin Odoo URL, API Key, Telegram Bot Token và Chat ID vào `docker/.env`.
3. Khởi chạy stack WordPress + MySQL + n8n (tự cài sẵn WooCommerce, Contact Form 7, Storefront, dữ liệu & ảnh sản phẩm):
   ```powershell
   cd docker
   docker compose down -v   # (chỉ cần nếu trước đó đã bật stack trắng)
   docker compose up -d --build
   ```
4. Chạy thử script đồng bộ bảo hành ở chế độ chỉ đọc (`--dry-run`):
   ```powershell
   pip install -r requirements.txt
   python odoo-automation/b7_sync_warranty_json2.py --dry-run
   ```
5. Import nhanh workflow & API test (nếu cần demo):
   - **n8n (`http://localhost:5678`)**: Import `n8n/odoo_won_telegram_4nodes.json`, điền Credential Odoo Bearer + Telegram Bot và bật **Active**.
   - **Postman**: Import 2 file trong thư mục `postman/`.

---

## Tài liệu & Minh họa
- **Báo cáo đồ án CRM (PDF):** [Bao_Cao_Do_An_CRM_Nhom14.pdf](docs/Bao_Cao_Do_An_CRM_Nhom14.pdf)
- **Sơ đồ quy trình bán hàng BPMN 2.0:** [Quy_Trinh_Ban_Hang_Camera.png](docs/Quy_Trinh_Ban_Hang_Camera.png) ([file nguồn `.bpmn`](docs/Quy_Trinh_Ban_Hang_Camera.bpmn))
