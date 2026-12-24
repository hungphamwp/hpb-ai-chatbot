<?php
if (!defined('ABSPATH')) exit;
function hpb_ai_provider_config($fallback=false){$s=hpb_ai_get_settings();return array('provider'=>$fallback?$s['fallback_provider']:$s['provider'],'model'=>$fallback?$s['fallback_model']:$s['model'],'key'=>$fallback?$s['fallback_key']:hpb_ai_chat_api_key(),'base'=>$fallback?$s['fallback_base_url']:$s['base_url']);}
function hpb_ai_provider_payload($config,$system,$messages,$stream){
    $p=$config['provider'];$key=$config['key'];$model=$config['model'];$headers=array('Content-Type'=>'application/json');$limit=(int)hpb_ai_get_settings()['max_tokens'];
    if($p==='gemini'){
        $url='https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).($stream?':streamGenerateContent?alt=sse':':generateContent');$headers['x-goog-api-key']=$key;$contents=array();
        foreach($messages as $m){$parts=array(array('text'=>$m['content']));if(!empty($m['image']))$parts[]=array('inline_data'=>array('mime_type'=>'image/jpeg','data'=>$m['image']));$contents[]=array('role'=>$m['role']==='assistant'?'model':'user','parts'=>$parts);}
        $body=array('system_instruction'=>array('parts'=>array(array('text'=>$system))),'contents'=>$contents,'generationConfig'=>array('maxOutputTokens'=>$limit,'temperature'=>0.2));if(strpos($model,'gemini-2.5-flash')===0)$body['generationConfig']['thinkingConfig']=array('thinkingBudget'=>0);
    }elseif($p==='claude'){
        $url='https://api.anthropic.com/v1/messages';$headers['x-api-key']=$key;$headers['anthropic-version']='2023-06-01';$mm=array();foreach($messages as $m){$content=array(array('type'=>'text','text'=>$m['content']));if(!empty($m['image']))$content[]=array('type'=>'image','source'=>array('type'=>'base64','media_type'=>'image/jpeg','data'=>$m['image']));$mm[]=array('role'=>$m['role'],'content'=>$content);}$body=array('model'=>$model,'system'=>$system,'messages'=>$mm,'max_tokens'=>$limit,'stream'=>$stream);
    }else{
        $url=rtrim($config['base']?:'https://api.openai.com/v1','/').'/chat/completions';$headers['Authorization']='Bearer '.$key;$mm=array(array('role'=>'system','content'=>$system));foreach($messages as $m){$content=$m['content'];if(!empty($m['image']))$content=array(array('type'=>'text','text'=>$m['content']),array('type'=>'image_url','image_url'=>array('url'=>'data:image/jpeg;base64,'.$m['image'])));$mm[]=array('role'=>$m['role'],'content'=>$content);}$body=array('model'=>$model,'messages'=>$mm,'max_tokens'=>$limit,'stream'=>$stream);if($stream)$body['stream_options']=array('include_usage'=>true);
    }
    return array($url,$headers,$body);
}
function hpb_ai_provider_call($config,$system,$messages,$emit=null){
    $result=array('text'=>'','error'=>'','status'=>0,'input_tokens'=>0,'output_tokens'=>0,'provider'=>$config['provider'],'model'=>$config['model']);
    if(!$config['key']||!$config['model']){$result['error']='not_configured';return $result;}
    $mock=apply_filters('hpb_ai_provider_result',null,$config,$system,$messages);if(is_array($mock)){if($emit&&!empty($mock['text']))$emit($mock['text']);return array_merge($result,$mock);}
    $stream=$emit&&function_exists('curl_init');list($url,$headers,$payload)=hpb_ai_provider_payload($config,$system,$messages,(bool)$stream);
    if(!wp_http_validate_url($url)||wp_parse_url($url,PHP_URL_SCHEME)!=='https'){$result['error']='invalid_endpoint';return $result;}
    $consume=function($data)use(&$result,$config,$emit){
        $text='';
        if($config['provider']==='gemini'){
            foreach($data['candidates'][0]['content']['parts']??array() as $part)if(empty($part['thought']))$text.=$part['text']??'';
            $usage=$data['usageMetadata']??array();$result['input_tokens']=$usage['promptTokenCount']??$result['input_tokens'];$result['output_tokens']=$usage['candidatesTokenCount']??$result['output_tokens'];
            if(in_array($data['candidates'][0]['finishReason']??'',array('SAFETY','PROHIBITED_CONTENT'),true))$result['error']='blocked';
        }elseif($config['provider']==='claude'){
            $text=$data['delta']['text']??'';foreach($data['content']??array() as $block)$text.=$block['text']??'';
            $usage=$data['usage']??($data['message']['usage']??array());$result['input_tokens']=$usage['input_tokens']??$result['input_tokens'];$result['output_tokens']=$usage['output_tokens']??$result['output_tokens'];
        }else{$text=$data['choices'][0]['delta']['content']??($data['choices'][0]['message']['content']??'');$result['input_tokens']=$data['usage']['prompt_tokens']??$result['input_tokens'];$result['output_tokens']=$data['usage']['completion_tokens']??$result['output_tokens'];}
        if(isset($data['error']))$result['error']='provider_error';
        if($text!==''){$result['text'].=$text;if($emit)$emit($text);}
    };
    if($stream){
        $buffer='';$ch=curl_init($url);$hh=array();foreach($headers as $k=>$v)$hh[]=$k.': '.$v;
        curl_setopt_array($ch,array(CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>wp_json_encode($payload),CURLOPT_HTTPHEADER=>$hh,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>22,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>function($curl,$chunk)use(&$buffer,$consume){
            if(connection_aborted())return 0;$buffer.=$chunk;while(($pos=strpos($buffer,"\n"))!==false){$line=trim(substr($buffer,0,$pos));$buffer=substr($buffer,$pos+1);if(strpos($line,'data:')===0){$data=json_decode(trim(substr($line,5)),true);if(is_array($data))$consume($data);}}if(strlen($buffer)>1048576)return 0;return strlen($chunk);
        }));curl_exec($ch);$result['status']=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$errno=curl_errno($ch);curl_close($ch);if($errno)$result['error']=connection_aborted()?'cancelled':($errno===28?'timeout':'network');
    }else{
        $response=wp_safe_remote_post($url,array('timeout'=>22,'redirection'=>0,'headers'=>$headers,'body'=>wp_json_encode($payload),'limit_response_size'=>1048576));
        if(is_wp_error($response)){$result['error']='network';return $result;}$result['status']=(int)wp_remote_retrieve_response_code($response);$data=json_decode(wp_remote_retrieve_body($response),true);if(is_array($data))$consume($data);
    }
    if($result['status']===429)$result['error']='provider_quota';elseif($result['status']>=500)$result['error']='provider_unavailable';elseif($result['status']!==200&&!$result['error'])$result['error']='provider_auth_or_request';
    if(!$result['error']&&trim($result['text'])==='')$result['error']='empty_response';return $result;
}
/** $sid: mã phiên chat (để kịch bản dự phòng chuyển nhân viên đúng phiên). $use_fallback=false: trả nguyên lỗi, dùng cho màn Kiểm thử AI. */
function hpb_ai_chat_generate($system,$messages,$emit=null,$sid=0,$use_fallback=true){
    $primary=hpb_ai_provider_config();$fallback=hpb_ai_provider_config(true);$result=null;
    foreach(array($primary,$fallback) as $i=>$cfg){
        if($i&&(!$cfg['provider']||!$cfg['key']||!$cfg['model']))break;
        $circuit='hpb_ai_cb_'.md5($cfg['provider'].$cfg['model']);if(get_transient($circuit)){$result=array('text'=>'','error'=>'circuit_open','status'=>503,'input_tokens'=>0,'output_tokens'=>0,'provider'=>$cfg['provider'],'model'=>$cfg['model']);continue;}
        $result=hpb_ai_provider_call($cfg,$system,$messages,$emit);
        if(!$result['error']){delete_transient($circuit);update_option('hpb_ai_health',array('state'=>'ok','at'=>hpb_ai_now()),false);return $result;}
        if($result['text']!==''||$result['error']==='cancelled')break;
        if(in_array($result['error'],array('network','provider_unavailable'),true)) {usleep(300000);$result=hpb_ai_provider_call($cfg,$system,$messages,$emit);if(!$result['error'])return $result;}
        if(in_array($result['error'],array('provider_quota','provider_unavailable','network','timeout'),true))set_transient($circuit,1,60);
        if($result['text']!=='')break;
    }
    update_option('hpb_ai_health',array('state'=>'degraded','at'=>hpb_ai_now()),false);if($use_fallback)$result=hpb_ai_fallback_result($result,$messages,$emit,$sid);return $result;
}
