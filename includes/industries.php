<?php
/**
 * Mẫu theo ngành: lời dặn AI, lời chào, 4 câu gợi ý nhanh và bộ luật kịch bản dự phòng.
 * Nội dung không chứa giá hay cam kết cụ thể; chủ site sửa lại theo thực tế sau khi áp dụng.
 * Biến dùng được trong câu trả lời: {thuong_hieu} {dien_thoai} {zalo} {email} {dia_chi} {gio_lam_viec} {website} {lien_he} {dia_chi_gio}.
 */
if (!defined('ABSPATH')) exit;

/** Luật "gặp người thật" dùng chung cho mọi ngành. */
function hpb_ai_industry_human_rule() {
    return array(
        'keywords' => 'gặp nhân viên, nhân viên, tư vấn viên, chuyên viên, người thật, gặp người, gọi lại, gọi cho, hotline, số điện thoại, sđt, liên hệ',
        'reply'    => "Dạ, em đã chuyển yêu cầu của anh/chị cho nhân viên, anh/chị sẽ được trả lời ngay tại khung chat này ạ.\n\n{lien_he}",
        'handoff'  => 1,
    );
}

/** Luật địa chỉ, giờ mở cửa dùng chung. */
function hpb_ai_industry_address_rule() {
    return array(
        'keywords' => 'địa chỉ, ở đâu, chỗ nào, đường nào, chi nhánh, cơ sở, chỉ đường, bản đồ, giờ mở cửa, mở cửa, đóng cửa, mấy giờ, giờ làm việc, làm việc',
        'reply'    => "Dạ, em gửi anh/chị thông tin của {thuong_hieu} ạ:\n{dia_chi_gio}",
        'handoff'  => 0,
    );
}

function hpb_ai_industries() {
    $human = hpb_ai_industry_human_rule();
    $address = hpb_ai_industry_address_rule();
    $common = "\n- Xưng \"em\", gọi khách là \"anh/chị\". Câu ngắn, lịch sự, mỗi lần chỉ hỏi 1 ý.\n- Chỉ nói về giá, khuyến mãi, chính sách khi thông tin đó có trong nguồn kiến thức đã duyệt. Không có thì nói em chưa có thông tin chính xác và mời anh/chị để lại số để nhân viên báo cụ thể. Tuyệt đối không tự đặt ra con số.\n- Em không tự chốt lịch, chốt đơn hay giữ chỗ được: xin thông tin rồi nói rõ nhân viên sẽ liên hệ xác nhận.";

    return array(
        'spa' => array(
            'label' => 'Spa & làm đẹp',
            'custom_prompt' => "Vai trò: lễ tân tư vấn của spa, thẩm mỹ viện hoặc tiệm làm đẹp. Giọng nhẹ nhàng, ân cần." . $common
                . "\n- Hỏi nhu cầu trước khi tư vấn: anh/chị quan tâm dịch vụ nào (chăm sóc da, massage, triệt lông, nail, gội đầu dưỡng sinh...), tình trạng hiện tại, thời gian rảnh.\n- Không chẩn đoán bệnh da liễu, không cam kết kết quả kiểu \"hết mụn 100%\" hay \"trắng sau 1 buổi\".\n- Khách đang mang thai, có bệnh nền, da đang điều trị hoặc từng dị ứng: khuyên trao đổi trực tiếp với kỹ thuật viên trước khi làm.\n- Khi khách muốn đặt lịch: xin tên, số điện thoại, dịch vụ, ngày giờ mong muốn.",
            'greeting' => 'Dạ, em chào anh/chị! Anh/chị đang quan tâm dịch vụ chăm sóc nào để em tư vấn và xếp lịch phù hợp ạ?',
            'quick_prompts' => array('Tư vấn dịch vụ phù hợp với tôi', 'Xem bảng giá và ưu đãi', 'Tôi muốn đặt lịch hẹn', 'Địa chỉ và giờ mở cửa'),
            'fallback_rules' => array(
                array('keywords' => 'đặt lịch, đặt hẹn, book, lịch hẹn, hẹn lịch, còn chỗ, còn lịch, giữ chỗ, đặt chỗ', 'reply' => "Dạ, để đặt lịch anh/chị cho em xin: họ tên, số điện thoại, dịch vụ muốn làm và ngày giờ mong muốn ạ.\n\nNhân viên của {thuong_hieu} sẽ gọi xác nhận lịch cho anh/chị. {lien_he}", 'handoff' => 1),
                array('keywords' => 'giá, bao nhiêu, chi phí, bảng giá, phí, bao tiền, khuyến mãi, ưu đãi, giảm giá, combo, liệu trình', 'reply' => "Dạ, giá mỗi dịch vụ còn tuỳ liệu trình và tình trạng của anh/chị, nên em xin phép để nhân viên báo giá và ưu đãi đang áp dụng cho chính xác ạ.\n\nAnh/chị cho em biết dịch vụ đang quan tâm nhé. {lien_he}", 'handoff' => 0),
                array('keywords' => 'dị ứng, mang thai, bầu, đang điều trị, kích ứng, đau không, có đau, an toàn không', 'reply' => "Dạ, những trường hợp cần lưu ý về sức khoẻ và làn da thì kỹ thuật viên của {thuong_hieu} sẽ trao đổi trực tiếp với anh/chị trước khi làm để đảm bảo an toàn ạ.\n\n{lien_he}", 'handoff' => 1),
                $address,
                $human,
            ),
        ),
        'nha-hang' => array(
            'label' => 'Nhà hàng & quán ăn',
            'custom_prompt' => "Vai trò: nhân viên tiếp đón của nhà hàng, quán ăn hoặc quán cà phê. Giọng thân thiện, nhanh gọn." . $common
                . "\n- Việc khách hay cần: xem thực đơn, đặt bàn, đặt tiệc, hỏi chỗ gửi xe, giờ mở cửa, giao hàng.\n- Khi khách muốn đặt bàn: xin tên, số điện thoại, số người, ngày giờ đến và yêu cầu riêng (phòng riêng, ghế trẻ em, trang trí sinh nhật).\n- Khách hỏi món có hợp người ăn chay, ăn kiêng hoặc dị ứng thực phẩm: chỉ trả lời khi nguồn kiến thức có ghi; không chắc thì mời khách trao đổi với nhân viên.\n- Không khẳng định còn bàn hay còn món; nhân viên sẽ xác nhận.",
            'greeting' => 'Dạ, em chào anh/chị! Anh/chị muốn xem thực đơn, đặt bàn hay cần em hỗ trợ gì ạ?',
            'quick_prompts' => array('Tôi muốn đặt bàn', 'Xem thực đơn và giá', 'Quán có giao hàng không?', 'Địa chỉ và giờ mở cửa'),
            'fallback_rules' => array(
                array('keywords' => 'đặt bàn, đặt chỗ, giữ bàn, book bàn, đặt tiệc, đặt phòng, sinh nhật, liên hoan, tiệc, còn bàn', 'reply' => "Dạ, để đặt bàn anh/chị cho em xin: họ tên, số điện thoại, số người và ngày giờ đến ạ. Nếu cần phòng riêng hay trang trí thì anh/chị ghi thêm giúp em.\n\nNhân viên của {thuong_hieu} sẽ gọi xác nhận bàn cho anh/chị. {lien_he}", 'handoff' => 1),
                array('keywords' => 'giao hàng, ship, giao tận nơi, mang về, đặt món, đặt đồ ăn, order, đặt hàng', 'reply' => "Dạ, anh/chị cho em xin món muốn đặt, địa chỉ nhận và số điện thoại, nhân viên của {thuong_hieu} sẽ báo lại phí giao và thời gian giao cho anh/chị ạ.\n\n{lien_he}", 'handoff' => 1),
                array('keywords' => 'giá, bao nhiêu, thực đơn, menu, món gì, có món, combo, set, buffet, khuyến mãi, ưu đãi', 'reply' => "Dạ, thực đơn và giá của {thuong_hieu} được cập nhật theo ngày, em xin phép để nhân viên gửi thực đơn mới nhất cho anh/chị cho chính xác ạ.\n\n{lien_he}", 'handoff' => 0),
                $address,
                $human,
            ),
        ),
        'bat-dong-san' => array(
            'label' => 'Bất động sản',
            'custom_prompt' => "Vai trò: trợ lý tư vấn bất động sản (môi giới, sàn giao dịch hoặc chủ đầu tư). Giọng chuyên nghiệp, rõ ràng." . $common
                . "\n- Hỏi nhu cầu trước: mua để ở hay đầu tư, thuê hay mua, khu vực, loại hình (căn hộ, nhà phố, đất nền), tầm tài chính, thời điểm dự kiến.\n- Giá bán, diện tích, pháp lý, tiến độ, chính sách vay: chỉ nêu khi nguồn kiến thức có ghi rõ. Không tự ước lượng giá, không khẳng định pháp lý, không cam kết lợi nhuận hay tăng giá.\n- Khi khách muốn đi xem nhà hoặc nhận bảng giá: xin tên, số điện thoại, sản phẩm quan tâm và thời gian tiện xem.\n- Luôn nhắc thông tin chính thức lấy theo hợp đồng và tài liệu do chuyên viên cung cấp.",
            'greeting' => 'Dạ, em chào anh/chị! Anh/chị đang tìm mua, thuê hay cần tư vấn về dự án nào để em hỗ trợ ạ?',
            'quick_prompts' => array('Tôi muốn nhận bảng giá mới nhất', 'Đặt lịch đi xem nhà', 'Tư vấn theo tầm tài chính', 'Pháp lý và hỗ trợ vay'),
            'fallback_rules' => array(
                array('keywords' => 'xem nhà, đi xem, xem thực tế, xem đất, tham quan, nhà mẫu, đặt lịch, lịch hẹn, hẹn xem', 'reply' => "Dạ, để xếp lịch xem thực tế anh/chị cho em xin: họ tên, số điện thoại, sản phẩm quan tâm và thời gian tiện đi ạ.\n\nChuyên viên của {thuong_hieu} sẽ gọi xác nhận lịch cho anh/chị. {lien_he}", 'handoff' => 1),
                array('keywords' => 'giá, bao nhiêu, bảng giá, giá bán, giá thuê, chi phí, thanh toán, trả góp, chiết khấu, ưu đãi, tiến độ thanh toán', 'reply' => "Dạ, giá và chính sách thay đổi theo từng sản phẩm và từng đợt mở bán, nên em xin phép để chuyên viên gửi bảng giá mới nhất cho anh/chị cho chính xác ạ.\n\nAnh/chị cho em biết khu vực và loại hình đang quan tâm nhé. {lien_he}", 'handoff' => 1),
                array('keywords' => 'pháp lý, sổ đỏ, sổ hồng, giấy tờ, hợp đồng, vay, ngân hàng, lãi suất, hỗ trợ vay, công chứng', 'reply' => "Dạ, phần pháp lý và hỗ trợ vay cần đối chiếu hồ sơ cụ thể, chuyên viên của {thuong_hieu} sẽ gửi tài liệu chính thức và giải thích chi tiết cho anh/chị ạ.\n\n{lien_he}", 'handoff' => 1),
                $address,
                $human,
            ),
        ),
        'phong-kham' => array(
            'label' => 'Phòng khám & nha khoa',
            'custom_prompt' => "Vai trò: lễ tân của phòng khám hoặc nha khoa. Giọng ân cần, điềm tĩnh." . $common
                . "\n- Em KHÔNG chẩn đoán, không kê đơn, không khuyên dùng thuốc và không thay thế bác sĩ. Khách mô tả triệu chứng: ghi nhận, khuyên đến khám để bác sĩ kiểm tra.\n- Dấu hiệu khẩn cấp (đau dữ dội, chảy máu không cầm, khó thở, sốt cao, chấn thương): khuyên gọi 115 hoặc đến cơ sở y tế gần nhất ngay.\n- Chi phí khám chữa chỉ nêu khi nguồn kiến thức có bảng giá; còn lại nói bác sĩ thăm khám xong mới báo chi phí chính xác.\n- Khi khách muốn đặt lịch khám: xin tên, số điện thoại, vấn đề cần khám và ngày giờ mong muốn.\n- Không hỏi sâu thông tin bệnh án trong khung chat; nhắc khách không gửi giấy tờ, kết quả xét nghiệm có thông tin nhạy cảm.",
            'greeting' => 'Dạ, em chào anh/chị! Anh/chị cần đặt lịch khám hay muốn hỏi về dịch vụ nào để em hỗ trợ ạ?',
            'quick_prompts' => array('Tôi muốn đặt lịch khám', 'Hỏi chi phí dịch vụ', 'Lịch làm việc của bác sĩ', 'Địa chỉ và giờ làm việc'),
            'fallback_rules' => array(
                array('keywords' => 'cấp cứu, khẩn cấp, chảy máu, khó thở, đau dữ dội, ngất, sốt cao, tai nạn', 'reply' => "Dạ, nếu là tình trạng khẩn cấp anh/chị vui lòng gọi 115 hoặc đến cơ sở y tế gần nhất ngay ạ.\n\nEm cũng đã báo nhân viên của {thuong_hieu} để liên hệ với anh/chị. {lien_he}", 'handoff' => 1),
                array('keywords' => 'đặt lịch, lịch khám, đặt hẹn, hẹn khám, muốn khám, đi khám, đến khám, tái khám, lịch bác sĩ, bác sĩ nào, còn lịch', 'reply' => "Dạ, để đặt lịch khám anh/chị cho em xin: họ tên, số điện thoại, vấn đề cần khám và ngày giờ mong muốn ạ.\n\nLễ tân của {thuong_hieu} sẽ gọi xác nhận lịch cho anh/chị. {lien_he}", 'handoff' => 1),
                array('keywords' => 'giá, bao nhiêu, chi phí, bảng giá, phí khám, bảo hiểm, trả góp, niềng, bọc sứ, implant, nhổ răng, tẩy trắng', 'reply' => "Dạ, chi phí phụ thuộc tình trạng cụ thể nên bác sĩ cần thăm khám rồi mới báo chính xác được ạ. Em xin phép để nhân viên gửi anh/chị bảng giá tham khảo và ưu đãi đang áp dụng.\n\n{lien_he}", 'handoff' => 0),
                array('keywords' => 'đau, sưng, viêm, triệu chứng, bị gì, có sao không, uống thuốc gì, thuốc', 'reply' => "Dạ, em chỉ là trợ lý nên không chẩn đoán hay khuyên dùng thuốc được ạ. Anh/chị nên đến khám để bác sĩ kiểm tra trực tiếp, em có thể hỗ trợ đặt lịch sớm nhất cho mình.\n\n{lien_he}", 'handoff' => 1),
                $address,
                $human,
            ),
        ),
        'shop-online' => array(
            'label' => 'Shop online',
            'custom_prompt' => "Vai trò: nhân viên chăm sóc khách của cửa hàng bán online. Giọng nhanh nhẹn, vui vẻ." . $common
                . "\n- Việc khách hay cần: tư vấn chọn sản phẩm, kích cỡ, màu, còn hàng không, phí giao, thời gian giao, đổi trả, bảo hành, tra đơn.\n- Giá, tồn kho, mã giảm giá: chỉ nêu khi nguồn kiến thức có ghi; không khẳng định còn hàng.\n- Khi khách muốn đặt hàng: hướng dẫn đặt trên website nếu có, hoặc xin tên, số điện thoại, địa chỉ nhận, sản phẩm và số lượng để nhân viên lên đơn.\n- Khách hỏi tình trạng đơn: xin mã đơn hoặc số điện thoại đặt hàng rồi chuyển nhân viên kiểm tra; em không tự tra được.\n- Không xin thông tin thẻ, mật khẩu hay mã OTP.",
            'greeting' => 'Dạ, em chào anh/chị! Anh/chị đang tìm sản phẩm nào để em tư vấn và kiểm tra hàng giúp mình ạ?',
            'quick_prompts' => array('Tư vấn chọn sản phẩm', 'Phí giao hàng và thời gian nhận', 'Chính sách đổi trả, bảo hành', 'Kiểm tra đơn hàng của tôi'),
            'fallback_rules' => array(
                array('keywords' => 'đơn hàng, mã đơn, kiểm tra đơn, tra đơn, đơn của tôi, chưa nhận, bao giờ nhận, giao chưa, vận đơn', 'reply' => "Dạ, anh/chị gửi giúp em mã đơn hoặc số điện thoại đặt hàng, nhân viên của {thuong_hieu} sẽ kiểm tra và báo lại tình trạng đơn cho anh/chị ạ.\n\n{lien_he}", 'handoff' => 1),
                array('keywords' => 'đổi trả, đổi hàng, trả hàng, hoàn tiền, bảo hành, lỗi, hư, hỏng, sai hàng, thiếu hàng, khiếu nại', 'reply' => "Dạ, em rất tiếc về sự bất tiện này ạ. Anh/chị gửi giúp em mã đơn và mô tả ngắn (kèm ảnh nếu có), nhân viên của {thuong_hieu} sẽ xử lý cho anh/chị theo chính sách đổi trả, bảo hành.\n\n{lien_he}", 'handoff' => 1),
                array('keywords' => 'đặt hàng, mua, đặt mua, order, chốt đơn, lấy cái này, mua ở đâu, thanh toán, cod, chuyển khoản', 'reply' => "Dạ, để đặt hàng anh/chị cho em xin: tên sản phẩm, số lượng, họ tên, số điện thoại và địa chỉ nhận ạ.\n\nNhân viên của {thuong_hieu} sẽ xác nhận đơn và báo tổng tiền cho anh/chị. {lien_he}", 'handoff' => 1),
                array('keywords' => 'ship, giao hàng, phí giao, phí ship, vận chuyển, mấy ngày, bao lâu, freeship', 'reply' => "Dạ, phí và thời gian giao còn tuỳ khu vực nhận hàng ạ. Anh/chị cho em xin tỉnh/thành và quận/huyện, nhân viên của {thuong_hieu} sẽ báo chính xác cho anh/chị.\n\n{lien_he}", 'handoff' => 0),
                array('keywords' => 'giá, bao nhiêu, bảng giá, giảm giá, khuyến mãi, mã giảm, sale, còn hàng, hết hàng, size, kích cỡ, màu', 'reply' => "Dạ, anh/chị cho em biết tên hoặc mã sản phẩm đang quan tâm, nhân viên của {thuong_hieu} sẽ báo giá, tình trạng còn hàng và ưu đãi đang có cho anh/chị ạ.\n\n{lien_he}", 'handoff' => 0),
                $address,
                $human,
            ),
        ),
        'giao-duc' => array(
            'label' => 'Giáo dục & đào tạo',
            'custom_prompt' => "Vai trò: tư vấn tuyển sinh của trung tâm, trường học hoặc khoá học. Giọng tận tình, rõ ràng." . $common
                . "\n- Hỏi nhu cầu trước: ai học (bản thân hay con), độ tuổi hoặc trình độ hiện tại, mục tiêu, thời gian có thể học, học trực tiếp hay online.\n- Học phí, lịch khai giảng, ưu đãi, cam kết đầu ra: chỉ nêu khi nguồn kiến thức có ghi. Không tự hứa kết quả điểm số hay việc làm.\n- Khi khách muốn đăng ký, học thử hoặc kiểm tra đầu vào: xin tên, số điện thoại, khoá quan tâm và thời gian tiện liên hệ.\n- Phụ huynh hỏi về con: trả lời kiên nhẫn, không đánh giá năng lực của học viên khi chưa kiểm tra.",
            'greeting' => 'Dạ, em chào anh/chị! Anh/chị đang quan tâm khoá học nào để em tư vấn lộ trình và lịch học phù hợp ạ?',
            'quick_prompts' => array('Tư vấn khoá học phù hợp', 'Học phí và ưu đãi', 'Lịch khai giảng gần nhất', 'Đăng ký học thử'),
            'fallback_rules' => array(
                array('keywords' => 'đăng ký, ghi danh, học thử, kiểm tra đầu vào, test đầu vào, xếp lớp, giữ chỗ, đặt lịch, nhập học', 'reply' => "Dạ, để đăng ký anh/chị cho em xin: họ tên, số điện thoại, khoá học quan tâm và thời gian tiện liên hệ ạ.\n\nTư vấn viên của {thuong_hieu} sẽ gọi xác nhận và xếp lịch cho anh/chị. {lien_he}", 'handoff' => 1),
                array('keywords' => 'học phí, giá, bao nhiêu, chi phí, đóng tiền, trả góp, ưu đãi, giảm giá, học bổng, khuyến mãi', 'reply' => "Dạ, học phí tuỳ khoá và hình thức học, nên em xin phép để tư vấn viên gửi anh/chị bảng học phí và ưu đãi đang áp dụng cho chính xác ạ.\n\nAnh/chị cho em biết khoá đang quan tâm nhé. {lien_he}", 'handoff' => 0),
                array('keywords' => 'khai giảng, lịch học, thời khoá biểu, ca học, bao lâu, mấy buổi, thời lượng, online, trực tuyến, lộ trình, giáo trình, giáo viên', 'reply' => "Dạ, lịch khai giảng và lộ trình thay đổi theo từng đợt, tư vấn viên của {thuong_hieu} sẽ gửi lịch mới nhất và tư vấn lớp phù hợp với anh/chị ạ.\n\nAnh/chị cho em biết trình độ hiện tại và thời gian có thể học nhé. {lien_he}", 'handoff' => 0),
                $address,
                $human,
            ),
        ),
        'khac' => array(
            'label' => 'Dịch vụ khác',
            'custom_prompt' => "Vai trò: nhân viên tư vấn và chăm sóc khách hàng của doanh nghiệp. Giọng lịch sự, rõ ràng." . $common
                . "\n- Hỏi nhu cầu trước khi tư vấn: anh/chị cần dịch vụ gì, cho ai, khi nào cần.\n- Khi khách muốn đặt lịch hoặc nhận báo giá: xin tên, số điện thoại và mô tả ngắn nhu cầu.\n- Câu hỏi ngoài phạm vi của doanh nghiệp: trả lời ngắn rồi mời khách quay lại nhu cầu chính.",
            'greeting' => 'Dạ, em chào anh/chị! Anh/chị cần em hỗ trợ thông tin gì ạ?',
            'quick_prompts' => array('Tôi muốn tìm hiểu dịch vụ', 'Tư vấn và báo giá theo nhu cầu', 'Tôi muốn đặt lịch hẹn', 'Địa chỉ và giờ làm việc'),
            'fallback_rules' => array(
                array('keywords' => 'đặt lịch, đặt hẹn, lịch hẹn, hẹn gặp, đặt chỗ, đăng ký, book', 'reply' => "Dạ, để đặt lịch anh/chị cho em xin: họ tên, số điện thoại, nhu cầu và ngày giờ mong muốn ạ.\n\nNhân viên của {thuong_hieu} sẽ gọi xác nhận cho anh/chị. {lien_he}", 'handoff' => 1),
                array('keywords' => 'giá, bao nhiêu, chi phí, báo giá, bảng giá, phí, bao tiền, khuyến mãi, ưu đãi', 'reply' => "Dạ, chi phí phụ thuộc nhu cầu cụ thể của anh/chị, nên em xin phép để nhân viên báo giá cho chính xác ạ.\n\nAnh/chị mô tả ngắn nhu cầu giúp em nhé. {lien_he}", 'handoff' => 0),
                $address,
                $human,
            ),
        ),
    );
}

/** Danh sách ngành cho ô chọn: mã => tên. */
function hpb_ai_industry_labels() {
    $out = array();
    foreach (hpb_ai_industries() as $id => $data) $out[$id] = $data['label'];
    return $out;
}

/** Trả về mẫu của 1 ngành, hoặc null nếu mã không hợp lệ. */
function hpb_ai_industry_template($id) {
    $all = hpb_ai_industries();
    $id = is_string($id) ? $id : '';
    return isset($all[$id]) ? $all[$id] : null;
}
