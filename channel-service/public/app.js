'use strict';
const $=id=>document.getElementById(id);
const labels={shopee:'Shopee',tiktok:'TikTok Shop',web:'Web Rantauan'};
const rupiah=value=>new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',maximumFractionDigits:0}).format(value||0);
let token=sessionStorage.getItem('rantauan.channel.token')||'',user=null,channel='shopee',products=[],cart=[],orders=[];
const escapeHTML=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function notice(message,good=false){$('notice').hidden=false;$('notice').className=good?'good':'bad';$('notice').textContent=message;}
async function api(path,method='GET',body){
  const response=await fetch('/api/v1'+path,{method,headers:{'Accept':'application/json','Content-Type':'application/json',...(token?{'Authorization':'Bearer '+token}:{})},...(body!==undefined?{body:JSON.stringify(body)}:{})});
  const data=await response.json();
  if(response.status===401){token='';sessionStorage.removeItem('rantauan.channel.token');$('workspace').hidden=true;$('login-panel').hidden=false;$('logout').hidden=true;$('account').textContent='Sesi berakhir';}
  if(!response.ok){const reason=data.detail||data.message||data.data?.inventory?.detail||'Permintaan belum berhasil.';const error=new Error(reason);error.data=data;error.status=response.status;throw error;}
  return data;
}
function showUser(){
  cart=[];$('receipt').hidden=true;$('receipt').replaceChildren();$('report-result').hidden=true;$('report-result').replaceChildren();
  $('account').textContent=user.name;$('role').textContent=user.role==='admin'?'Admin · pemeriksaan channel':'Kasir · pesanan channel';
  $('logout').hidden=false;$('login-panel').hidden=true;$('workspace').hidden=false;$('order-panel').hidden=user.role!=='kasir';
  $('history-scope').textContent=(user.role==='admin'?'Semua akun':'Pesanan milik akun Anda')+' · channel terpilih · maksimal 100 pesanan terbaru.';
}
async function loadProducts(){const result=await api('/products');products=result.data;renderProductGrid();$('product').replaceChildren(new Option('Pilih SKU — nama produk',''));for(const product of products){$('product').add(new Option(product.sku+' — '+product.nama+' · stok '+product.stok,product.sku));}}
async function loadHistory(){const result=await api('/orders?channel='+channel);orders=result.data;renderHistory();}
function renderCart(){
  $('cart-count').textContent=cart.reduce((n,i)=>n+i.jumlah,0)+' barang';
  $('submit').disabled=!cart.length;

  $('cart').innerHTML=cart.length?cart.map(item=>{const p=products.find(p=>p.sku===item.sku);return `<div class="cart-item"><div><strong>${escapeHTML(p?.nama||item.sku)}</strong><small>${escapeHTML(item.sku)} · ${rupiah(p?.harga)} / barang</small><div class="qty-buttons"><button type="button" data-delta="-1" data-sku="${escapeHTML(item.sku)}" aria-label="Kurangi ${escapeHTML(item.sku)}">−</button><strong>${item.jumlah}</strong><button type="button" data-delta="1" data-sku="${escapeHTML(item.sku)}" aria-label="Tambah ${escapeHTML(item.sku)}">+</button></div></div><button class="remove" data-remove="${escapeHTML(item.sku)}" type="button">Hapus</button></div>`;}).join(''):'<div class="empty-cart"><strong>Daftar pesanan masih kosong</strong><p>Pilih produk di atas, lalu klik Tambah ke daftar.</p></div>';
  $('total').textContent=rupiah(cart.reduce((sum,item)=>sum+(products.find(p=>p.sku===item.sku)?.harga||0)*item.jumlah,0));
}
function setChannel(value){if(value===channel)return;if((cart.length||$('reference').value.trim())&&!confirm('Beralih marketplace akan mengosongkan isian pesanan yang belum dikirim. Lanjutkan?'))return;channel=value;for(const el of document.querySelectorAll('[data-channel]')){const active=el.dataset.channel===value;el.classList.toggle('selected',active);el.setAttribute('aria-pressed',String(active));el.querySelector('b').textContent=active?'✓':'';}$('channel-title').textContent='Pesanan '+labels[channel];$('reference').value='';$('receipt').hidden=true;cart=[];renderCart();$('report-result').hidden=true;loadHistory().catch(e=>notice(e.message));}
function renderHistory(){
  $('history').innerHTML=orders.length?orders.map(order=>{
    const data=order.inventory?.data;const failed=order.inventory?.detail||'';
    return `<tr><td><strong>${escapeHTML(order.reference)}</strong><small>${labels[order.channel]}</small><small>${new Date(order.created_at).toLocaleString('id-ID',{timeZone:'Asia/Jakarta'})} WIB</small><small title="ID checkout">${escapeHTML(order.id)}</small></td><td>${order.items.map(item=>`${escapeHTML(item.sku)} × ${item.jumlah}`).join('<br>')}</td><td><span class="badge ${order.status}">${order.status}</span>${failed?`<small>${escapeHTML(failed)}</small>`:''}</td><td>${data?rupiah(data.total):'—'}</td><td>${order.status==='menunggu'&&user.role==='kasir'?`<button class="secondary" data-retry="${order.id}">Coba kirim ulang</button>`:''}${order.status==='berhasil'&&user.role==='admin'?`<button class="secondary" data-report="${order.id}">Cek laporan</button>`:''}${order.status==='berhasil'&&user.role==='kasir'?`<button class="secondary" data-replay="${order.id}">Kirim ulang pesanan</button>`:''}</td></tr>`;
  }).join(''):'<tr><td colspan="5">Belum ada pesanan dari channel ini.</td></tr>';
}
async function sendOrder(body){
  $('submit').disabled=true;
  try{const result=await api('/orders','POST',body);const order=result.data;
    notice(result.replayed?'Pesanan yang sama sudah diproses. Stok tidak dipotong lagi.':'Pesanan berhasil. Stok sudah diperbarui; laporan admin akan menyusul.',true);
    const data=order.inventory.data;$('receipt').hidden=false;$('receipt').replaceChildren();
    const title=document.createElement('strong');title.textContent=(result.replayed?'Hasil pesanan sebelumnya':'Pesanan berhasil')+' · '+labels[order.channel];$('receipt').append(title);
    for(const text of [order.reference,...data.items.map(item=>`${item.sku} × ${item.jumlah} · stok setelah transaksi ${item.stok_sesudah}`),'Total '+rupiah(data.total),'ID checkout: '+order.id]){const line=document.createElement('div');line.textContent=text;$('receipt').append(line);}
    cart=[];renderCart();$('reference').value='';$('quantity').value='1';$('product-help').textContent='Pilih produk untuk melihat harga dan stok.';$('receipt').scrollIntoView({behavior:'smooth',block:'nearest'});
  }catch(e){notice(e.message+(e.data?.data?.status==='menunggu'?' Status menunggu. Gunakan Coba kirim ulang di riwayat, jangan membuat nomor baru.':''));}
  finally{$('submit').disabled=!cart.length;if(token)await Promise.all([loadHistory(),loadProducts()]).catch(e=>notice(e.message));}
}
$('login-form').addEventListener('submit',async e=>{e.preventDefault();const button=e.submitter;button.disabled=true;try{const result=await api('/auth/login','POST',{username:$('username').value.trim(),password:$('password').value});token=result.access_token;sessionStorage.setItem('rantauan.channel.token',token);user=result.user;$('password').value='';showUser();$('notice').hidden=true;await Promise.all([loadProducts(),loadHistory()]);renderCart();}catch(error){notice(error.message);}finally{button.disabled=false;}});
$('logout').addEventListener('click',async()=>{try{await api('/auth/logout','POST',{});}catch(e){notice(e.message);}finally{sessionStorage.removeItem('rantauan.channel.token');token='';user=null;cart=[];orders=[];$('receipt').hidden=true;$('receipt').replaceChildren();$('report-result').hidden=true;$('report-result').replaceChildren();$('history').replaceChildren();$('workspace').hidden=true;$('login-panel').hidden=false;$('logout').hidden=true;$('account').textContent='Belum masuk';$('role').textContent='Gunakan akun tim Rantauan';notice('Anda sudah keluar.',true);}});
$('channels').addEventListener('click',e=>{const button=e.target.closest('[data-channel]');if(button)setChannel(button.dataset.channel);});
$('add').addEventListener('click',()=>{const sku=$('product').value;const jumlah=Number($('quantity').value);if(!sku||!Number.isInteger(jumlah)||jumlah<1||jumlah>1000){notice('Pilih produk dan jumlah 1–1000.');return;}const existing=cart.find(item=>item.sku===sku);if(existing&&existing.jumlah+jumlah>1000){notice('Maksimal 1000 unit per produk.');return;}if(existing)existing.jumlah+=jumlah;else cart.push({sku,jumlah});renderCart();$('notice').hidden=true;$('quantity').value='1';});
$('cart').addEventListener('click',e=>{if(e.target.dataset.remove){cart=cart.filter(item=>item.sku!==e.target.dataset.remove);renderCart();}});
$('order-form').addEventListener('submit',e=>{e.preventDefault();if(!cart.length){notice('Tambahkan minimal satu produk.');return;}sendOrder({channel,reference:$('reference').value.trim(),items:cart.map(item=>({...item}))});});
$('refresh').addEventListener('click',()=>Promise.all([loadHistory(),loadProducts()]).catch(e=>notice(e.message)));
$('history').addEventListener('click',async e=>{
  const id=e.target.dataset.retry||e.target.dataset.replay;if(id){const order=orders.find(order=>order.id===id);if(order){e.target.disabled=true;await sendOrder({channel:order.channel,reference:order.reference,items:order.items});}return;}
  if(e.target.dataset.report){e.target.disabled=true;try{const result=await api('/orders/'+e.target.dataset.report+'/reporting');$('report-result').hidden=false;$('report-result').innerHTML=`<strong>${result.complete?'Semua item sudah tercatat di Reporting ✓':'Belum semua item tercatat. Pastikan relay dan consumer berjalan, lalu periksa lagi.'}</strong><ul>${result.data.map(item=>`<li><strong>${escapeHTML(item.sku)} — ${item.status===200?'Tercatat':'Belum tercatat / layanan belum tersedia'}</strong><br><small>ID operasi: ${escapeHTML(item.operation_id)}</small>${item.status===200?`<br>Jumlah: ${item.result.data.jumlah} · Dicatat: ${new Date(item.result.data.dicatat_pada).toLocaleString('id-ID',{timeZone:'Asia/Jakarta'})} WIB`:''}</li>`).join('')}</ul>`;$('report-result').scrollIntoView({behavior:'smooth',block:'nearest'});}catch(error){notice(error.message);}finally{e.target.disabled=false;}}
});
if(token){api('/auth/me').then(async result=>{user=result.data;showUser();await Promise.all([loadProducts(),loadHistory()]);renderCart();}).catch(e=>notice(e.message));}

$('generate-reference').addEventListener('click',()=>{const stamp=new Date().toISOString().replace(/\D/g,'').slice(0,14);$('reference').value=(channel==='shopee'?'SHP':'TT')+'-DEMO-'+stamp+'-'+crypto.randomUUID().slice(0,4);$('reference').focus();});
$('product').addEventListener('change',()=>{const p=products.find(p=>p.sku===$('product').value);$('product-help').textContent=p?`${rupiah(p.harga)} per barang · Stok tersedia: ${p.stok}`:'Pilih produk untuk melihat harga dan stok.';});

function renderProductGrid(){
 const q=$('product-search').value.toLowerCase();const visible=products.filter(p=>(p.nama+' '+p.sku+' '+(p.variasi||'')).toLowerCase().includes(q));
 $('product-grid').innerHTML=visible.length?visible.map(p=>`<button type="button" class="pick-card" data-pick="${escapeHTML(p.sku)}" ${p.stok<1?'disabled':''}><span class="pick-sku">${escapeHTML(p.sku)}</span><strong>${escapeHTML(p.nama)}</strong><small>${escapeHTML(p.variasi||'')}</small><span class="pick-bottom"><b>${rupiah(p.harga)}</b><span>Stok ${p.stok}</span></span><span class="pick-action">+ Tambah barang</span></button>`).join(''):'<p class="empty-cart">Produk tidak ditemukan. Coba nama atau SKU lain.</p>';
}
$('product-search').addEventListener('input',renderProductGrid);
$('product-grid').addEventListener('click',e=>{const card=e.target.closest('[data-pick]');if(!card)return;$('product').value=card.dataset.pick;$('quantity').value='1';$('product').dispatchEvent(new Event('change'));$('add').click();});
$('cart').addEventListener('click',e=>{const b=e.target.closest('[data-delta]');if(!b)return;const i=cart.find(i=>i.sku===b.dataset.sku);if(!i)return;i.jumlah=Math.max(1,Math.min(1000,i.jumlah+Number(b.dataset.delta)));renderCart();});
