export function installInteractions(ctx){
 const {state,api,esc,navIcon,productPhoto,catalogProducts,ROOT,modal,toast}=ctx;
 const $=(selector,root=document)=>root.querySelector(selector);
 let activeSelect=null,selectSequence=0,addressDataPromise;
 const dropdowns=new WeakMap();
 function productOption(select,option){
  const p=select.id==='chat-product-select'?catalogProducts().find(p=>String(p.id)===option.value):null;
  return p?`${productPhoto(p,'select-product-photo')}<span>${esc(option.textContent)}</span>`:`<span>${esc(option.textContent)}</span>`;
 }
 function syncSelect(select){
  const record=dropdowns.get(select);if(!record)return;
  const option=select.selectedOptions[0],signature=[select.value,select.disabled,option?.textContent,select.options.length].join('|');if(record.signature===signature)return;
  record.signature=signature;record.trigger.disabled=select.disabled;record.trigger.innerHTML=productOption(select,option||{textContent:'Choose an option',value:''})+'<svg viewBox="0 0 24 24" class="select-chevron" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>';
 }
 function closeSelect(refocus=false){
  if(!activeSelect)return;const current=activeSelect;activeSelect=null;current.trigger.setAttribute('aria-expanded','false');if(current.panel.matches(':popover-open'))current.panel.hidePopover();current.panel.remove();if(refocus&&current.trigger.isConnected)current.trigger.focus();
 }
 function openSelect(select,focusOption=false){
  const record=dropdowns.get(select);if(!record||select.disabled)return;if(activeSelect?.select===select){closeSelect();return;}closeSelect();
  const panel=document.createElement('div');panel.className='custom-select-panel';panel.id='select-panel-'+(++selectSequence);panel.setAttribute('popover','manual');
  const search=document.createElement('input');search.type='search';search.className='custom-select-search';search.placeholder=select.id==='chat-product-select'?'Search products...':'Search options...';search.setAttribute('aria-label','Search options');search.autocomplete='off';
  const list=document.createElement('div');list.className='custom-select-options';list.setAttribute('role','listbox');list.setAttribute('aria-label',record.trigger.getAttribute('aria-label'));panel.append(list);
  if(select.options.length>8||select.id==='chat-product-select')panel.prepend(search);
  function renderOptions(){
   const term=search.value.trim().toLowerCase();list.innerHTML='';
   for(const option of select.options){if(option.hidden||!option.textContent.toLowerCase().includes(term))continue;const button=document.createElement('button');button.type='button';button.className='custom-select-option';button.setAttribute('role','option');button.setAttribute('aria-selected',String(option.selected));button.disabled=option.disabled;button.innerHTML=productOption(select,option)+(option.selected?navIcon('check'):'');button.onclick=e=>{e.preventDefault();select.value=option.value;select.dispatchEvent(new Event('input',{bubbles:true}));select.dispatchEvent(new Event('change',{bubbles:true}));syncSelect(select);closeSelect(true);};list.append(button);}
   if(!list.children.length)list.innerHTML='<p class="custom-select-empty">No matching options.</p>';
  }
  renderOptions();search.addEventListener('input',renderOptions);const host=select.closest('dialog[open]')||document.body;host.append(panel);panel.showPopover();record.trigger.setAttribute('aria-controls',panel.id);record.trigger.setAttribute('aria-expanded','true');
  activeSelect={select,trigger:record.trigger,panel,openedAt:performance.now()};
  const rect=record.trigger.getBoundingClientRect(),viewportWidth=document.documentElement.clientWidth,width=Math.min(Math.max(rect.width,select.id==='chat-product-select'?300:240),viewportWidth-24);
  panel.style.width=width+'px';panel.style.left=Math.max(12,Math.min(rect.left,viewportWidth-width-12))+'px';
  const roomBelow=innerHeight-rect.bottom-16,roomAbove=rect.top-16,useAbove=roomBelow<190&&roomAbove>roomBelow,available=Math.max(100,Math.min(360,useAbove?roomAbove:roomBelow));panel.style.maxHeight=available+'px';list.style.maxHeight=Math.max(60,available-(search.isConnected?66:16))+'px';
  const panelHeight=Math.min(panel.scrollHeight,available),desired=useAbove?rect.top-panelHeight-6:rect.bottom+6;panel.style.top=Math.max(12,Math.min(innerHeight-panelHeight-12,desired))+'px';
  if(focusOption)(list.querySelector('[aria-selected=true]:not(:disabled)')||list.querySelector('button:not(:disabled)'))?.focus({preventScroll:true});else if(search.isConnected)search.focus({preventScroll:true});
  panel.addEventListener('keydown',e=>{const options=[...list.querySelectorAll('button:not(:disabled)')],index=options.indexOf(document.activeElement);if(e.key==='Escape'){e.preventDefault();closeSelect(true);}else if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();options[(index+(e.key==='ArrowDown'?1:-1)+options.length)%options.length]?.focus();}else if(e.key==='Home'){e.preventDefault();options[0]?.focus();}else if(e.key==='End'){e.preventDefault();options.at(-1)?.focus();}else if(e.key==='Tab')closeSelect();});
 }
 function enhanceSelect(select){
  if(dropdowns.has(select)){syncSelect(select);return;}if(select.multiple)return;
  const wrapper=document.createElement('div');wrapper.className='custom-select';select.before(wrapper);wrapper.append(select);select.classList.add('native-select');select.tabIndex=-1;select.setAttribute('aria-hidden','true');
  const trigger=document.createElement('button');trigger.type='button';trigger.className='custom-select-trigger';trigger.setAttribute('role','combobox');trigger.setAttribute('aria-haspopup','listbox');trigger.setAttribute('aria-expanded','false');
  const label=select.labels?.[0];const labelName=label?[...label.childNodes].filter(n=>n.nodeType===3).map(n=>n.textContent).join(' ').trim():'';trigger.setAttribute('aria-label',select.getAttribute('aria-label')||labelName||select.name||'Choose an option');wrapper.append(trigger);dropdowns.set(select,{trigger,signature:''});syncSelect(select);
  trigger.onclick=()=>openSelect(select);trigger.onkeydown=e=>{if(['ArrowDown','ArrowUp','Home','End'].includes(e.key)){e.preventDefault();openSelect(select,true);}};
 }
 const normalize=value=>String(value||'').trim().toLocaleLowerCase().replace(/^city of /,'').replace(/ city$/,'');
 function phData(){return addressDataPromise||(addressDataPromise=fetch(new URL('assets/data/philippines.json',ROOT)).then(r=>{if(!r.ok)throw Error('Address options could not load. Please refresh.');return r.json();}).catch(e=>{addressDataPromise=null;throw e;}));}
 async function populateAddress(form,saved){
  const province=$('[name=province]',form),city=$('[name=city]',form);if(!province||!city)return;const data=await phData();if(!form.isConnected)return;
  const wanted=saved?.province||province.value||province.dataset.current,p=data.provinces.find(p=>normalize(p.name)===normalize(wanted));
  province.innerHTML='<option value="">Choose a province</option>'+data.provinces.map(p=>`<option value="${esc(p.name)}">${esc(p.name)}</option>`).join('');province.value=p?.name||'';
  city.innerHTML='<option value="">'+(p?'Choose a city / municipality':'Choose a province first')+'</option>'+(p?p.cities.map(c=>`<option value="${esc(c.name)}">${esc(c.name)}</option>`).join(''):'');
  city.disabled=!p;const wantedCity=saved?.city||city.dataset.current;city.value=p?.cities.find(c=>normalize(c.name)===normalize(wantedCity))?.name||'';province.dataset.current='';city.dataset.current='';syncSelect(province);syncSelect(city);
 }
 let scanQueued=false;
 function scan(){scanQueued=false;document.querySelectorAll('select').forEach(enhanceSelect);document.querySelectorAll('form:has(select[name=province])').forEach(form=>{if(form.dataset.phReady)return;form.dataset.phReady='true';populateAddress(form).catch(e=>{toast(e.message);delete form.dataset.phReady;});});if(activeSelect&&!activeSelect.trigger.isConnected)closeSelect();}
 new MutationObserver(()=>{if(!scanQueued){scanQueued=true;queueMicrotask(scan);}}).observe(document.body,{childList:true,subtree:true});
 document.addEventListener('pointerdown',e=>{if(activeSelect&&!activeSelect.panel.contains(e.target)&&!activeSelect.trigger.contains(e.target))closeSelect();});
 document.addEventListener('scroll',e=>{if(activeSelect&&performance.now()-activeSelect.openedAt>200&&!activeSelect.panel.contains(e.target))closeSelect();},true);window.addEventListener('resize',()=>closeSelect());
 document.addEventListener('change',e=>{if(e.target.matches('select')){queueMicrotask(()=>syncSelect(e.target));if(e.target.name==='province'){const city=$('[name=city]',e.target.form);if(city)city.dataset.current='';populateAddress(e.target.form,{province:e.target.value,city:''}).catch(err=>toast(err.message));}if(e.target.name==='saved_address'){const saved=state.addresses?.find(a=>String(a.id)===e.target.value);if(saved)queueMicrotask(()=>populateAddress(e.target.form,JSON.parse(saved.data)).catch(err=>toast(err.message)));}}});
 document.addEventListener('invalid',e=>{if(e.target.matches('select.native-select')){e.preventDefault();const trigger=dropdowns.get(e.target)?.trigger;trigger?.setAttribute('aria-invalid','true');trigger?.focus();toast(e.target.validationMessage);}},true);
 document.addEventListener('click',e=>{const label=e.target.closest('label[for]');if(label&&!e.target.closest('button')){const select=document.getElementById(label.htmlFor);if(select?.matches('select.native-select')){e.preventDefault();dropdowns.get(select)?.trigger.focus();}}});
 scan();
 let supportId=null,supportLast=0,supportOwner=null,supportBusy=false,supportAgentRequested=false,supportAgentOwner=null;
 const isModerator=()=>state.user?.role==='system';
 function botPanel(open=false){return `<details class="faq-assistant" ${open?'open':''}><summary>${navIcon('chat')}<span>Need a hand? Ask our FAQ assistant.</span></summary><div class="faq-bot"><p class="faq-intro">Quick answers for common questions. Website issues go to system support; product questions go to the store administrator.</p><div class="faq-quick">${['Payment','Delivery','Product questions','System issue'].map(text=>`<button type="button" data-faq-question="${text}">${text}</button>`).join('')}</div><div class="faq-log" role="log" aria-live="polite"></div><form data-faq-form class="message-input-row"><input name="message" maxlength="500" required placeholder="Ask a question..." aria-label="Question for FAQ assistant"><button type="submit" class="message-send" aria-label="Ask FAQ assistant">${navIcon('send')}</button></form></div></details>`;}
 function supportPage(){
  const owner=state.user?.id||'visitor';if(supportAgentOwner!==owner){supportAgentOwner=owner;supportAgentRequested=false;}const moderator=isModerator();return `<div class="page-title"><span class="eyebrow">SYSTEM SUPPORT</span><h1>${moderator?'Support inbox.':'Let’s get it working.'}</h1><p>Help with sign-in, account access and website problems. ${moderator?'Reply to visitors and customers here.':'No account needed. For product and order questions, use product chat.'}</p></div>${moderator?'':`<section class="support-bot-first">${botPanel(true)}<div class="support-handoff"><div><strong>Prefer to talk to a person?</strong><p>You decide when to start a live conversation with a system administrator.</p></div><button type="button" class="btn secondary" data-request-agent>${navIcon('support')}<span>Talk to a real agent</span></button></div></section>`}<div data-support-agent-panel class="chat-layout support-layout ${moderator?'':'support-public'}" ${!moderator&&!supportAgentRequested?'hidden':''}>${moderator?'<aside class="chat-inbox"><div class="chat-inbox-top"><h2>System concerns</h2></div><div id="system-support-list">Loading...</div></aside>':''}<section class="chat-conversation"><div class="chat-heading"><strong id="system-support-heading">${moderator?'Choose a conversation':'Live chat with system support'}</strong>${!moderator?'<button type="button" class="support-back-to-bot" data-return-bot>Back to FAQ assistant</button>':''}${!moderator?'<span>Return in this browser to continue your conversation.</span>':''}</div><div id="system-support-messages" class="chat-messages" role="log" aria-label="System support conversation" aria-live="polite"><p class="chat-empty">${moderator?'Select a conversation to reply.':'Tell us what happened. Please do not share passwords.'}</p></div><form data-system-support-form class="chat-composer" ${moderator?'hidden':''}><input type="hidden" name="request_agent" value="1"><div class="support-visitor-fields" ${moderator||state.user?'hidden':''}><label>Your name<input name="name" maxlength="100" autocomplete="name" ${!state.user&&!moderator?'required':''}></label><label>Email (optional)<input name="email" type="email" maxlength="190" autocomplete="email"></label></div><div class="message-input-row"><textarea name="body" rows="2" maxlength="3000" required aria-label="Message to system support" placeholder="Describe the issue..."></textarea><button type="submit" class="message-send" aria-label="Send support message">${navIcon('send')}</button></div><p class="form-error" role="alert"></p></form></section></div>`;
 }
 async function loadSupport(){
  if(state.tab!=='support'||!$('#system-support-messages')||supportBusy||(!isModerator()&&!supportAgentRequested))return;supportBusy=true;
  try{const owner=state.user?.id||'visitor';if(supportOwner!==owner){supportOwner=owner;supportId=null;supportLast=0;}
   const list=await api('/support');if(state.tab!=='support')return;
   const inbox=$('#system-support-list');if(inbox)inbox.innerHTML=list.map(t=>`<button type="button" class="chat-thread ${Number(t.id)===supportId?'active':''}" data-support-thread="${t.id}"><span class="chat-thread-title">${esc(t.name)}${Number(t.unread)?'<b class="chat-unread">'+Number(t.unread)+'</b>':''}</span><small>${esc(t.preview||'System concern')}</small></button>`).join('')||'<p class="chat-empty">No system concerns yet.</p>';
   if(!supportId&&!isModerator()&&list.length)supportId=Number(list[0].id);
   if(supportId)await supportMessages();
  }catch(e){const error=$('[data-system-support-form] .form-error');if(error)error.textContent=e.message;else toast(e.message);}finally{supportBusy=false;}
 }
 async function supportMessages(){
  const id=supportId,box=$('#system-support-messages');if(!id||!box)return;
  if(Number(box.dataset.thread)!==id){box.innerHTML='';box.dataset.thread=id;supportLast=0;}
  const result=await api('/support/'+id+'?after='+supportLast);if(!box.isConnected||supportId!==id)return;
  const nearBottom=box.scrollHeight-box.scrollTop-box.clientHeight<100;$('#system-support-heading').textContent=result.staff?result.thread.name:'System administrator';
  for(const m of result.messages){supportLast=Math.max(supportLast,Number(m.id));if(box.querySelector('[data-support-message="'+m.id+'"]'))continue;const own=Boolean(Number(m.is_staff))===Boolean(result.staff);box.insertAdjacentHTML('beforeend',`<article class="chat-message ${own?'own':''}" data-support-message="${m.id}"><small>${own?'You':Number(m.is_staff)?'System administrator':esc(result.thread.name)}</small><p>${esc(m.body)}</p></article>`);}
  if(nearBottom)box.scrollTop=box.scrollHeight;const form=$('[data-system-support-form]');form.hidden=false;$('.support-visitor-fields',form).hidden=true;$('[name=name]',form)?.removeAttribute('required');
  if(result.messages.length){await api('/support/'+id+'/read',{message_id:supportLast});ctx.refreshAccountBadges();}
 }
 async function requestSupportAgent(){
  supportAgentRequested=true;supportAgentOwner=state.user?.id||'visitor';const panel=$('[data-support-agent-panel]');if(!panel)return;panel.hidden=false;$('[data-request-agent]')?.setAttribute('aria-expanded','true');await loadSupport();panel.scrollIntoView({block:'start',behavior:'smooth'});$('[data-system-support-form] [name=body]')?.focus({preventScroll:true});
 }
 async function askBot(container,message){
  const log=$('.faq-log',container);log.insertAdjacentHTML('beforeend','<p class="faq-question">'+esc(message)+'</p>');
  try{const reply=await api('/assistant',{message});log.insertAdjacentHTML('beforeend','<div class="faq-answer"><p>'+esc(reply.message)+'</p><div class="faq-actions">'+reply.actions.map(a=>`<button type="button" data-help-go="${esc(a.route)}">${esc(a.label)} ${navIcon('arrow')}</button>`).join('')+'</div></div>');}catch(e){log.insertAdjacentHTML('beforeend','<p>'+esc(e.message)+'</p>');}log.scrollTop=log.scrollHeight;
 }
 document.addEventListener('click',async e=>{
  const request=e.target.closest('[data-request-agent]'),back=e.target.closest('[data-return-bot]');if(request){await requestSupportAgent();return;}if(back){supportAgentRequested=false;$('[data-support-agent-panel]').hidden=true;$('[data-request-agent]')?.setAttribute('aria-expanded','false');$('.support-bot-first')?.scrollIntoView({block:'start',behavior:'smooth'});return;}
  const quick=e.target.closest('[data-faq-question]'),go=e.target.closest('[data-help-go]'),thread=e.target.closest('[data-support-thread]'),launch=e.target.closest('[data-assistant-launch]');
  if(quick){quick.disabled=true;await askBot(quick.closest('.faq-bot'),quick.dataset.faqQuestion);quick.disabled=false;}
  if(go){if(modal.open)modal.close();if(go.dataset.helpGo==='support-agent'){await ctx.navigate('support');await requestSupportAgent();return;}if(go.dataset.helpGo==='chat'&&!state.user){ctx.login();toast('Sign in to chat with the store about products.');return;}if(go.dataset.helpGo==='chat'&&!['customer','admin'].includes(state.user?.role)){toast('Product chat is for customers and store administrators.');return;}await ctx.navigate(go.dataset.helpGo);}
  if(thread){supportId=Number(thread.dataset.supportThread);supportLast=0;await loadSupport();}
  if(launch){ctx.openModal('How can we help?',botPanel()+`<div class="help-destinations"><button type="button" data-help-go="chat">${navIcon('bag')}<span><strong>Product & order questions</strong><small>Talk to the store administrator</small></span></button><button type="button" data-help-go="support">${navIcon('support')}<span><strong>Website or account trouble</strong><small>Contact system support / no login needed</small></span></button></div>`);$('details',modal).open=true;}
 });
 document.addEventListener('submit',async e=>{
  const form=e.target;
  if(form.matches('[data-faq-form]')){e.preventDefault();e.stopImmediatePropagation();const message=$('[name=message]',form).value.trim();if(!message)return;const send=$('[type=submit]',form);send.disabled=true;await askBot(form.closest('.faq-bot'),message);$('[name=message]',form).value='';send.disabled=false;return;}
  if(!form.matches('[data-system-support-form]'))return;e.preventDefault();e.stopImmediatePropagation();const send=$('[type=submit]',form),error=$('.form-error',form);if(send.disabled)return;send.disabled=true;error.textContent='';
  try{const data=Object.fromEntries(new FormData(form));if(!supportId){const result=await api('/support',data);supportId=Number(result.id);}else await api('/support/'+supportId,{body:data.body});$('[name=body]',form).value='';await loadSupport();const box=$('#system-support-messages');if(box)box.scrollTop=box.scrollHeight;}catch(err){error.textContent=err.message;}finally{send.disabled=false;}
 },true);
 const launch=document.createElement('button');launch.type='button';launch.className='assistant-launch';launch.dataset.assistantLaunch='';launch.setAttribute('aria-label','Help and FAQ assistant');launch.innerHTML=navIcon('chat')+'<span>Need help?</span>';document.body.append(launch);
 setInterval(()=>{if(!document.hidden&&state.tab==='support')loadSupport();},5000);
 return {supportPage,loadSupport,botPanel,closeSelect};
}

