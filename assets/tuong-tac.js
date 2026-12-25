/* Tương tác kiểu Zalo/Messenger: cảm xúc, sticker, emoji, vuốt để trả lời, thu hồi, đã xem, đang soạn tin.
   chat.js gọi window.hpbAiTT(ctx) cho khách; inbox.js gọi window.hpbAiTTAdmin(ctx) cho nhân viên. */
(()=>{'use strict';
const C=window.hpbAiTTConfig||{emojis:[],stickers:[],base:''};
const EMO='😀 😄 😁 😆 😅 😂 🤣 😊 😇 🙂 😉 😍 🥰 😘 😋 😜 🤗 🤔 😎 🥳 😮 😱 😢 😭 😤 😡 😴 🤒 👍 👎 👌 👏 🙏 💪 🤝 👋 ✌️ 🫶 ❤️ 💜 💙 💯 🔥 ✨ 🎉 🎁 🎄 🌹 ⭐ ✅ ❌ ⏰ 📞 📍 💰 🛒 🚚 📷'.split(' ');
const EN={'❤️':'Love','👍':'Like','😆':'Haha','😮':'Wow','😢':'Sad','😡':'Angry'},VI={'❤️':'Yêu thích','👍':'Thích','😆':'Haha','😮':'Ngạc nhiên','😢':'Buồn','😡':'Phẫn nộ'};
const ve=p=>'<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+p+'</svg>';
const I={cuoi:'<circle cx="12" cy="12" r="9"/><path d="M8.500 14.500q3.500 3.500 7 0"/><path d="M9 9.500v.6M15 9.500v.6" stroke-width="2.600"/>',tra:'<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v4"/>',tim:'<path d="M12 20s-7.500-4.600-7.500-10A4.300 4.300 0 0 1 12 7.300 4.300 4.300 0 0 1 19.500 10c0 5.400-7.500 10-7.500 10z"/>',them:'<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3"/>'};
const N=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n};
const nut=(cls,label,html)=>{const b=N('button',cls);b.type='button';b.setAttribute('aria-label',label);b.title=label;b.innerHTML=html;return b};
const src=id=>C.base+encodeURIComponent(id)+'.webp?v='+(C.v||'');
const tenSt=id=>(C.stickers.find(s=>s.id===id)||{}).name||id;
function anh(id){const i=N('img','tt-sticker');i.src=src(id);i.alt='Sticker '+tenSt(id);i.width=i.height=150;i.draggable=false;i.dataset.d=id.replace('meo-','');return i}
function pill(bubble,r,mine){
 bubble.querySelector(':scope>.tt-pill')?.remove();const ds=[r?.user,r?.agent].filter(Boolean);bubble.classList.toggle('tt-co',!!ds.length);if(!ds.length)return null;
 const p=N('button','tt-pill',[...new Set(ds)].join(''));p.type='button';if(ds.length>1)p.append(N('span','',String(ds.length)));p.setAttribute('aria-label',(mine?'Bỏ hoặc đổi cảm xúc: ':'Cảm xúc: ')+ds.join(' '));bubble.append(p);return p}
/* bảng sticker + emoji dùng chung */
function bang(chon,them,t){
 const p=N('div','tt-bang');p.hidden=true;const tab=N('div','tt-tab'),o=N('div','tt-o');let xong='';
 const mo=k=>{if(xong===k)return;xong=k;[...tab.children].forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.k===k)));o.className='tt-o '+(k==='em'?'tt-em':'tt-st');o.replaceChildren();o.scrollTop=0;
  if(k!=='em')C.stickers.filter(s=>s.bo===k).forEach(s=>{const b=nut('',s.name,'');const i=anh(s.id);i.alt='';i.width=i.height=84;b.append(i);b.onclick=()=>{p.hidden=true;chon(s.id)};o.append(b)});
  else EMO.forEach(e=>{const b=N('button','',e);b.type='button';b.onclick=()=>them(e);o.append(b)})};
 [['ngua',t('Ngựa con','Pony')],['meo',t('Mèo con','Kitten')],['em',t('Biểu cảm','Emoji')]].forEach(([k,n])=>{const b=N('button','',n);b.type='button';b.dataset.k=k;b.onclick=()=>mo(k);tab.append(b)});
 p.append(tab,o);p.mo=()=>{p.hidden=!p.hidden;[t('Ngựa con','Pony'),t('Mèo con','Kitten'),t('Biểu cảm','Emoji')].forEach((n,k)=>{tab.children[k].textContent=n});if(!p.hidden&&!xong)mo('ngua')};return p}
function chen(input,e){const a=input.selectionStart??input.value.length,b=input.selectionEnd??a;if(input.maxLength>0&&input.value.length+e.length>input.maxLength)return;input.value=input.value.slice(0,a)+e+input.value.slice(b);input.setSelectionRange(a+e.length,a+e.length);input.dispatchEvent(new Event('input',{bubbles:true}))}
function hangCamXuc(chon,dang,t){const h=N('div','tt-hang');C.emojis.forEach(e=>{const b=N('button','',e);b.type='button';b.setAttribute('aria-label',t(VI[e],EN[e]));b.setAttribute('aria-pressed',String(e===dang));b.onclick=()=>chon(e===dang?'':e);h.append(b)});return h}
const goTin=fn=>{let luc=0;return()=>{if(Date.now()-luc>4000){luc=Date.now();fn()}}};

/* ── Khách ── */
window.hpbAiTT=function(x){
 const {root,win,body,input,api,t}=x,form=input.form,tin=new WeakMap();let menu=null,seen=0,go=false,dongGo=null;
 root.classList.add('hc-tt');
 const gui=(viec,d={})=>api('tuong-tac',{session_id:x.session().id,viec,...d});
 const dong=()=>{if(menu){menu.remove();menu=null}};
 async function tha(m,e){dong();const cu=m.react,b=bubbleOf(m);const dat=r=>{m.react=r&&(r.user||r.agent)?r:null;if(b?.isConnected)noiPill(b,m)};
  dat({user:e,agent:cu?.agent||''});if(e&&b){const f=N('span','tt-bay',e);b.append(f);setTimeout(()=>f.remove(),900)}
  try{await gui('react',{message_id:m.id,emoji:e})}catch(err){dat(cu);x.notice(err.message)}}
 const bubbleOf=m=>m.id?body.querySelector('[data-id="'+m.id+'"] .hc-bubble'):null;
 function noiPill(b,m){const p=pill(b,m.react,true);if(p)p.onclick=e=>{e.stopPropagation();moMenu(m,b)}}
 function moMenu(m,b){
  dong();menu=N('div','tt-lop');const h=N('div','tt-menu');h.setAttribute('role','menu');menu.append(h);h.append(hangCamXuc(e=>tha(m,e),m.react?.user||'',t));
  const muc=(ten,fn,cls='')=>{const k=N('button',cls,ten);k.type='button';k.setAttribute('role','menuitem');k.onclick=()=>{dong();fn()};h.append(k)};
  muc(t('Trả lời','Reply'),()=>x.setReply(m));
  const co=[...(b.closest('.hc-message')?.querySelectorAll('.hc-message-actions button')||[])].filter(k=>!/^(Trả lời|Reply)$/.test(k.textContent));
  co.forEach(k=>muc(k.textContent,()=>k.click(),k.getAttribute('aria-pressed')==='true'?'on':''));
  if(!co.length&&!m.sticker)muc(t('Sao chép','Copy'),()=>navigator.clipboard?.writeText(m.content).then(()=>x.notice(t('Đã sao chép.','Copied.')),()=>{}));
  if(m.role==='user')muc(t('Thu hồi','Unsend'),async()=>{if(x.sending())return;try{x.nhan(await gui('recall',{message_id:m.id}),true)}catch(e){x.notice(e.message)}},'do');
  menu.onclick=e=>{if(e.target===menu)dong()};win.append(menu);
  const w=win.getBoundingClientRect(),r=b.getBoundingClientRect(),cao=h.offsetHeight,rong=h.offsetWidth;let y=r.bottom-w.top+8;if(y+cao>w.height-12){y=r.top-w.top-cao-8;if(y<12)y=Math.min(r.bottom-w.top,w.height-90)-cao-24}
  h.style.top=Math.max(12,Math.min(y,w.height-cao-12))+'px';h.style.left=Math.max(10,Math.min((m.role==='user'?r.right-rong:r.left)-w.left,w.width-rong-10))+'px';h.tabIndex=-1;h.focus({preventScroll:true})}
 document.addEventListener('keydown',e=>{if(e.key!=='Escape')return;if(menu){dong();e.stopImmediatePropagation()}else if(!khay.hidden){khay.hidden=true;e.stopImmediatePropagation()}},true);
 /* tin được trả lời: bong bóng nhạt nằm lấp sau tin mới, bấm để về tin gốc */
 function trich(row,b,m){
  const q=m.quote;b.querySelector('.hc-quote')?.remove();if(!q)return;
  const h=N('div','tt-qt'),l=N('div','tt-ql'),k=N('button','tt-q');l.innerHTML=ve(I.tra);
  l.append(m.role==='user'?(q.role==='user'?t('Bạn trả lời tin của mình','You replied to yourself'):t('Bạn đã trả lời','You replied')):(q.role==='user'?t('Đã trả lời bạn','Replied to you'):t('Nhắc lại tin trước','Following up')));
  k.type='button';k.title=t('Xem tin gốc','Go to message');const s=/^\[Sticker\] (.+)$/.exec(q.text||''),st=s&&C.stickers.find(z=>z.name===s[1]);
  if(st){const i=anh(st.id);i.className='tt-qs';i.width=i.height=56;k.append(i)}else k.append(N('span','',(q.image&&!q.text?t('Ảnh','Photo'):q.text)));
  k.onclick=()=>{const g=q.id&&body.querySelector('[data-id="'+q.id+'"]');if(!g)return;g.scrollIntoView({block:'center',behavior:matchMedia('(prefers-reduced-motion:reduce)').matches?'auto':'smooth'});const z=g.querySelector('.hc-bubble');z.classList.remove('tt-nhay');void z.offsetWidth;z.classList.add('tt-nhay')};
  h.append(l,k);b.before(h);row.classList.add('tt-co-qt')}
 function deco(row,b,m){
  trich(row,b,m);
  if(m.sticker){[...b.childNodes].forEach(n=>{if(!(n.nodeType===1&&n.classList.contains('hc-quote')))n.remove()});const i=anh(m.sticker);i.onload=()=>{if(body.scrollHeight-body.scrollTop-body.clientHeight<200)x.scroll()};b.append(i);row.classList.add('tt-st')}
  if(!m.id||m.state==='recalled'||m.role==='system')return;
  tin.set(row,m);noiPill(b,m);
  const h=N('div','tt-nut'),a=nut('tt-tim',t('Thả tim','Love'),ve(I.tim)),r=nut('',t('Trả lời','Reply'),ve(I.tra)),k=nut('',t('Thêm','More'),ve(I.them));
  a.onclick=()=>tha(m,m.react?.user==='❤️'?'':'❤️');r.onclick=()=>x.setReply(m);k.onclick=()=>moMenu(m,b);h.append(a,r,k);b.append(h);
  b.addEventListener('dblclick',()=>{getSelection()?.removeAllRanges();tha(m,m.react?.user?'':'❤️')})}
 /* điện thoại: vuốt phải để trả lời, giữ để mở bảng cảm xúc */
 let v=null;const het=()=>{if(!v)return;clearTimeout(v.hen);v.row.style.transition='transform .2s';v.row.style.transform='';v.row.classList.remove('tt-keo');v=null};
 body.addEventListener('touchstart',e=>{const row=e.target.closest?.('.hc-message'),m=row&&tin.get(row);if(!m||e.touches.length>1||e.target.closest('a,.tt-pill,.tt-nut'))return;const p=e.touches[0];
  v={row,m,x:p.clientX,y:p.clientY,d:0,hen:setTimeout(()=>{const y=v;het();if(y){navigator.vibrate?.(12);moMenu(m,row.querySelector('.hc-bubble'))}},450)}},{passive:true});
 body.addEventListener('touchmove',e=>{if(!v)return;const p=e.touches[0],dx=p.clientX-v.x,dy=p.clientY-v.y;if(Math.abs(dx)>8||Math.abs(dy)>8)clearTimeout(v.hen);if(!v.keo&&Math.abs(dy)>10){het();return}if(dx>10||v.keo){v.keo=true;v.d=Math.max(0,Math.min(70,dx-10));v.row.style.transition='none';v.row.style.transform='translateX('+v.d+'px)';v.row.classList.toggle('tt-keo',v.d>44)}},{passive:true});
 body.addEventListener('touchend',()=>{if(!v)return;const y=v;het();if(y.d>44)x.setReply(y.m)});body.addEventListener('touchcancel',het);
 body.addEventListener('contextmenu',e=>{if(matchMedia('(hover:none)').matches&&e.target.closest('.hc-bubble')&&!e.target.closest('a'))e.preventDefault()});
 /* gửi sticker */
 async function sticker(id){
  if(x.sending())return;khay.hidden=true;try{await x.ensure();const q=x.reply();x.tam({role:'user',content:'[Sticker] '+tenSt(id),sticker:id});const d=await gui('sticker',{sticker:id,reply_to:q?.id||0});if(!x.sending())x.nhan(d)}catch(e){x.notice(e.message)}}
 const khay=bang(sticker,e=>chen(input,e),t);form.before(khay);
 const mo=nut('tt-mo',t('Sticker và biểu cảm','Stickers and emoji'),ve(I.cuoi));mo.onclick=()=>{khay.mo();x.scroll();mo.setAttribute('aria-expanded',String(!khay.hidden))};input.after(mo);
 const like=nut('tt-like',t('Gửi nhanh sticker OK','Send a quick OK sticker'),'<span aria-hidden="true">👍</span>');like.onclick=()=>sticker('ok');form.append(like);
 const trong=()=>form.classList.toggle('tt-trong',!input.value.trim()&&!input.disabled);
 const bao=goTin(()=>{const s=x.session();if(s&&s.mode!=='ai')gui('typing').catch(()=>{})});
 input.addEventListener('input',()=>{trong();if(input.value.trim())bao()});input.addEventListener('focus',()=>{if(matchMedia('(max-width:600px)').matches)khay.hidden=true});trong();
 function sau(){
  trong();body.querySelectorAll('.tt-xem,.tt-go').forEach(n=>n.remove());const s=x.session(),rows=[...body.querySelectorAll('.hc-message.user[data-id]')],cuoi=rows.at(-1);
  if(cuoi&&s&&s.mode!=='ai'){let sau=false;for(let n=cuoi.nextElementSibling;n;n=n.nextElementSibling)if(n.matches('.agent,.assistant'))sau=true;if(!sau)cuoi.append(N('div','tt-xem',Number(cuoi.dataset.id)<=seen?t('Đã xem','Seen'):t('Đã gửi','Sent')))}
  if(go){const r=N('div','hc-message agent tt-go');r.setAttribute('aria-hidden','true');const b=N('div','hc-bubble');b.append(N('i'),N('i'),N('i'));r.append(b);body.append(r)}}
 function state(s){if(!s)return;const doi=s.seen!==seen||s.typing!==go,gan=body.scrollHeight-body.scrollTop-body.clientHeight<90;seen=s.seen;go=s.typing;if(doi&&!x.sending()){sau();if(go&&gan)x.scroll()}}
 return{deco,sau,state};
};

/* ── Nhân viên ── */
window.hpbAiTTAdmin=function(x){
 const {el,api,toast}=x,vi=a=>a;let seen=0,go=false,luot=0;
 const gui=(viec,d={})=>api('tuong-tac',{id:x.cur(),viec,...d});
 let bangMo=null;const dong=()=>{bangMo?.remove();bangMo=null};document.addEventListener('pointerdown',e=>{if(bangMo&&!bangMo.contains(e.target))dong()});
 function nutTim(h,b,m){if(m.role!=='user'||x.kenh())return;
  const k=nut('hz-ic','Thả cảm xúc',ve(I.tim));k.onclick=()=>{dong();bangMo=hangCamXuc(async e=>{dong();const cu=m.react;m.react={user:cu?.user||'',agent:e};pill(b,m.react);luot++;try{await gui('react',{message_id:m.id,emoji:e})}catch(err){m.react=cu;pill(b,cu);toast(err.message,true)}finally{luot--}},m.react?.agent||'',vi);bangMo.classList.add('tt-noi');h.append(bangMo)};h.prepend(k)}
 async function sticker(id){const q=x.reply();try{await gui('sticker',{sticker:id,reply_to:q?.id||0});await x.xong()}catch(e){toast('Chưa gửi được: '+e.message,true)}}
 function khung(form,input){const k=bang(sticker,e=>chen(input,e),vi),b=nut('hz-ic','Sticker và biểu cảm',ve(I.cuoi));b.onclick=()=>{k.mo();x.cuon()};input.before(b);form.before(k);const bao=goTin(()=>gui('typing').catch(()=>{}));input.addEventListener('input',()=>{if(input.value.trim())bao()});seen=0;go=false}
 function state(s,msgs){if(!s||!msgs)return;
  if(!luot)msgs.querySelectorAll('.hz-m[data-id]').forEach(r=>{const b=r.querySelector('.hz-b'),v=s.react?.[r.dataset.id]||null,moi=v?[v.user,v.agent].join('|'):'';if((r.dataset.cx||'')!==moi){r.dataset.cx=moi;if(!r.classList.contains('thu'))pill(b,v)}});
  seen=s.seen;const gan=msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight<120,cu=msgs.querySelector('.hz-xem')?.dataset.k,cuGo=!!msgs.querySelector('.hz-go'),last=[...msgs.querySelectorAll('.hz-m[data-id]')].at(-1);
  const xem=last&&last.classList.contains('agent')&&!x.kenh()?last.dataset.id+(Number(last.dataset.id)<=seen?'x':'g'):'';
  if(cu!==xem||!last||last.nextElementSibling?.className!=='hz-xem'){msgs.querySelector('.hz-xem')?.remove();if(xem){const d=el('div','hz-xem',xem.endsWith('x')?'Khách đã xem':'Đã gửi');d.dataset.k=xem;last.after(d)}}
  if(s.typing!==cuGo){msgs.querySelector('.hz-go')?.remove();if(s.typing){const d=el('div','hz-m user hz-go'),b=el('div','hz-b');b.append(el('i'),el('i'),el('i'));d.append(b);msgs.append(d)}}else if(cuGo)msgs.append(msgs.querySelector('.hz-go'));
  if(gan)msgs.scrollTop=msgs.scrollHeight}
 return{nut:nutTim,pill,anh,khung,state};
};
})();
