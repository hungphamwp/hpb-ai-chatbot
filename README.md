# HPB AI Chatbot

![Chatbot AI cho WordPress](.github/images/banner.jpg)

Ô chat AI miễn phí cho website WordPress: trả lời khách 24/7 theo kiến thức bạn đã duyệt, báo về Telegram, và khi AI lỗi thì vẫn có kịch bản dự phòng trả lời thay.

**[Tải bản mới nhất](https://github.com/hungphamwp/hpb-ai-chatbot/releases/latest)** · [Trang giới thiệu](https://hmarketing.vn/plugin-wordpress/) · [Video cài đặt 67 giây](https://youtube.com/shorts/dtZITsYxeDQ)

| | | |
|---|---|---|
| ![Spa](.github/images/spa.jpg) | ![Nhà hàng](.github/images/nha-hang.jpg) | ![Mẫu theo ngành](.github/images/nganh.jpg) |

## Tính năng

- **Tự chọn AI:** Gemini, Claude, OpenAI hoặc API tương thích OpenAI (như DeepSeek), dùng khoá của chính bạn, có ô cho AI dự phòng.
- **Messenger và Zalo OA:** khách nhắn fanpage hoặc Official Account, AI trả lời ngay tại đó, tin về chung 1 hộp thư. Messenger cần ứng dụng Meta đã xác minh doanh nghiệp và được duyệt quyền `pages_messaging`; Zalo OA cần gói có quyền dùng API.
- **Zalo cá nhân:** nhận tin khách và trả lời ngay trong Zalo của bạn, qua Zalo Bot chính thức.
- **Telegram 2 chiều:** khách nhắn trên web, bạn trả lời ngay trong Telegram. Mỗi khách 1 khung riêng, có trích dẫn, gửi ảnh, thu hồi tin.
- **Chat như Zalo, Messenger:** thả cảm xúc, 24 sticker, trả lời đúng 1 tin, thu hồi, "Đã xem", "đang soạn tin".
- **Hộp thư trong WordPress:** danh sách khách bên trái, khung chat bên phải.
- **Dự phòng khi AI lỗi:** AI chính, AI dự phòng, kịch bản theo từ khoá, cuối cùng chuyển cho người thật.
- **Mẫu cho 7 nhóm ngành:** spa, nhà hàng, bất động sản, phòng khám, shop online, giáo dục và dịch vụ khác.
- **Kho kiến thức phải duyệt:** bài viết, trang, PDF, TXT, URL. AI chỉ dùng nguồn bạn đã duyệt.
- **Đẩy khách vào CRM:** Bitrix24, HubSpot, Getfly; CRM khác nối qua webhook, Make hoặc n8n.
- **Đẩy khách sang Google Sheet** qua webhook có chữ ký HMAC, kèm mã Apps Script mẫu.
- **Kiểm soát chi phí:** hạn mức theo giờ, ngày, tháng và ngân sách tháng.
- **Chỉnh giao diện:** màu, ảnh đại diện, lời chào, vị trí nút chat riêng cho máy tính và điện thoại.

## Cài đặt

Yêu cầu WordPress 6.5 trở lên, PHP 8.1 trở lên.

1. Tải file `hpb-ai-chatbot.zip` ở mục [Releases](https://github.com/hungphamwp/hpb-ai-chatbot/releases/latest).
2. Vào **Plugin → Cài mới → Tải plugin lên**, chọn file rồi kích hoạt.
3. Mở **Trợ lý AI → Cài đặt**, chọn nhà cung cấp AI và dán khoá API.
4. Chọn ngành, bấm **Áp dụng mẫu**.
5. Mở tab **Telegram**, dán mã bot lấy từ @BotFather, bấm **Kết nối**, rồi mở bot bấm **Start**. [Hướng dẫn có hình](https://hmarketing.vn/plugin-wordpress/#noi-telegram).

Nên tải từ Releases thay vì nút "Code → Download ZIP", vì file từ Releases có đúng tên thư mục để WordPress nhận bản cập nhật.

## Cập nhật

Từ bản 3.4.0, WordPress tự báo khi có bản mới trong trang Plugin. Plugin chỉ đọc 1 file thông tin phiên bản công khai ở hmarketing.vn, không gửi địa chỉ website hay dữ liệu khách.

## Dữ liệu và quyền riêng tư

Hội thoại lưu trong cơ sở dữ liệu WordPress của bạn. Plugin chỉ gửi dữ liệu tới các dịch vụ bạn tự cấu hình: nhà cung cấp AI, Telegram, Messenger, Zalo, CRM, webhook. Chi tiết trong [readme.txt](readme.txt).

Không đăng khoá API, token bot hay dữ liệu khách khi mở issue.

## Cấu trúc mã

| Đường dẫn | Việc |
|---|---|
| `includes/rest.php` | API cho ô chat |
| `includes/providers.php` | Gọi các nhà cung cấp AI |
| `includes/fallback.php` | Kịch bản dự phòng |
| `includes/kb.php`, `knowledge.php` | Kho kiến thức |
| `includes/crm.php` | Đẩy khách vào CRM |
| `includes/telegram.php` | Telegram 2 chiều |
| `includes/social.php` | Messenger và Zalo OA |
| `includes/zalo-bot.php` | Zalo cá nhân |
| `includes/channels.php` | Trang Kênh nhắn tin |
| `includes/inbox.php` | Hộp thư trả lời khách |
| `includes/tuong-tac.php` | Cảm xúc, sticker, thu hồi, đã xem, đang soạn tin |
| `includes/industries.php` | Mẫu theo ngành |
| `templates/widget.php`, `assets/` | Giao diện ô chat và trang quản trị |

## Đóng góp

Báo lỗi hoặc góp ý ở [Issues](https://github.com/hungphamwp/hpb-ai-chatbot/issues), gửi thay đổi qua Pull request.

## Giấy phép

[GPL-2.0 trở lên](LICENSE). Thư viện kèm theo: `smalot/pdfparser` (LGPL-3.0), `symfony/polyfill-mbstring` (MIT).

Làm bởi [HPB Media](https://hmarketing.vn).
