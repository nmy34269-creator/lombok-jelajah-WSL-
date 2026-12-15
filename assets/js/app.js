document.querySelector('.nav-toggle')?.addEventListener('click',event=>{
  const nav=document.querySelector('.main-nav');
  const isOpen=nav?.classList.toggle('show')??false;
  event.currentTarget.setAttribute('aria-expanded',String(isOpen));
});

const themeToggle=document.querySelector('.theme-toggle');
if(themeToggle){
  const themeIcon=themeToggle.querySelector('.theme-toggle-icon');
  const themeLabel=themeToggle.querySelector('.theme-toggle-label');
  const applyTheme=isDark=>{
    document.documentElement.dataset.theme=isDark?'dark':'light';
    themeToggle.setAttribute('aria-pressed',String(isDark));
    themeToggle.setAttribute('aria-label',`Aktifkan mode ${isDark?'terang':'gelap'}`);
    if(themeIcon)themeIcon.textContent=isDark?'☀':'☾';
    if(themeLabel)themeLabel.textContent=isDark?'Terang':'Gelap';
  };
  applyTheme(document.documentElement.dataset.theme==='dark');
  themeToggle.addEventListener('click',()=>{
    const isDark=document.documentElement.dataset.theme!=='dark';
    applyTheme(isDark);
    try{
      localStorage.setItem('lombok-jelajah-theme',isDark?'dark':'light');
    }catch(error){
      console.error('Preferensi tema tidak dapat disimpan.',error);
    }
  });
}

function escapeHtml(value){
  const div=document.createElement('div');div.textContent=value??'';return div.innerHTML;
}

document.querySelector('.detail-back')?.addEventListener('click',event=>{
  if(document.referrer.startsWith(`${window.location.origin}/`)){
    event.preventDefault();
    window.history.back();
  }
});

function storeRatingLabel(store){
  return store.rating===null||store.rating===undefined||store.rating===''?'Belum dinilai':`★ ${Number(store.rating).toFixed(1)}`;
}

function storeReviewLabel(store){
  const count=Number(store.jumlah_ulasan);
  return Number.isSafeInteger(count)&&count>0?`${count} ulasan`:'Belum ada ulasan';
}

function storeHoursMarkup(store){
  const hours=String(store.jam_buka_ringkas||'').trim();
  return hours?`<p class="store-hours">Jam operasional · ${escapeHtml(hours)}</p>`:'';
}

function storeWebsiteLink(value){
  if(typeof value!=='string'||!value.trim())return '';
  try{
    const url=new URL(value);
    if(!['http:','https:'].includes(url.protocol))return '';
    const name=url.hostname.replace(/^www\./i,'');
    return `<a class="text-link store-website" target="_blank" rel="noopener noreferrer" href="${escapeHtml(url.href)}">${escapeHtml(name)}</a>`;
  }catch{
    return '';
  }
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
  const stores=JSON.parse(el.dataset.toko||'[]');
  const map=L.map(el,{scrollWheelZoom:false}).setView([-8.5833,116.1167],9);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap'}).addTo(map);
  const wisataLayer=L.layerGroup().addTo(map);
  const tokoLayer=L.layerGroup();
  data.forEach(w=>{
    if(!w.lintang||!w.bujur)return;
    const marker=L.circleMarker([w.lintang,w.bujur],{radius:7,color:'#1b4332',fillColor:'#e07a2e',fillOpacity:.9,weight:2}).addTo(wisataLayer);
    marker.on('click',()=>loadMapPanel(w));
  });
  stores.forEach(s=>{
    if(!s.lintang||!s.bujur)return;
    const marker=L.circleMarker([s.lintang,s.bujur],{radius:5,color:'#1d4ed8',fillColor:'#60a5fa',fillOpacity:.85,weight:1.5}).addTo(tokoLayer);
    marker.on('click',()=>loadStoreMapPanel(s));
  });
  document.getElementById('showWisataLayer')?.addEventListener('change',event=>{
    if(event.target.checked)wisataLayer.addTo(map);
    else map.removeLayer(wisataLayer);
  });
  document.getElementById('showTokoLayer')?.addEventListener('change',event=>{
    if(event.target.checked)tokoLayer.addTo(map);
    else map.removeLayer(tokoLayer);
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
      ${(data.results||[]).slice(0,3).map(s=>`<div class="top-store"><strong>${escapeHtml(s.nama_toko)}</strong><br>${escapeHtml(s.jarak_label)} · ${escapeHtml(s.kategori||s.tipe_toko||'Toko')}<br>${escapeHtml(storeRatingLabel(s))} · ${escapeHtml(storeReviewLabel(s))}${storeHoursMarkup(s)}</div>`).join('')}
      <a class="text-link" href="detail-wisata.php?id=${w.id}">Lihat detail &rarr;</a>`;
  }
}

function loadStoreMapPanel(store){
  const panel=document.getElementById('mapPanel');
  if(!panel)return;
  const category=store.kategori||store.tipe_toko||'Toko / UMKM';
  const location=[store.alamat,store.kota_kabupaten].filter(Boolean).join(', ');
  const query=encodeURIComponent(`${store.lintang},${store.bujur}`);
  const websiteLink=storeWebsiteLink(store.website);
  panel.innerHTML=`<span class="eyebrow">${escapeHtml(category)}</span>
    <h3>${escapeHtml(store.nama_toko)}</h3>
    <p>${escapeHtml(location||'Alamat belum tersedia')}</p>
    <p>${escapeHtml(storeRatingLabel(store))} · ${escapeHtml(storeReviewLabel(store))}</p>
    ${storeHoursMarkup(store)}
    ${websiteLink?`<p>${websiteLink}</p>`:''}
    <a class="text-link" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=${query}">Buka lokasi di Google Maps &rarr;</a>`;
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
    list.innerHTML=(data.results||[]).map(s=>{
      const websiteLink=storeWebsiteLink(s.website);
      return `<article class="store-card compact"><div class="store-icon">${escapeHtml((s.nama_toko||'?').slice(0,1))}</div><div><h3>${escapeHtml(s.nama_toko)}</h3><p class="store-category">${escapeHtml(s.kategori||s.tipe_toko||'Toko')}</p><p>${escapeHtml(s.alamat||'-')}</p>${storeHoursMarkup(s)}${websiteLink?`<p>${websiteLink}</p>`:''}<div class="store-meta"><span>${escapeHtml(storeRatingLabel(s))}</span><span>${escapeHtml(storeReviewLabel(s))}</span><strong>${escapeHtml(s.jarak_label||'')}</strong></div></div><a class="btn btn-primary map-route-link" target="_blank" rel="noopener" data-route-url="${escapeHtml(googleDirectionsEmbedUrl(wisata,s))}" href="${escapeHtml(googleStoreDirectionsUrl(wisata,s))}">Rute</a></article>`;
    }).join('')||'<p>Tidak ada toko dalam radius atau area yang dipilih.</p>';
  }
}

document.getElementById('radiusSelect')?.addEventListener('change',refreshStores);
document.getElementById('storeCategory')?.addEventListener('change',refreshStores);
document.getElementById('storeList')?.addEventListener('click',event=>{
  const link=event.target.closest('.map-route-link');
  if(link)updateDirectionsMap(link.dataset.routeUrl);
});

const submissionForm=document.querySelector('.submission-form');
const submissionType=submissionForm?.querySelector('select[name="jenis"]');
const submissionCategory=submissionForm?.querySelector('input[name="kategori"]');
const storeOnlyFields=submissionForm?.querySelectorAll('[data-store-only]');
const wisataOnlyFields=submissionForm?.querySelectorAll('[data-wisata-only]');
function updateSubmissionType(){
  const isStore=submissionType?.value==='toko';
  if(submissionCategory)submissionCategory.maxLength=isStore?120:100;
  storeOnlyFields?.forEach(field=>{field.hidden=!isStore;});
  wisataOnlyFields?.forEach(field=>{field.hidden=isStore;});
}
submissionType?.addEventListener('change',updateSubmissionType);
updateSubmissionType();

submissionForm?.querySelector('input[name="url_gmaps"]')?.addEventListener('input',event=>{
  const url=event.target.value;
  let coordinates=url.match(/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/)
    ||url.match(/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/);
  if(!coordinates){
    const query=url.match(/[?&](?:q|query)=([^&#]*)/i)?.[1]?.replace(/%2c/ig,',').replace(/\+/g,' ')||'';
    coordinates=query.match(/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/);
  }
  if(coordinates){
    const latitude=document.querySelector('.submission-form input[name="lintang"]');
    const longitude=document.querySelector('.submission-form input[name="bujur"]');
    if(latitude&&!latitude.value)latitude.value=coordinates[1];
    if(longitude&&!longitude.value)longitude.value=coordinates[2];
  }
});

document.addEventListener('DOMContentLoaded',()=>{
  initHomeMap();
});
