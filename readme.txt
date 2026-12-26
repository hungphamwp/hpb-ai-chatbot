=== HPB AI Chatbot ===
Contributors: hpbmedia
Tags: chatbot, ai, live chat, telegram, lead
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 3.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ô chat AI cho website WordPress: trả lời theo kiến thức đã duyệt, mẫu theo ngành, kịch bản dự phòng khi AI lỗi, Messenger, Zalo OA, Telegram và Zalo cá nhân 2 chiều.

== Description ==

HPB AI Chatbot thêm 1 ô chat vào website. Trợ lý AI trả lời khách dựa trên nội dung của chính website và tài liệu bạn đã duyệt, xưng "em", gọi khách là "anh/chị". Khi cần, khách bấm gặp nhân viên và bạn trả lời ngay trong WordPress hoặc trên Telegram.

Plugin tự đủ, không cần cài thêm plugin phụ. Bạn dùng khoá API của riêng mình (Google Gemini, Anthropic Claude, OpenAI hoặc dịch vụ tương thích OpenAI); plugin không kèm khoá nào.

= Tính năng =

* **Mẫu theo ngành.** Chọn 1 trong 7 ngành (Spa & làm đẹp, Nhà hàng & quán ăn, Bất động sản, Phòng khám & nha khoa, Shop online, Giáo dục & đào tạo, Dịch vụ khác) rồi bấm "Áp dụng mẫu": lời dặn AI, lời chào, 4 câu gợi ý nhanh và kịch bản dự phòng được điền sẵn đúng giọng ngành. Mẫu không chứa giá; bạn sửa lại theo thực tế.
* **Kiến thức có kiểm soát.** Quét trang, bài viết, thêm tài liệu TXT/Markdown/PDF hoặc URL. Nguồn mới ở trạng thái nháp, AI chỉ dùng bản đã duyệt và ghi nguồn [1], [2] trong câu trả lời.
* **Học từ câu hỏi hụt.** Tab "Câu hỏi hụt" liệt kê các câu khách bấm "Chưa đúng", các câu rơi vào kịch bản dự phòng và các câu phải chuyển chuyên viên. Nhập câu trả lời đúng, bấm "Thêm vào kho kiến thức" để tạo mục kiến thức chờ duyệt.
* **Kịch bản dự phòng.** Khi nhà cung cấp AI lỗi, hết gói hoặc hết hạn mức, ô chat vẫn trả lời bằng danh sách luật "từ khoá → câu trả lời" do bạn soạn. Câu không khớp luật nào thì tự chuyển cho nhân viên.
* **Messenger và Zalo OA.** Khách nhắn fanpage hoặc Official Account, AI trả lời ngay tại đó và tin về chung 1 hộp thư với chat web. Bạn trả lời ở hộp thư, Telegram, Zalo hay ngay trong fanpage, OA đều được; bạn vào trả lời thì AI ngừng.
* **Telegram 2 chiều.** Tin khách báo về Telegram; gõ trả lời trên Telegram là hiện trong khung chat của khách. Có nút trả lời nhanh, trả về AI, kết thúc chat.
* **Chat như Zalo, Messenger.** Khách và nhân viên thả cảm xúc, gửi 24 sticker có sẵn và biểu cảm, trả lời đúng 1 tin (điện thoại thì vuốt sang phải), thu hồi tin, thấy "Đã xem" và "đang soạn tin". Cảm xúc khớp 2 chiều với Telegram.
* **Đẩy khách vào CRM.** Có sẵn Bitrix24, HubSpot và Getfly: chọn CRM, dán khoá, bấm "Lưu và gửi thử". Khách để lại số hoặc email là có trong CRM kèm nhu cầu và trang đang xem.
* **Đẩy khách ra ngoài.** Khi khách để lại tên và số, plugin gửi POST JSON có chữ ký HMAC tới URL webhook của bạn. Có sẵn đoạn mã Google Apps Script để ghi mỗi khách thành 1 dòng trong Google Sheet.
* **Hộp thư đội ngũ.** Nhân viên tiếp nhận, trả lời, phân công, kết thúc hội thoại ngay trong WordPress.
* **Giao diện kiểu Zalo/Messenger.** Bong bóng 2 phía, ảnh đại diện, 3 chấm đang trả lời; màu theo màu nhận diện của bạn. Có thể đổi về giao diện cổ điển.
* **An toàn và riêng tư.** Giới hạn số câu hỏi theo IP, hạn mức theo ngày và tháng, ngân sách theo tháng, lọc lạm dụng, khách tự tải hoặc xoá hội thoại, tự xoá dữ liệu sau số ngày bạn chọn.

= Dịch vụ bên ngoài =

Plugin chỉ gửi dữ liệu ra ngoài tới những dịch vụ bạn tự cấu hình:

* Nhà cung cấp AI bạn chọn (Google Gemini, Anthropic Claude, OpenAI hoặc địa chỉ tương thích OpenAI): nội dung câu hỏi, ảnh khách đính kèm và các đoạn kiến thức liên quan.
* Telegram Bot API (api.telegram.org), nếu bạn nhập bot token: nội dung tin khách và thông tin liên hệ khách để lại.
* Zalo Bot API (bot-api.zaloplatforms.com), nếu bạn kết nối bot Zalo: nội dung khách nhắn, để báo về Zalo của bạn.
* Facebook Graph API (graph.facebook.com), nếu bạn nối Messenger: câu trả lời gửi cho khách, mã khách để lấy tên hiển thị.
* Zalo OA API (openapi.zalo.me, oauth.zaloapp.com), nếu bạn nối Zalo OA: câu trả lời gửi cho khách, mã khách để lấy tên hiển thị, thông báo có khách mới.
* CRM bạn chọn (Bitrix24, HubSpot hoặc Getfly), nếu bạn nhập khoá: tên, số điện thoại, email, nhu cầu, tin nhắn gần nhất và trang khách đang xem.
* URL webhook nhận khách do bạn nhập: thông tin khách để lại.

Để biết có bản mới, plugin tải 1 file thông tin phiên bản công khai từ hmarketing.vn; không gửi kèm địa chỉ website hay dữ liệu khách.

Hãy ghi rõ các dịch vụ này trong trang chính sách riêng tư của website.

== Installation ==

1. Vào Plugin > Cài mới > Tải plugin lên, chọn file `hpb-ai-chatbot-3.9.0.zip`, bấm Cài đặt rồi Kích hoạt.
2. Vào Trợ lý AI > Cài đặt > Kết nối AI: chọn nhà cung cấp, nhập model và API key của bạn.
3. Ở mục "Mẫu theo ngành", chọn ngành, bấm "Áp dụng mẫu". Nhập tên doanh nghiệp, điện thoại, Zalo, địa chỉ, giờ làm việc rồi bấm "Lưu tất cả cài đặt".
4. Vào tab Kiến thức, bấm "Quét website", mở từng nguồn để xem và duyệt. Thêm bảng giá, chính sách bằng "Thêm nguồn".
5. Vào tab Kiểm thử AI hỏi thử vài câu, sau đó mở website để xem ô chat.
6. Muốn nhận tin qua Telegram: mở tab Telegram, làm theo 3 bước trên màn hình. Muốn ghi khách vào Google Sheet: làm theo mục "Đẩy khách ra ngoài" ở tab Cài đặt.

== Frequently Asked Questions ==

= Plugin có kèm khoá API không? =

Không. Bạn tự tạo khoá ở nhà cung cấp AI và tự trả phí theo mức dùng. Khoá lưu trong cơ sở dữ liệu của website và không được trả về trình duyệt.

= Nên chọn nhà cung cấp và model nào? =

Mặc định là Google Gemini với model gemini-2.5-flash. Bạn có thể đổi sang Claude, OpenAI hoặc bất kỳ dịch vụ nào tương thích OpenAI bằng cách nhập Base URL và tên model do nhà cung cấp công bố.

= AI hết hạn mức hoặc bị lỗi thì khách thấy gì? =

Ô chat trả lời bằng kịch bản dự phòng. Câu không khớp luật nào sẽ được chuyển cho nhân viên và báo Telegram (nếu đã kết nối). Tắt kịch bản dự phòng thì khách nhận thông báo AI đang gián đoạn.

= Kết nối Telegram thế nào? =

Vào Trợ lý AI > Telegram. Tạo bot với @BotFather, dán mã bot, bấm "Kết nối", rồi bấm "Mở bot trên Telegram" và bấm Start. Plugin tự nhận ra Chat ID. Dùng cho nhóm thì mở "Nhập Chat ID bằng tay". Website phải chạy HTTPS. Lệnh dùng trên Telegram: `/khach`, `/ai số`, `/dong số`, hoặc `#số nội dung` để nhắn đúng 1 khách.

= Nối Messenger cần gì? =

Vào Trợ lý AI > Kênh nhắn tin > Messenger, làm theo 4 bước. Bạn cần 1 ứng dụng trên Meta for Developers, mã truy cập trang và App Secret. Để khách bất kỳ nhắn được, Meta yêu cầu xác minh doanh nghiệp và duyệt quyền `pages_messaging`; trước lúc đó chỉ người có vai trò trong ứng dụng nhắn thử được.

= Nối Zalo OA cần gì? =

Vào Trợ lý AI > Kênh nhắn tin > Zalo OA, làm theo 4 bước. Bạn cần 1 ứng dụng trên Zalo for Developers đã liên kết OA, tên miền đã xác thực và gói OA có quyền dùng API.

= Ghi khách vào Google Sheet thế nào? =

Trong mục "Đẩy khách ra ngoài", bấm "Chèn mã bí mật vào đoạn mã" rồi "Sao chép đoạn mã". Mở Google Sheet > Tiện ích mở rộng > Apps Script, dán đoạn mã, bấm Triển khai > Ứng dụng web (thực thi dưới dạng Tôi, quyền truy cập Bất kỳ ai). Dán URL kết thúc bằng `/exec` vào ô URL webhook, lưu, rồi bấm "Gửi thử".

= Đẩy khách vào CRM thế nào? =

Vào Cài đặt > "Đẩy khách vào CRM", chọn CRM rồi dán khoá: Bitrix24 dùng URL webhook đến có quyền CRM, HubSpot dùng Service key có quyền `crm.objects.contacts.write`, Getfly dùng tên miền và API Key. Bấm "Lưu và gửi thử", mở CRM xem có "Khách thử" chưa. CRM khác thì dùng URL webhook, nối thẳng hoặc qua Make, n8n. Gửi lỗi thì plugin tự thử lại tối đa 5 lần, xem ở tab Thông báo.

= Webhook được ký thế nào? =

Header `X-HPB-Signature` có dạng `sha256=` + HMAC-SHA256 của toàn bộ thân JSON. Trong JSON có thêm trường `signature` là HMAC-SHA256 của chuỗi `event_id|time|session_id|name|phone|email`, dùng cho nơi nhận không đọc được header như Google Apps Script.

= Tôi không muốn hiện nút Gọi và nút Zalo? =

Để trống ô Điện thoại và ô Zalo trong Cài đặt, 2 nút sẽ tự ẩn.

= Cập nhật bản mới thế nào? =

Từ bản 3.4.0, khi có bản mới WordPress báo ngay trong trang Plugin, bấm "Cập nhật ngay" là xong; muốn khỏi bấm thì chọn "Bật tự động cập nhật". Bản 3.3.1 trở về trước cần nâng tay 1 lần: vào Plugin > Cài mới > Tải plugin lên, chọn file .zip mới rồi bấm "Thay thế bản hiện tại". Cài đặt và hội thoại được giữ nguyên.

= Đổi vị trí nút chat ở đâu? =

Vào Trợ lý AI > Cài đặt > "Vị trí nút chat". Nếu website có bộ đệm ở nơi khác như Cloudflare thì xoá thêm bộ đệm ở đó.

= Gỡ plugin có mất dữ liệu không? =

Mặc định dữ liệu được giữ lại. Muốn xoá sạch, bật "Xóa dữ liệu khi gỡ cài đặt plugin" trước khi gỡ.

== Changelog ==

= 3.9.0 =
* Mới: nối Messenger, Zalo OA và Zalo cá nhân ngay trong bản miễn phí. Mở Trợ lý AI > Kênh nhắn tin.
* Tạm tắt, bật lại hoặc gỡ từng kênh bằng 1 nút. Tắt kênh này không ảnh hưởng kênh khác.

= 3.8.1 =
* Mới: tạm tắt, bật lại hoặc gỡ Telegram ngay đầu tab Telegram. Tin khách vẫn vào Hộp thư khi tắt.

= 3.8.0 =
* Mới: tab Telegram riêng, có hướng dẫn 3 bước và ô nhập mã bot ngay trên cùng.
* Mới: bấm Start là nối xong, không phải tự tìm Chat ID.
* Báo rõ khi tường lửa của website chặn tin từ Telegram.
* Thêm nút "Nối Telegram" ở trang Plugin và tab Tổng quan.

= 3.7.2 =
* Tin trả lời hiện kiểu Messenger, bấm vào tin trích dẫn để về tin gốc.

= 3.7.1 =
* Sticker vẽ lại: 2 bộ Ngựa con và Mèo con, 24 mẫu, có chuyển động khi gửi.

= 3.7.0 =
* Mới: thả cảm xúc, 24 sticker và bảng biểu cảm, cho cả khách và nhân viên.
* Mới: khách trả lời đúng 1 tin bất kỳ, AI hiểu khách đang nói tới tin nào.
* Mới: khách thu hồi tin trong 24 giờ, thấy "Đã xem" và "đang soạn tin" khi nhân viên vào chat.
* Mới: thả cảm xúc hoặc gửi sticker trên Telegram thì khách thấy ngay trong ô chat.

= 3.6.0 =
* Mới: đẩy khách vào CRM, có sẵn Bitrix24, HubSpot và Getfly, có nút "Lưu và gửi thử" và tự gửi lại khi lỗi.

= 3.5.0 =
* Thêm kênh Messenger: khách nhắn fanpage, AI trả lời ngay trong Messenger, tin về chung hộp thư.
* Thêm kênh Zalo OA 2 chiều, tự làm mới mã truy cập.
* Trang Kênh nhắn tin mới: xem và nối mọi kênh ở 1 chỗ.
* Hộp thư hiện logo kênh khách đang nhắn.
* Nhận tin khách về Zalo cá nhân và trả lời ngay trên Zalo, qua Zalo Bot chính thức. Cài ở Trợ lý AI > Kênh nhắn tin > Zalo cá nhân.

= 3.4.1 =
* Sửa: trên điện thoại và máy tính bảng, nút chat tự nâng lên trên thanh menu dính đáy của website, không còn đè lên menu.

= 3.4.0 =
* Mới: chỉnh vị trí nút chat trong Cài đặt: góc trái hoặc phải, khoảng cách tới mép và đáy, máy tính và điện thoại chỉnh riêng, có khung xem trước.
* Mới: chọn nút chỉ hiện biểu tượng (mọi màn hình hoặc riêng điện thoại).
* Mới: WordPress báo khi có bản mới, bấm "Cập nhật ngay" hoặc bật tự động cập nhật trong trang Plugin.
* Đổi vị trí xong plugin tự xoá bộ đệm trang của LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, SiteGround.

= 3.3.1 =
* Mới: Hộp thư kiểu Zalo, danh sách khách bên trái, khung chat cao hết màn hình bên phải, chấm đỏ và âm báo tin mới, câu mẫu, dán hoặc kéo ảnh để gửi, chữ nháp giữ riêng từng khách.
* Mới: trả lời trích dẫn từng tin ở cả web, Telegram và phía khách; thu hồi tin đã gửi.
* Mới: trên Telegram mỗi khách là 1 khung chat riêng, gửi ảnh 2 chiều, sửa tin là khách thấy bản sửa. Gõ ngoài khung khi có nhiều khách thì bot hỏi gửi cho ai, không đoán.
* Mới: khách đóng ô chat vẫn thấy chấm báo khi có tin trả lời; hộp thư cho biết khách còn mở trang hay không.

= 3.2.1 =
* Logo riêng của plugin trong menu và trang quản trị.

= 3.2.0 =
* Mới: Mẫu theo ngành cho 7 ngành, điền sẵn lời dặn AI, lời chào, 4 câu gợi ý nhanh và kịch bản dự phòng.
* Mới: tab "Câu hỏi hụt", thêm câu trả lời đúng vào kho kiến thức ở trạng thái chờ duyệt.
* Mới: đẩy khách ra webhook HTTPS có chữ ký HMAC, kèm đoạn mã Google Apps Script mẫu và nút "Gửi thử".
* Mới: kịch bản dự phòng nằm trong plugin, sửa được trong trang Cài đặt theo dạng "từ khoá → câu trả lời".
* Mới: Telegram 2 chiều nằm trong plugin, cấu hình bằng ô trong trang Cài đặt, có nút "Kết nối Telegram" và "Gửi tin thử".
* Mới: giao diện kiểu Zalo/Messenger nằm trong plugin, màu theo màu nhận diện; chọn được giao diện cổ điển.
* Mới: nút Gọi và Zalo trong khung chat, tự ẩn khi chưa nhập; các ô Địa chỉ, Tên hiển thị của nhân viên, Dòng trạng thái.
* Đổi: mặc định lấy theo tên website đang cài; ảnh đại diện mặc định trung tính.
* Bảo mật: mọi REST route quản trị kiểm cả quyền và nonce; bot token chỉ hiển thị dạng che.

= 3.0.1 =
* Bản dùng nội bộ: trợ lý AI, hộp thư đội ngũ, kiến thức có duyệt.
