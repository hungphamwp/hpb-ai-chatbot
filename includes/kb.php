<?php
/**
 * Knowledge Base — bot "học" trực tiếp từ nội dung website.
 *
 * - Quét trang/bài viết đã publish → tách đoạn ~700 ký tự → bảng {prefix}ai_knowledge
 * - Chỉ mục đảo (term → chunk) trong {prefix}ai_kb_terms, có bigram tiếng Việt và bản không dấu
 * - Truy vấn: chấm điểm TF-IDF đơn giản, trả về 3–5 đoạn liên quan nhất để đưa vào prompt
 */
if (!defined('ABSPATH')) { exit; }

function hpb_ai_table_kb()       { global $wpdb; return $wpdb->prefix . 'ai_knowledge'; }
function hpb_ai_table_kb_terms() { global $wpdb; return $wpdb->prefix . 'ai_kb_terms'; }

/* ------------------------------------------------------------------ */
/* Schema                                                               */
/* ------------------------------------------------------------------ */
function hpb_ai_kb_install() {
    global $wpdb;
    $c = $wpdb->get_charset_collate();
    $wpdb->query("CREATE TABLE IF NOT EXISTS `" . hpb_ai_table_kb() . "` (
        `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        `source_type` varchar(20) NOT NULL DEFAULT 'post',
        `source_id` bigint(20) unsigned NOT NULL DEFAULT 0,
        `chunk_index` smallint(5) unsigned NOT NULL DEFAULT 0,
        `title` varchar(255) NOT NULL DEFAULT '',
        `url` varchar(500) NOT NULL DEFAULT '',
        `content` text NOT NULL,
        `updated_at` datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_source` (`source_type`, `source_id`)
    ) {$c} ENGINE=InnoDB;");
    $wpdb->query("CREATE TABLE IF NOT EXISTS `" . hpb_ai_table_kb_terms() . "` (
        `term` varchar(64) NOT NULL,
        `chunk_id` bigint(20) unsigned NOT NULL,
        `tf` smallint(5) unsigned NOT NULL DEFAULT 1,
        PRIMARY KEY (`term`, `chunk_id`),
        KEY `idx_chunk` (`chunk_id`)
    ) {$c} ENGINE=InnoDB;");
}

/* ------------------------------------------------------------------ */
/* Text utils                                                           */
/* ------------------------------------------------------------------ */
function hpb_ai_kb_unaccent($s) {
    static $map = null;
    if ($map === null) {
        $map = array(
            'à'=>'a','á'=>'a','ả'=>'a','ã'=>'a','ạ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ẳ'=>'a','ẵ'=>'a','ặ'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ẩ'=>'a','ẫ'=>'a','ậ'=>'a',
            'đ'=>'d','è'=>'e','é'=>'e','ẻ'=>'e','ẽ'=>'e','ẹ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ể'=>'e','ễ'=>'e','ệ'=>'e',
            'ì'=>'i','í'=>'i','ỉ'=>'i','ĩ'=>'i','ị'=>'i','ò'=>'o','ó'=>'o','ỏ'=>'o','õ'=>'o','ọ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ổ'=>'o','ỗ'=>'o','ộ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ở'=>'o','ỡ'=>'o','ợ'=>'o',
            'ù'=>'u','ú'=>'u','ủ'=>'u','ũ'=>'u','ụ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ử'=>'u','ữ'=>'u','ự'=>'u','ỳ'=>'y','ý'=>'y','ỷ'=>'y','ỹ'=>'y','ỵ'=>'y',
        );
    }
    return strtr($s, $map);
}

function hpb_ai_kb_stopwords() {
    static $sw = null;
    if ($sw === null) {
        $list = 'và là của có cho các được với trong không những để này đó một anh chị em ạ nhé tôi mình bạn thì mà như khi về đến từ bao nhiêu gì nào đang sẽ đã rồi cũng còn nữa hay hoặc nếu vì nên tại bởi ở ra vào lên xuống làm cần muốn hỏi xin cảm ơn dạ vâng ok oke ừ uh à ơi hả hử ừm the a an of to in on for is are and or it this that with by be can do you i we they at';
        $sw = array_flip(preg_split('/\s+/', $list));
    }
    return $sw;
}

/**
 * Tách chuỗi thành token: unigram + bigram (có dấu) + unigram không dấu.
 * Trả về mảng term => tf.
 */
function hpb_ai_kb_tokenize($text, $with_bigrams = true) {
    $text = mb_strtolower((string) $text, 'UTF-8');
    $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
    $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    $sw = hpb_ai_kb_stopwords();
    $terms = array();
    $kept = array();
    foreach ($words as $w) {
        if (mb_strlen($w) < 2 || isset($sw[$w])) { $kept[] = null; continue; }
        $kept[] = $w;
        $terms[$w] = isset($terms[$w]) ? $terms[$w] + 1 : 1;
        $ua = hpb_ai_kb_unaccent($w);
        if ($ua !== $w) { $terms['~' . $ua] = isset($terms['~' . $ua]) ? $terms['~' . $ua] + 1 : 1; }
    }
    if ($with_bigrams) {
        $n = count($words);
        for ($i = 0; $i < $n - 1; $i++) {
            // bigram lấy trên chuỗi gốc (kể cả stopword) để giữ cụm như "chăm sóc", "mã độc"
            $a = $words[$i]; $b = $words[$i + 1];
            if (mb_strlen($a) < 2 || mb_strlen($b) < 2) { continue; }
            if (isset($sw[$a]) && isset($sw[$b])) { continue; }
            $bg = $a . '_' . $b;
            $terms[$bg] = isset($terms[$bg]) ? $terms[$bg] + 1 : 1;
        }
    }
    return $terms;
}

function hpb_ai_kb_clean_html($html) {
    $html = preg_replace('/<(script|style|noscript|svg)\b[^>]*>.*?<\/\1>/is', ' ', (string) $html);
    $html = preg_replace('/<br\s*\/?>|<\/(p|div|li|h[1-6]|tr|section|article)>/i', "\n", $html);
    $text = wp_strip_all_tags($html);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
    $text = preg_replace('/\s*\n\s*/', "\n", $text);
    return trim($text);
}

/** Cắt văn bản thành các đoạn ~$size ký tự, ưu tiên cắt tại xuống dòng / dấu chấm. */
function hpb_ai_kb_chunk($text, $size = 700, $min = 120) {
    $chunks = array();
    $paras  = preg_split('/\n+/', $text);
    $buf    = '';
    foreach ($paras as $p) {
        $p = trim($p);
        if ($p === '') { continue; }
        if (mb_strlen($buf) + mb_strlen($p) + 1 <= $size) {
            $buf .= ($buf === '' ? '' : "\n") . $p;
            continue;
        }
        if ($buf !== '') { $chunks[] = $buf; $buf = ''; }
        // đoạn quá dài → cắt theo câu
        while (mb_strlen($p) > $size) {
            $cut = $size;
            $pos = mb_strrpos(mb_substr($p, 0, $size), '. ');
            if ($pos !== false && $pos > $size / 2) { $cut = $pos + 1; }
            $chunks[] = trim(mb_substr($p, 0, $cut));
            $p = trim(mb_substr($p, $cut));
        }
        $buf = $p;
    }
    if ($buf !== '') { $chunks[] = $buf; }
    // gộp đoạn quá ngắn vào đoạn trước
    $out = array();
    foreach ($chunks as $c) {
        if ($out && mb_strlen($c) < $min) { $out[count($out) - 1] .= "\n" . $c; }
        else { $out[] = $c; }
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/* Indexing                                                             */
/* ------------------------------------------------------------------ */
function hpb_ai_kb_settings() {
    $s = hpb_ai_get_settings();
    return array(
        'post_types'  => !empty($s['kb_post_types']) && is_array($s['kb_post_types']) ? $s['kb_post_types'] : array('page', 'post'),
        'exclude_ids' => !empty($s['kb_exclude_ids']) ? array_filter(array_map('intval', preg_split('/[\s,]+/', $s['kb_exclude_ids']))) : array(),
        'manual'      => isset($s['kb_manual']) ? (string) $s['kb_manual'] : '',
        'top_k'       => !empty($s['kb_top_k']) ? max(1, min(8, (int) $s['kb_top_k'])) : 5,
    );
}

function hpb_ai_kb_delete_source($type, $id) {
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM " . hpb_ai_table_kb() . " WHERE source_type=%s AND source_id=%d", $type, (int) $id));
    if ($ids) {
        $in = implode(',', array_map('intval', $ids));
        $wpdb->query("DELETE FROM " . hpb_ai_table_kb_terms() . " WHERE chunk_id IN ({$in})");
        $wpdb->query("DELETE FROM " . hpb_ai_table_kb() . " WHERE id IN ({$in})");
    }
}

function hpb_ai_kb_store_chunks($type, $id, $title, $url, $chunks) {
    global $wpdb;
    hpb_ai_kb_delete_source($type, $id);
    $n = 0;
    foreach ($chunks as $i => $content) {
        $wpdb->insert(hpb_ai_table_kb(), array(
            'source_type' => $type, 'source_id' => (int) $id, 'chunk_index' => $i,
            'title' => mb_substr($title, 0, 255), 'url' => mb_substr($url, 0, 500),
            'content' => $content, 'updated_at' => current_time('mysql'),
        ));
        $chunk_id = (int) $wpdb->insert_id;
        // tiêu đề được tính trọng số gấp 3
        $terms = hpb_ai_kb_tokenize($title . ' ' . $title . ' ' . $title . ' ' . $content);
        $rows = array();
        foreach ($terms as $t => $tf) {
            $rows[] = $wpdb->prepare('(%s,%d,%d)', mb_substr($t, 0, 64), $chunk_id, min(65535, (int) $tf));
        }
        foreach (array_chunk($rows, 300) as $batch) {
            $wpdb->query("INSERT IGNORE INTO " . hpb_ai_table_kb_terms() . " (term, chunk_id, tf) VALUES " . implode(',', $batch));
        }
        $n++;
    }
    return $n;
}

/** Render nội dung 1 post thành text thuần (đi qua the_content để page builder xuất ra HTML thật). */
function hpb_ai_kb_post_text($post) {
    $raw = (string) $post->post_content;
    $html = '';
    // Một số shortcode page builder echo trực tiếp → gom vào buffer để không lọt ra JSON/AJAX
    ob_start();
    try {
        $html = apply_filters('the_content', $raw);
    } catch (\Throwable $e) {
        $html = '';
    }
    $html = ob_get_clean() . $html;
    $text = hpb_ai_kb_clean_html($html !== '' ? $html : strip_shortcodes($raw));
    // Bổ sung mô tả SEO / excerpt nếu có
    $extra = array();
    $desc = get_post_meta($post->ID, 'rank_math_description', true);
    if ($desc) { $extra[] = (string) $desc; }
    if (!empty($post->post_excerpt)) { $extra[] = wp_strip_all_tags($post->post_excerpt); }
    if ($extra) { $text = implode("\n", $extra) . "\n" . $text; }
    return $text;
}

function hpb_ai_kb_index_post_legacy($post_id) {
    $post = get_post($post_id);
    $cfg  = hpb_ai_kb_settings();
    if (!$post || $post->post_status !== 'publish' || !in_array($post->post_type, $cfg['post_types'], true) || in_array((int) $post_id, $cfg['exclude_ids'], true)) {
        hpb_ai_kb_delete_source('post', $post_id);
        return 0;
    }
    if (!empty($post->post_password)) { hpb_ai_kb_delete_source('post', $post_id); return 0; }
    $text = hpb_ai_kb_post_text($post);
    if (mb_strlen($text) < 40) { hpb_ai_kb_delete_source('post', $post_id); return 0; }
    $chunks = hpb_ai_kb_chunk($text);
    return hpb_ai_kb_store_chunks('post', $post_id, get_the_title($post), get_permalink($post), $chunks);
}

function hpb_ai_kb_index_manual() {
    $cfg = hpb_ai_kb_settings();
    $text = trim($cfg['manual']);
    if ($text === '') { hpb_ai_kb_delete_source('manual', 1); return 0; }
    $chunks = hpb_ai_kb_chunk($text, 600);
    return hpb_ai_kb_store_chunks('manual', 1, 'Kiến thức bổ sung', home_url('/'), $chunks);
}

/** Danh sách ID cần quét (dùng cho quét theo lô từ admin). */
function hpb_ai_kb_candidate_ids() {
    $cfg = hpb_ai_kb_settings();
    $ids = get_posts(array(
        'post_type' => $cfg['post_types'], 'post_status' => 'publish', 'posts_per_page' => -1,
        'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'post__not_in' => $cfg['exclude_ids'],
    ));
    return array_map('intval', $ids);
}

function hpb_ai_kb_truncate() {
    global $wpdb;
    $wpdb->query("TRUNCATE TABLE " . hpb_ai_table_kb_terms());
    $wpdb->query("TRUNCATE TABLE " . hpb_ai_table_kb());
}

function hpb_ai_kb_stats() {
    global $wpdb;
    $t = hpb_ai_table_kb();
    return array(
        'sources' => (int) $wpdb->get_var("SELECT COUNT(DISTINCT CONCAT(source_type,'-',source_id)) FROM {$t}"),
        'chunks'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t}"),
        'terms'   => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . hpb_ai_table_kb_terms()),
        'last'    => (string) get_option('hpb_ai_kb_last_build', ''),
    );
}

/* ------------------------------------------------------------------ */
/* Retrieval                                                            */
/* ------------------------------------------------------------------ */
/**
 * Tìm các đoạn kiến thức liên quan nhất tới câu hỏi.
 * @return array [ ['id','title','url','content','score'], ... ]
 */
function hpb_ai_kb_search($query, $limit = 5) {
    global $wpdb;
    $terms = hpb_ai_kb_tokenize($query);
    if (!$terms) { return array(); }

    $tt = hpb_ai_table_kb_terms();
    $N  = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . hpb_ai_table_kb());
    if ($N === 0) { return array(); }

    $keys = array_keys($terms);
    $ph   = implode(',', array_fill(0, count($keys), '%s'));
    $df_rows = $wpdb->get_results($wpdb->prepare("SELECT term, COUNT(*) AS df FROM {$tt} WHERE term IN ({$ph}) GROUP BY term", $keys), ARRAY_A);
    if (!$df_rows) { return array(); }

    $weights = array();
    foreach ($df_rows as $r) {
        $df  = (int) $r['df'];
        $idf = log(1 + $N / max(1, $df));
        $w   = $idf;
        if (strpos($r['term'], '_') !== false) { $w *= 2.2; }      // bigram: cụm từ khớp là tín hiệu mạnh
        elseif (strpos($r['term'], '~') === 0) { $w *= 0.6; }     // không dấu: yếu hơn
        $weights[$r['term']] = $w;
    }
    if (!$weights) { return array(); }

    $case = array();
    $args = array();
    foreach ($weights as $t => $w) { $case[] = 'WHEN %s THEN %f'; $args[] = $t; $args[] = $w; }
    $ph2  = implode(',', array_fill(0, count($weights), '%s'));
    $args = array_merge($args, array_keys($weights), array((int) ($limit * 3)));

    $sql = "SELECT chunk_id, SUM((1 + LN(tf)) * CASE term " . implode(' ', $case) . " ELSE 0 END) AS score
            FROM {$tt} WHERE term IN ({$ph2}) GROUP BY chunk_id ORDER BY score DESC LIMIT %d";
    $hits = $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A);
    if (!$hits) { return array(); }

    $ids = array_map(static function ($h) { return (int) $h['chunk_id']; }, $hits);
    $rows = $wpdb->get_results("SELECT id, title, url, content FROM " . hpb_ai_table_kb() . " WHERE id IN (" . implode(',', $ids) . ")", ARRAY_A);
    $by = array();
    foreach ($rows as $r) { $by[(int) $r['id']] = $r; }

    $out = array(); $per_source = array();
    foreach ($hits as $h) {
        $id = (int) $h['chunk_id'];
        if (!isset($by[$id])) { continue; }
        $key = $by[$id]['url'];
        $per_source[$key] = isset($per_source[$key]) ? $per_source[$key] + 1 : 1;
        if ($per_source[$key] > 2) { continue; } // tối đa 2 đoạn / trang để đa dạng nguồn
        $row = $by[$id]; $row['score'] = round((float) $h['score'], 3);
        $out[] = $row;
        if (count($out) >= $limit) { break; }
    }
    return $out;
}

/** Khối "TÀI LIỆU" đưa vào system prompt. */
function hpb_ai_kb_context_block($query, $limit = null) {
    $cfg = hpb_ai_kb_settings();
    $limit = $limit ? $limit : $cfg['top_k'];
    $hits = hpb_ai_kb_search($query, $limit);
    if (!$hits) { return ''; }
    $lines = array();
    foreach ($hits as $i => $h) {
        $lines[] = '[' . ($i + 1) . '] ' . $h['title'] . ' — ' . $h['url'] . "\n" . $h['content'];
    }
    return implode("\n\n", $lines);
}
