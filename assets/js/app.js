document.querySelector('.nav-toggle')?.addEventListener('click',()=>{
  document.querySelector('.main-nav')?.classList.toggle('show');
});

function escapeHtml(value){
  const div=document.createElement('div');div.textContent=value??'';return div.innerHTML;
}

function getGooglePlaceId(url){
  return url?.match(/(?:!19s|(?:query_)?place_id=)(ChIJ[A-Za-z0-9_-]+)/)?.[1]||'';
}

function googleDirectionsEmbedUrl(wisata,store){
  if(!store){
    const query=wisata.lintang&&wisata.bujur
      ? `${wisata.lintang},${wisata.bujur}`
      : `${wisata.nama_wisata}, ${wisata.alamat_lengkap||''}, ${wisata.kabupaten_kota||''}, Indonesia`;
    return `https://maps.google.com/maps?${new URLSearchParams({q:query,output:'embed'})}`;
  }
  let origin;
  if(wisata.lintang&&wisata.bujur)origin=`${wisata.lintang},${wisata.bujur}`;
  else origin=`${wisata.nama_wisata}, ${wisata.alamat_lengkap||''}, ${wisata.kabupaten_kota||''}, Indonesia`;
  const destination=store.lintang&&store.bujur
    ? `${store.lintang},${store.bujur}`
    : `${store.nama_toko}, ${store.alamat||''}`;
  return `https://maps.google.com/maps?${new URLSearchParams({saddr:origin,daddr:destination,output:'embed'})}`;
}

function googleStoreDirectionsUrl(wisata,store){
  const params=new URLSearchParams({api:'1'});
  if(wisata.lintang&&wisata.bujur)params.set('origin',`${wisata.lintang},${wisata.bujur}`);
  else{
    params.set('origin',`${wisata.nama_wisata}, ${wisata.alamat_lengkap||''}, ${wisata.kabupaten_kota||''}, Indonesia`);
    const placeId=getGooglePlaceId(wisata.url_gmaps);
    if(placeId)params.set('origin_place_id',placeId);
  }
  if(store.lintang&&store.bujur)params.set('destination',`${store.lintang},${store.bujur}`);
  else params.set('destination',`${store.nama_toko}, ${store.alamat||''}`);
  if(store.place_id)params.set('destination_place_id',store.place_id);
  return `https://www.google.com/maps/dir/?${params}`;
}

function initHomeMap(){
  const el=document.getElementById('homeMap');
  if(!el || typeof L==='undefined') return;
  const data=JSON.parse(el.dataset.wisata||'[]');
  const map=L.map(el,{scrollWheelZoom:false}).setView([-8.5833,116.1167],9);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap'}).addTo(map);
  data.forEach(w=>{
    if(!w.lintang||!w.bujur)return;
    const marker=L.circleMarker([w.lintang,w.bujur],{radius:7,color:'#1b4332',fillColor:'#e07a2e',fillOpacity:.9,weight:2}).addTo(map);
    marker.on('click',()=>loadMapPanel(w));
  });
  if(data.length) loadMapPanel(data.find(w=>w.lintang&&w.bujur)||data[0]);
}

async function loadMapPanel(w){
  const panel=document.getElementById('mapPanel');
  if(!panel)return;
  panel.innerHTML='<span class="eyebrow">Memuat rekomendasi</span><h3>'+escapeHtml(w.nama_wisata)+'</h3>';
  if(w.lintang&&w.bujur){
    const res=await fetch(`api/toko-terdekat.php?lat=${w.lintang}&lng=${w.bujur}&radius=5`);
    const data=await res.json();
    panel.innerHTML=`<span class="eyebrow">${escapeHtml(w.kabupaten_kota||'Lombok')}</span>
      <h3>${escapeHtml(w.nama_wisata)}</h3>
      <p>${escapeHtml((w.daya_tarik||'').slice(0,140))}</p>
      ${(data.results||[]).slice(0,3).map(s=>`<div class="top-store"><strong>${escapeHtml(s.nama_toko)}</strong><br>${escapeHtml(s.jarak_label)} · ${escapeHtml(s.kategori||s.tipe_toko||'Toko')}</div>`).join('')}
      <a class="text-link" href="detail-wisata.php?id=${w.id}">Lihat detail &rarr;</a>`;
  }
}

function updateDirectionsMap(url){
  const iframe=document.querySelector('#detailMap .google-map-frame');
  if(iframe&&url)iframe.src=url;
}

async function refreshStores(){
  const el=document.getElementById('detailMap');
  if(!el)return;
  const wisata=JSON.parse(el.dataset.wisata||'{}');
  const radius=document.getElementById('radiusSelect')?.value||'';
  const category=document.getElementById('storeCategory')?.value||'';
  const hasCoordinates=Boolean(wisata.lintang&&wisata.bujur);
  const params=new URLSearchParams(hasCoordinates
    ? {lat:wisata.lintang,lng:wisata.bujur,radius,...(category?{kategori:category}:{})}
    : {kecamatan:wisata.kecamatan||'',kabupaten:wisata.kabupaten_kota||'',...(category?{kategori:category}:{})});
  const res=await fetch('api/toko-terdekat.php?'+params);
  const data=await res.json();
  const list=document.getElementById('storeList');
  if(list){
    list.innerHTML=(data.results||[]).map(s=>`<article class="store-card compact"><div class="store-icon">${escapeHtml((s.nama_toko||'?').slice(0,1))}</div><div><h3>${escapeHtml(s.nama_toko)}</h3><p class="store-category">${escapeHtml(s.kategori||s.tipe_toko||'Toko')}</p><p>${escapeHtml(s.alamat||'-')}</p><div class="store-meta"><span>★ ${Number(s.rating||0).toFixed(1)}</span><strong>${escapeHtml(s.jarak_label||'')}</strong></div></div><a class="btn btn-primary map-route-link" target="_blank" rel="noopener" data-route-url="${escapeHtml(googleDirectionsEmbedUrl(wisata,s))}" href="${escapeHtml(googleStoreDirectionsUrl(wisata,s))}">Rute</a></article>`).join('')||'<p>Toko tidak ditemukan di wilayah ini.</p>';
  }
}

document.getElementById('radiusSelect')?.addEventListener('change',refreshStores);
document.getElementById('storeCategory')?.addEventListener('change',refreshStores);
document.getElementById('storeList')?.addEventListener('click',event=>{
  const link=event.target.closest('.map-route-link');
  if(link)updateDirectionsMap(link.dataset.routeUrl);
});

document.addEventListener('DOMContentLoaded',()=>{
  initHomeMap();
});
