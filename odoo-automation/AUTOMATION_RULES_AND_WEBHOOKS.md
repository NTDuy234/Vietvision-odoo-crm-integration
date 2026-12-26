# Cấu hình Odoo Automation Rules & Webhooks (VietVision Security)

Tài liệu mô tả 5 Automation Rules và 2 Webhooks được cấu hình trên `crm.lead` trong Odoo CRM (EC213 – Nhóm 14).

## 1. 5 Automation Rules chính trên `crm.lead`

| Mã Rule | Tên Rule | Trigger | Domain lọc chính | Action thực thi |
| :--- | :--- | :--- | :--- | :--- |
| **VV-R1** | Lead mới: Tăng ưu tiên & Nhắc gọi trong 24h | On create | `type = 'lead'`, ưu tiên 0–1 sao | Tạo Activity nhắc gọi trong 24h + đặt Priority = High (2 sao) |
| **VV-R2** | Lead mới quá 1h chưa xử lý: Tăng ưu tiên 3 sao | After creation | Lead còn ở giai đoạn đầu (`stage_id = 1`), chưa đạt 3 sao | Đặt Priority = Very High (3 sao) |
| **VV-R3** | Đã gửi báo giá: Nhắc Follow-up sau 3 ngày | Stage is set to | Cơ hội ở giai đoạn Báo giá, `expected_revenue >= 5,000,000` | Tạo Activity nhắc Follow-up báo giá |
| **VV-R4** | Cơ hội >= 30 triệu: Thêm Trưởng nhóm theo dõi | On create and edit | `expected_revenue >= 30,000,000` | Thêm Trưởng nhóm vào Followers |
| **VV-R5** | Chốt đơn (Won): Gửi thông báo bàn giao CSKH | Stage is set to | Giai đoạn Chốt đơn (`Won`), `expected_revenue > 0` | Gửi thông báo bàn giao CSKH vào Chatter |

---

## 2. 2 Webhooks kết nối hệ thống ngoài

1. **`[VV-WH1]` Nhận Lead từ WordPress (`On webhook`):**
   - Mở endpoint webhook trên Odoo để nhận dữ liệu từ form liên hệ WordPress (`odoo-sync.php`).
   - Action `Execute Code`: kiểm tra chống trùng email và tự động gắn `Lead Source = Website WordPress`.
2. **`[VV-WH2]` Gửi Webhook sang n8n khi Chốt đơn (`Stage is set to Won`):**
   - Khi cơ hội chuyển sang trạng thái `Won`, Odoo bắn Webhook sang workflow `n8n/odoo_won_telegram_4nodes.json`.
   - n8n gọi lại Odoo API đọc chi tiết cơ hội và gửi thông báo chúc mừng kèm thông tin đơn hàng về nhóm Telegram.
