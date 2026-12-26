/* Hộp thư kiểu Zalo: danh sách khách bên trái, khung chat cao hết màn hình bên phải. admin.js gọi window.hpbAiInbox(ctx). */
(()=>{'use strict';
const MAU=['Dạ em chào anh/chị, em có thể hỗ trợ gì cho mình ạ?','Anh/chị cho em xin số điện thoại hoặc Zalo, em gọi tư vấn kỹ hơn nhé.','Anh/chị chờ em 1 chút, em kiểm tra rồi trả lời ngay ạ.','Dạ em cảm ơn anh/chị, cần gì thêm cứ nhắn em nhé!'];
const kho={get(k,d){try{return JSON.parse(localStorage.getItem('hpb_ai_'+k))??d}catch(e){return d}},set(k,v){try{localStorage.setItem('hpb_ai_'+k,JSON.stringify(v))}catch(e){}}};
const luc=s=>new Date(String(s||'').replace(' ','T')+'Z');
const gio=d=>d.toLocaleTimeString('vi-VN',{hour:'2-digit',minute:'2-digit'});
const homNay=d=>d.toDateString()===new Date().toDateString();
const ngay=d=>{const q=new Date();q.setDate(q.getDate()-1);return homNay(d)?'Hôm nay':d.toDateString()===q.toDateString()?'Hôm qua':d.toLocaleDateString('vi-VN',{day:'2-digit',month:'2-digit',year:'numeric'})};
const gon=d=>{const p=(Date.now()-d)/60000;return p<1?'Vừa xong':p<60?Math.floor(p)+' phút':homNay(d)?gio(d):d.toLocaleDateString('vi-VN',{day:'2-digit',month:'2-digit'})};
const MODE={waiting:'Chờ tiếp nhận',human:'Bạn đang trả lời',ai:'AI đang trả lời',closed:'Đã kết thúc'};
const KENH={fb:['Messenger','<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="#0a7cff" d="M12 0C5.24 0 0 4.952 0 11.64c0 3.499 1.434 6.521 3.769 8.61a.96.96 0 0 1 .323.683l.065 2.135a.96.96 0 0 0 1.347.85l2.381-1.053a.96.96 0 0 1 .641-.046A13 13 0 0 0 12 23.28c6.76 0 12-4.952 12-11.64S18.76 0 12 0m6.806 7.44c.522-.03.971.567.63 1.094l-4.178 6.457a.707.707 0 0 1-.977.208l-3.87-2.504a.44.44 0 0 0-.49.007l-4.363 3.01c-.637.438-1.415-.317-.995-.966l4.179-6.457a.706.706 0 0 1 .977-.21l3.87 2.505c.15.097.344.094.491-.007l4.362-3.008a.7.7 0 0 1 .364-.13"/></svg>'],oa:['Zalo OA','<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><rect width="24" height="24" rx="7" fill="#0068ff"/><g transform="translate(3 3) scale(.75)"><path fill="#fff" d="M12.49 10.2722v-.4496h1.3467v6.3218h-.7704a.576.576 0 01-.5763-.5729l-.0006.0005a3.273 3.273 0 01-1.9372.6321c-1.8138 0-3.2844-1.4697-3.2844-3.2823 0-1.8125 1.4706-3.2822 3.2844-3.2822a3.273 3.273 0 011.9372.6321l.0006.0005zM6.9188 7.7896v.205c0 .3823-.051.6944-.2995 1.0605l-.03.0343c-.0542.0615-.1815.206-.2421.2843L2.024 14.8h4.8948v.7682a.5764.5764 0 01-.5767.5761H0v-.3622c0-.4436.1102-.6414.2495-.8476L4.8582 9.23H.1922V7.7896h6.7266zm8.5513 8.3548a.4805.4805 0 01-.4803-.4798v-7.875h1.4416v8.3548H15.47zM20.6934 9.6C22.52 9.6 24 11.0807 24 12.9044c0 1.8252-1.4801 3.306-3.3066 3.306-1.8264 0-3.3066-1.4808-3.3066-3.306 0-1.8237 1.4802-3.3044 3.3066-3.3044zm-10.1412 5.253c1.0675 0 1.9324-.8645 1.9324-1.9312 0-1.065-.865-1.9295-1.9324-1.9295s-1.9324.8644-1.9324 1.9295c0 1.0667.865 1.9312 1.9324 1.9312zm10.1412-.0033c1.0737 0 1.945-.8707 1.945-1.9453 0-1.073-.8713-1.9436-1.945-1.9436-1.0753 0-1.945.8706-1.945 1.9436 0 1.0746.8697 1.9453 1.945 1.9453z"/></g></svg>']};
const svg=p=>'<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+p+'</svg>';

window.hpbAiInbox=function(ctx,openId){
const {main,el,api,cfg,toast,confirmDialog,download,alive}=ctx;
const seen=kho.get('seen',{}),drafts={};let cur=0,mode='',lastId=0,rows=[],page=1,total=0,filter='',q='',data=null,lastDay='',lastRole='',pending=null,quote=null,online=false,busy=false,ticket=0,listTicket=0,first=true;
const icon=(p,label,cls='hz-ic')=>{const b=el('button',cls);b.type='button';b.innerHTML=svg(p);b.title=label;b.setAttribute('aria-label',label);return b};
const name=s=>(s.customer_name||'').trim()||'Khách #'+s.id;
document.body.classList.add('hz-on');

const box=el('div','hz'),left=el('aside','hz-l'),right=el('section','hz-r');box.append(left,right);main.replaceChildren(box);
const fit=()=>{if(!alive()){removeEventListener('resize',fit);return}box.style.height=Math.max(420,innerHeight-(box.getBoundingClientRect().top+scrollY)-14)+'px'};addEventListener('resize',fit);

/* ---- cột trái ---- */
const search=el('input','hz-q');search.type='search';search.placeholder='Tìm tên, số điện thoại, nội dung';search.setAttribute('aria-label','Tìm khách');
const tabs=el('div','hz-tabs');[['','Tất cả'],['waiting','Chờ'],['human','Đang trả lời'],['ai','AI'],['closed','Xong']].forEach(([v,l])=>{const b=el('button',v===filter?'on':'',l);b.type='button';b.onclick=()=>{filter=v;page=1;[...tabs.children].forEach(x=>x.classList.toggle('on',x===b));load()};tabs.append(b)});
const list=el('div','hz-list');left.append(search,tabs,list);
let st;search.oninput=()=>{clearTimeout(st);st=setTimeout(()=>{q=search.value.trim();page=1;load()},300)};

function unread(s){return !!(s.last&&s.last.role==='user'&&s.last.id>(seen[s.id]||0)&&s.mode!=='closed'&&Number(s.id)!==cur)}
function drawList(){
 const top=list.scrollTop;list.replaceChildren();
 if(!rows.length)list.append(el('p','hz-none',q||filter?'Không có khách phù hợp.':'Khách nhắn trên website sẽ hiện ở đây.'));
 rows.forEach(s=>{const b=el('button','hz-it'+(Number(s.id)===cur?' on':'')+(unread(s)?' new':''));b.type='button';
  const av=el('span','hz-av m-'+s.mode,s.customer_name?s.customer_name.trim().split(/\s+/).pop()[0].toUpperCase():String(s.id).slice(-3));
  const t=el('span','hz-t'),a=el('b','',name(s)),l=s.last,pre=!l?'':l.role==='agent'?'Bạn: ':l.role==='assistant'?'AI: ':'';
  t.append(a,el('small','',l?pre+(l.image?'📷 ':'')+l.text:(s.first_query||'Chưa có tin nhắn')));
  const e=el('span','hz-e');e.append(el('time','',gon(luc(l?l.at:s.updated_at))));if(s.mode==='waiting')e.append(el('i','w','Chờ'));else if(unread(s))e.append(el('i','dot'));
  if(KENH[s.channel]){const k=el('span','hz-k');k.innerHTML=KENH[s.channel][1];k.title=KENH[s.channel][0];av.append(k)}
  b.append(av,t,e);b.onclick=()=>open(s.id);list.append(b)});
 if(page*25<total){const m=el('button','hz-more','Xem thêm');m.type='button';m.onclick=()=>{page++;load(true)};list.append(m)}
 list.scrollTop=top;
 const n=rows.filter(unread).length;document.title=(n?'('+n+') ':'')+document.title.replace(/^\(\d+\) /,'');
}
async function load(){
 const tk=++listTicket;let all=[];
 for(let p=1;p<=page;p++){const d=await api(`inbox?page=${p}&mode=${filter}&q=${encodeURIComponent(q)}`);if(tk!==listTicket||!alive())return;all=all.concat(d.rows);total=d.total}
 const old=new Map(rows.map(s=>[Number(s.id),s.last?.id||0]));
 if(!first&&!q&&!filter&&all.some(s=>s.last&&s.last.role==='user'&&s.last.id>(old.get(Number(s.id))||0)&&Number(s.id)!==cur))ting();
 const ids=new Set();rows=all.filter(s=>!ids.has(s.id)&&ids.add(s.id));first=false;drawList();
}
let ac;function ting(){try{ac=ac||new AudioContext();if(ac.state!=='running')return;[660,880].forEach((f,i)=>{const o=ac.createOscillator(),g=ac.createGain(),t=ac.currentTime+i*.12;o.frequency.value=f;g.gain.setValueAtTime(.08,t);g.gain.exponentialRampToValueAtTime(.001,t+.22);o.connect(g).connect(ac.destination);o.start(t);o.stop(t+.24)})}catch(e){}}
box.addEventListener('pointerdown',()=>{try{ac=ac||new AudioContext();ac.resume()}catch(e){}},{once:true});

/* ---- khung chat ---- */
function blank(){right.replaceChildren();const d=el('div','hz-blank');d.append(el('b','','Chọn 1 khách để trả lời'),el('span','','Enter để gửi, Shift + Enter để xuống dòng. Dán hoặc kéo ảnh vào khung chat là gửi được.'));right.append(d)}
let msgs,input,head,chips,prev,sendB;const tt=window.hpbAiTTAdmin?window.hpbAiTTAdmin({el,api,toast,cuon:()=>toEnd(),cur:()=>cur,kenh:()=>data?.session?.channel||'',reply:()=>{const q=quote;quote=null;drawPrev();return q},xong:async()=>{await poll();toEnd();load().catch(()=>{})}}):null;
function linkify(node,text){String(text).split(/(https?:\/\/[^\s<>"']+)/g).forEach((x,i)=>{if(i%2){const tail=(x.match(/[.,;:!?)]+$/)||[''])[0],u=tail?x.slice(0,-tail.length):x,a=el('a','',u);a.href=u;a.target='_blank';a.rel='noopener noreferrer';node.append(a,tail)}else node.append(x)})}
const atEnd=()=>msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight<120,toEnd=()=>{msgs.scrollTop=msgs.scrollHeight};
async function picture(id,holder){try{const a=await api('attachment?id='+id),stick=atEnd(),i=el('img');i.alt='Ảnh trong hội thoại';i.onload=()=>{if(stick)toEnd()};i.src=a.data;const l=el('a');l.href=a.data;l.download='anh-'+id+'.jpg';l.title='Bấm để tải ảnh';l.append(i);holder.replaceChildren(l)}catch(e){holder.textContent='Không tải được ảnh'}}
const tomTat=m=>(m.image||m.attachment_id?'📷 ':'')+(m.text??m.content);
const ten=r=>r==='user'?name(data.session):r==='assistant'?'AI':'Bạn';
function toi(id){const n=msgs.querySelector('[data-id="'+id+'"]');if(!n)return;n.scrollIntoView({block:'center',behavior:'smooth'});n.classList.add('sang');setTimeout(()=>n.classList.remove('sang'),1400)}
function trich(m){quote=m;drawPrev();input.focus()}
function thuhoi(row){const b=row.querySelector('.hz-b'),t=b.querySelector('time');b.replaceChildren(el('p','','Tin nhắn đã được thu hồi'),t);row.classList.add('thu');row.querySelector('.hz-nut')?.remove()}
function add(m){
 const d=luc(m.created_at),k=d.toDateString();if(k!==lastDay){msgs.append(el('div','hz-day',ngay(d)));lastDay=k;lastRole=''}
 if(m.role==='system'){msgs.append(el('div','hz-sys',m.content));lastRole='';return}
 const mine=m.role!=='user',row=el('div','hz-m '+(mine?'me ':'')+m.role+(lastRole===m.role?' tiep':''));lastRole=m.role;row.dataset.id=m.id;const xoa=m.state==='recalled';if(xoa)row.classList.add('thu');
 const b=el('div','hz-b');if(m.quote&&!xoa){const c=el('button','hz-trich');c.type='button';c.append(el('b','',ten(m.quote.role)),el('span','',tomTat(m.quote)));c.onclick=()=>toi(m.quote.id);b.append(c)}if(m.attachment_id){const h=el('div','hz-img','Đang tải ảnh…');b.append(h);picture(m.attachment_id,h)}
 if(tt&&m.sticker&&!xoa){b.append(tt.anh(m.sticker));row.classList.add('co-st')}else if(!(m.attachment_id&&m.content==='Đã gửi 1 ảnh')){const p=el('p');linkify(p,m.content);b.append(p)}
 if(m.sources?.length){const s=el('details');s.append(el('summary','','Nguồn AI dùng'));m.sources.forEach(x=>s.append(el('small','',x.title)));b.append(s)}
 b.append(el('time','',(m.role==='assistant'?'AI · ':'')+gio(d)+(m.state==='edited'?' · đã sửa':'')));row.append(b);
 if(!xoa){const nut=el('div','hz-nut'),tl=icon('<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v4"/>','Trả lời tin này');tl.onclick=()=>trich(m);const sc=icon('<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a1 1 0 0 1 1-1h10"/>','Sao chép');sc.onclick=()=>navigator.clipboard?.writeText(m.content).then(()=>toast('Đã sao chép'),()=>{});nut.append(tl,sc);
  if(m.role==='agent'){const th=icon('<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>','Thu hồi với khách');const id=cur;th.onclick=()=>confirmDialog('Thu hồi tin này? Khách sẽ thấy dòng "Tin nhắn đã được thu hồi".',async()=>{await api('inbox-recall',{id,message_id:m.id});thuhoi(row);load().catch(()=>{})});nut.append(th)}
  row.append(nut);b.ondblclick=()=>trich(m);if(tt){tt.nut(nut,b,m);tt.pill(b,m.react);row.dataset.cx=m.react?m.react.user+'|'+m.react.agent:''}}
 msgs.append(row);
}
function put(list){list.forEach(m=>{if(m.id>lastId){add(m);lastId=m.id}});seen[cur]=Math.max(seen[cur]||0,lastId);kho.set('seen',Object.fromEntries(Object.entries(seen).slice(-400)))}

function drawHead(){
 const s=data.session;head.replaceChildren();
 const back=icon('<path d="M15 18l-6-6 6-6"/>','Về danh sách','hz-ic hz-back');back.onclick=()=>{keep();cur=0;box.classList.remove('open');blank();drawList()};
 const who=el('div','hz-who');who.append(el('b','',name(s)));const sub=el('small');sub.append(el('i','m-'+mode,MODE[mode]||mode));sub.append(KENH[s.channel]?el('span','',KENH[s.channel][0]):el('span',online?'hz-on1':'',online?'Đang online':'Đã rời trang'));
 if(s.customer_phone){const a=el('a','',s.customer_phone);a.href='tel:'+s.customer_phone;const z=el('a','','Mở Zalo');z.href='https://zalo.me/'+s.customer_phone.replace(/\D/g,'').replace(/^84/,'0');z.target='_blank';z.rel='noopener';sub.append(a,z)}
 if(s.customer_email)sub.append(el('span','',s.customer_email));who.append(sub);
 const act=el('div','hz-act'),nut=(t,a,c='')=>{const b=el('button','hz-btn '+c,t);b.type='button';b.onclick=()=>run(a);return b};
 if(mode==='human'){act.append(nut('Trả về AI','ai'),nut('Kết thúc','close','an'))}else if(mode==='closed')act.append(nut('Mở lại','claim','pri'));else act.append(nut('Tiếp nhận','claim','pri'));
 const more=el('details','hz-menu'),sum=el('summary');sum.innerHTML=svg('<circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/>');sum.setAttribute('aria-label','Thêm thao tác');const pop=el('div');more.append(sum,pop);
 const lb=el('label','','Người phụ trách'),sel=el('select');sel.append(el('option','','Chưa phân công'));sel.firstChild.value='';data.agents.forEach(a=>{const o=el('option','',a.name);o.value=a.id;o.selected=Number(s.assigned_to)===Number(a.id);sel.append(o)});sel.onchange=()=>sel.value&&run('assign',{agent_id:Number(sel.value)});lb.append(sel);
 const it=(t,f,c='')=>{const b=el('button',c,t);b.type='button';b.onclick=()=>{more.open=false;Promise.resolve(f()).catch(e=>toast(e.message,true))};return b};
 pop.append(lb);if(mode!=='closed')pop.append(it('Kết thúc hội thoại',()=>run('close')));
 pop.append(it('Tải hội thoại (JSON)',async()=>download(await api('thread?id='+cur),'conversation-'+cur+'.json')));
 if(cfg.canManage)pop.append(it('Xóa hội thoại',()=>confirmDialog('Xóa toàn bộ hội thoại và dữ liệu khách này?',()=>run('delete')),'del'));
 act.append(more);head.append(back,who,act);
}
async function run(action,extra={}){const id=cur;try{const d=await api('action',{id,action,...extra});if(action==='delete'){cur=0;box.classList.remove('open');blank();toast('Đã xóa hội thoại')}else if(id===cur){data=d;mode=d.session.mode;put(d.messages);drawHead();toEnd()}await load()}catch(e){toast(e.message,true)}}
function keep(){if(cur&&input)drafts[cur]=input.value}
function grow(){input.style.height='auto';input.style.height=Math.min(input.scrollHeight,180)+'px';sendB.disabled=busy||(!input.value.trim()&&!pending)}
function drawPrev(){prev.replaceChildren();const bo=(t,f)=>{const x=el('button','',t);x.type='button';x.onclick=()=>{f();drawPrev();grow();input.focus()};return x};
 if(quote){const q=el('div','hz-dang'),t=el('div');t.append(el('b','','Trả lời '+ten(quote.role)),el('span','',tomTat(quote)));q.append(t,bo('Bỏ',()=>quote=null));prev.append(q)}
 if(pending){const q=el('div','hz-dang'),i=el('img');i.src=URL.createObjectURL(pending);i.alt='Ảnh sắp gửi';q.append(i,bo('Bỏ ảnh',()=>pending=null));prev.append(q)}}
function choose(f){if(!f)return;if(!/^image\/(jpeg|png|webp)$/.test(f.type)){toast('Chỉ gửi được ảnh JPG, PNG hoặc WebP.',true);return}if(f.size>6291456){toast('Ảnh tối đa 6 MB.',true);return}pending=f;drawPrev();grow();input.focus()}
function drawChips(){chips.replaceChildren();kho.get('mau',MAU).forEach(t=>{const b=el('button','',t.length>34?t.slice(0,32)+'…':t);b.type='button';b.title=t;b.onclick=()=>{input.value=(input.value.trim()?input.value.trimEnd()+' ':'')+t;grow();input.focus()};chips.append(b)});
 const e=el('button','sua','Sửa câu mẫu');e.type='button';e.onclick=()=>{const t=el('textarea');t.value=kho.get('mau',MAU).join('\n');t.className='hz-sua';const p=el('div','hz-suabox');p.append(el('small','','Mỗi dòng là 1 câu mẫu, lưu trên trình duyệt này.'),t);const ok=el('button','hz-btn pri','Lưu');ok.type='button';ok.onclick=()=>{const v=t.value.split('\n').map(x=>x.trim()).filter(Boolean).slice(0,12);kho.set('mau',v.length?v:MAU);drawChips()};p.append(ok);chips.replaceChildren(p);t.focus()};chips.append(e)}
async function send(){
 const text=input.value.trim(),img=pending,q=quote,id=cur;if(busy||(!text&&!img))return;busy=true;
 const ghost=el('div','hz-m me agent gui'),b=el('div','hz-b');if(img)b.append(prev.querySelector('img')||'');if(text)b.append(el('p','',text));b.append(el('time','','Đang gửi…'));ghost.append(b);msgs.append(ghost);
 input.value='';drafts[id]='';pending=null;quote=null;drawPrev();grow();toEnd();
 try{
  if(img){const f=new FormData();f.append('id',id);f.append('text',text);f.append('image',img);if(q)f.append('reply_to',q.id);const u=cfg.api+'inbox-image',r=await fetch(u,{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':cfg.nonce},body:f}),d=await r.json();if(!r.ok)throw new Error(d.message||'Không gửi được ảnh.')}
  else await api('action',{id,action:'reply',text,reply_to:q?q.id:0});
  ghost.remove();if(id===cur){await poll();toEnd()}load().catch(()=>{});
 }catch(e){ghost.remove();toast('Chưa gửi được: '+e.message,true);if(id===cur){if(!input.value)input.value=text;quote=q;pending=img;drawPrev()}else drafts[id]=text}
 finally{busy=false;if(input){grow();if(id===cur)input.focus()}}
}
async function open(id){
 keep();cur=Number(id);const tk=++ticket;box.classList.add('open');drawList();
 const d=await api('thread?id='+id).catch(e=>{toast(e.message,true);return null});if(!d||tk!==ticket||!alive())return;
 data=d;mode=d.session.mode;lastId=0;lastDay='';lastRole='';pending=null;quote=null;online=false;
 head=el('header','hz-h');msgs=el('div','hz-ms');msgs.setAttribute('role','log');msgs.setAttribute('aria-label','Tin nhắn');chips=el('div','hz-chips');prev=el('div','hz-prev');
 const form=el('form','hz-f');input=el('textarea');input.rows=1;input.maxLength=5000;input.placeholder='Nhập tin nhắn cho '+name(d.session);input.setAttribute('aria-label','Tin nhắn');input.value=drafts[cur]||'';
 const file=el('input');file.type='file';file.accept='image/jpeg,image/png,image/webp';file.hidden=true;file.onchange=()=>{choose(file.files[0]);file.value=''};
 const pic=icon('<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="M4 18l5-5 4 4 3-3 5 4"/>','Gửi ảnh');pic.onclick=()=>file.click();
 sendB=icon('<path d="M4 11.500L20 4l-6.500 16-3-6.500z"/>','Gửi','hz-send');sendB.type='submit';
 input.oninput=grow;input.onkeydown=e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();send()}else if(e.key==='Escape'&&quote){quote=null;drawPrev()}};input.onpaste=e=>{const f=[...(e.clipboardData?.files||[])].find(x=>x.type.startsWith('image/'));if(f){e.preventDefault();choose(f)}};
 form.onsubmit=e=>{e.preventDefault();send()};form.append(file,pic,input,sendB);const gan=()=>{if(tt)tt.khung(form,input)};
 right.replaceChildren(head,msgs,chips,prev,form);gan();drawHead();drawChips();put(d.messages);toEnd();grow();drawList();poll().catch(()=>{});if(matchMedia('(min-width:783px)').matches)input.focus();
}
right.addEventListener('dragover',e=>{if(cur)e.preventDefault()});right.addEventListener('drop',e=>{if(cur){e.preventDefault();choose(e.dataTransfer.files[0])}});
async function poll(){const id=cur;if(!id||!msgs)return;const d=await api(`inbox-new?id=${id}&after=${lastId}&seen=${document.hidden?0:1}`);if(id!==cur)return;const stick=atEnd();if(d.messages.length){put(d.messages);if(stick)toEnd();if(document.hidden&&d.messages.some(m=>m.role==='user'))ting()}(d.changed||[]).forEach(m=>{const r=msgs.querySelector('[data-id="'+m.id+'"]');if(!r)return;if(m.state==='recalled'){if(!r.classList.contains('thu'))thuhoi(r)}else{const p=r.querySelector('.hz-b>p');if(p&&p.textContent!==m.content){p.replaceChildren();linkify(p,m.content)}}});if(tt)tt.state(d.tt,msgs);if(d.mode!==mode||d.online!==online){online=d.online;mode=d.mode;data.session.mode=mode;drawHead()}}
let n=0,run2=false;const timer=setInterval(async()=>{if(!alive()){clearInterval(timer);document.body.classList.remove('hz-on');return}if(run2||(document.hidden&&n++%3))return;run2=true;try{if(!busy)await poll();if(n++%2===0)await load()}catch(e){}finally{run2=false}},3000);
blank();fit();
return load().then(()=>{fit();if(openId)return open(openId);if(matchMedia('(min-width:783px)').matches&&rows.length){const s=rows.find(x=>x.mode==='waiting')||rows.find(unread)||rows[0];return open(s.id)}});
};
})();
