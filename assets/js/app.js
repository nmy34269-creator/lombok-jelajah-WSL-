document.querySelector('.nav-toggle')?.addEventListener('click',()=>{
  document.querySelector('.main-nav')?.classList.toggle('show');
});

function escapeHtml(value){
  const div=document.createElement('div');div.textContent=value??'';return div.innerHTML;
}

function googleMapsLink(store){
  return store.link_gmaps || `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(store.nama_toko+' Lombok')}`;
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

function initDetailMap(){
  const el=document.getElementById('detailMap');
  if(!el||typeof L==='undefined')return;
  const wisata=JSON.parse(el.dataset.wisata||'{}');
  const stores=JSON.parse(el.dataset.stores||'[]');
  if(!wisata.lintang||!wisata.bujur){
    if(!stores.length){
      el.innerHTML='<div class="map-empty">Belum ada toko dengan koordinat di wilayah ini.</div>';
      return;
    }
    detailMapInstance=L.map(el);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap'}).addTo(detailMapInstance);
    drawAreaStores(detailMapInstance,stores);
    return;
  }
  const lat=Number(wisata.lintang),lng=Number(wisata.bujur);
  detailMapInstance=L.map(el).setView([lat,lng],12);
  const map=detailMapInstance;
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap'}).addTo(map);
  L.marker([lat,lng]).addTo(map).bindPopup(`<strong>${escapeHtml(wisata.nama_wisata)}</strong>`);
  drawStores(map,lat,lng,stores);
}

let detailMarkers=[];
let detailMapInstance=null;
function drawAreaStores(map,stores){
  detailMarkers.forEach(marker=>map.removeLayer(marker));detailMarkers=[];
  const bounds=L.latLngBounds([]);
  stores.forEach(store=>{
    const lat=Number(store.lintang),lng=Number(store.bujur);
    if(!lat||!lng)return;
    const marker=L.circleMarker([lat,lng],{radius:7,color:'#fff',weight:2,fillColor:'#e07a2e',fillOpacity:.95}).addTo(map);
    marker.bindPopup(`<strong>${escapeHtml(store.nama_toko)}</strong><br>${escapeHtml(store.kategori||store.tipe_toko||'Toko')}<br><a href="${escapeHtml(googleMapsLink(store))}" target="_blank" rel="noopener">Buka di Google Maps</a>`);
    detailMarkers.push(marker);bounds.extend([lat,lng]);
  });
  if(bounds.isValid())map.fitBounds(bounds,{padding:[35,35],maxZoom:13});
}

function drawStores(map,lat,lng,stores){
  detailMarkers.forEach(marker=>map.removeLayer(marker));detailMarkers=[];
  const bounds=L.latLngBounds([[lat,lng]]);
  stores.forEach(store=>{
    const marker=L.circleMarker([store.lintang,store.bujur],{radius:6,color:'#fff',weight:2,fillColor:'#e07a2e',fillOpacity:.95}).addTo(map);
    marker.bindPopup(`<strong>${escapeHtml(store.nama_toko)}</strong><br>${escapeHtml(store.jarak_label||'')}`);
    detailMarkers.push(marker);detailMarkers.push(L.polyline([[lat,lng],[store.lintang,store.bujur]],{color:'#1b4332',weight:1,dashArray:'5 6',opacity:.7}).addTo(map));
  });
  stores.forEach(s=>bounds.extend([s.lintang,s.bujur]));
  if(stores.length)map.fitBounds(bounds,{padding:[35,35]});
  else map.setView([lat,lng],12);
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
    list.innerHTML=(data.results||[]).map(s=>`<article class="store-card compact"><div class="store-icon">${escapeHtml((s.nama_toko||'?').slice(0,1))}</div><div><h3>${escapeHtml(s.nama_toko)}</h3><p class="store-category">${escapeHtml(s.kategori||s.tipe_toko||'Toko')}</p><p>${escapeHtml(s.alamat||'-')}</p><div class="store-meta"><span>★ ${Number(s.rating||0).toFixed(1)}</span><strong>${escapeHtml(s.jarak_label||'')}</strong></div></div><a class="btn btn-outline" target="_blank" rel="noopener" href="${escapeHtml(googleMapsLink(s))}">Rute</a></article>`).join('')||'<p>Toko tidak ditemukan di wilayah ini.</p>';
  }
  if(typeof L==='undefined')return;
  if(detailMapInstance){
    if(hasCoordinates)drawStores(detailMapInstance,Number(wisata.lintang),Number(wisata.bujur),data.results||[]);
    else drawAreaStores(detailMapInstance,data.results||[]);
  }
}

document.getElementById('radiusSelect')?.addEventListener('change',refreshStores);
document.getElementById('storeCategory')?.addEventListener('change',refreshStores);

document.addEventListener('DOMContentLoaded',()=>{
  initHomeMap();
  initDetailMap();
});
