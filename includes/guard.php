<?php
if (!defined('ABSPATH')) exit;
/** Reject only unequivocal abuse/flooding; URLs, names, languages and uncertain text are not spam. */
function hpb_ai_guard_check($text,$session,$recent=array()){
    $s=hpb_ai_get_settings();$r=array('flag'=>'','reply'=>'','locked'=>false);if(!$s['guard_enabled'])return $r;
    if(($session['status']??'')==='spam')return array('flag'=>'locked','reply'=>'Phiên này đã được khóa. Bạn có thể yêu cầu nhân viên hỗ trợ.','locked'=>true);
    $t=mb_strtolower(trim($text));$flag='';
    if(preg_match('/(.)\1{19,}/u',$t))$flag='flood';
    $blocked=preg_split('/[\r\n,]+/', $s['guard_block_words']);
    $blocked=array_merge(array('địt mẹ mày','đụ mẹ mày','fuck you'),$blocked);
    foreach($blocked as $phrase){$phrase=trim(mb_strtolower($phrase));if(mb_strlen($phrase)>=3&&preg_match('/(?<![\pL\pN])'.preg_quote($phrase,'/').'(?![\pL\pN])/u',$t)){$flag='abuse';break;}}
    if(count($recent)>=3&&count(array_filter(array_slice($recent,-3),function($x)use($t){return mb_strtolower(trim($x))===$t;}))===3)$flag='repeat';
    if($flag){$r['flag']=$flag;$r['reply']='Mình đã nhận tin. Bạn vui lòng mô tả nhu cầu cụ thể; nếu cần, hãy chọn gặp chuyên viên.';}
    // A machine heuristic never permanently locks a visitor. Staff can explicitly block confirmed spam.
    return $r;
}
