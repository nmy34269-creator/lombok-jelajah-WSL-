document.querySelector('.nav-toggle')?.addEventListener('click',event=>{
  const nav=document.querySelector('.main-nav');
  const isOpen=nav?.classList.toggle('show')??false;
  event.currentTarget.setAttribute('aria-expanded',String(isOpen));
});

const themeToggle=document.querySelector('.theme-toggle');
if(themeToggle){
  const themeIcon=themeToggle.querySelector('.theme-toggle-icon');
  const applyTheme=isDark=>{
    document.documentElement.dataset.theme=isDark?'dark':'light';
    themeToggle.setAttribute('aria-pressed',String(isDark));
    themeToggle.setAttribute('aria-label',`Aktifkan mode ${isDark?'terang':'gelap'}`);
    if(themeIcon)themeIcon.textContent=isDark?'☀':'☾';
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

function escapeAttribute(value){
  return String(value??'').replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/'/g,'&#39;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function isValidPhotoUrl(value){
  return typeof value==='string'
    && (/^https?:\/\//i.test(value)||/^\/(?:[A-Za-z0-9._-]+\/)*storage\/photos\/[a-f0-9]{32}\.(?:jpg|png|webp)$/i.test(value));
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

function storePriceMarkup(store){
  const priceRange=String(store.kisaran_harga||'').trim();
  return priceRange?`<p class="store-price">Kisaran harga · ${escapeHtml(priceRange)}</p>`:'';
}

function storeDistanceLabel(store){
  if(store.jarak_km===null||store.jarak_km===undefined||String(store.jarak_km).trim()===''||!Number.isFinite(Number(store.jarak_km)))return '';
  return String(store.jarak_label||'').trim();
}

function storeDistanceBadge(store){
  const label=storeDistanceLabel(store);
  return label?`<span class="store-distance">${escapeHtml(label)}</span>`:'';
}

function storePhotoMarkup(store){
  const gallery=store.galeri_foto;
  const photo=Array.isArray(gallery?.urls)?gallery.urls[0]:'';
  if(!photo)return '<div class="store-photo"><span class="store-photo-placeholder">Foto belum tersedia</span></div>';
  return `<div class="store-photo"><img src="${escapeAttribute(photo)}" alt="Foto ${escapeHtml(store.nama_toko||'toko')}" loading="lazy"></div>`;
}

function storePhotoButton(store){
  const gallery=store.galeri_foto;
  if(!Array.isArray(gallery?.urls))return '';
  return `<button class="btn btn-photo store-detail-trigger" type="button" data-store-name="${escapeAttribute(store.nama_toko||'Toko')}" data-photos="${escapeAttribute(JSON.stringify(gallery))}">Detail</button>`;
}

let activePhotoGallery=null;
let activePhotoIndex=0;
let photoTouchStartX=null;

function changeStorePhoto(direction){
  if(!activePhotoGallery||activePhotoGallery.urls.length<2)return;
  activePhotoIndex=(activePhotoIndex+direction+activePhotoGallery.urls.length)%activePhotoGallery.urls.length;
  renderStorePhotoGallery();
}

function renderStorePhotoGallery(){
  const dialog=document.getElementById('storePhotoDialog');
  if(!dialog||!activePhotoGallery)return;
  const image=dialog.querySelector('.store-photo-dialog-image');
  if(!activePhotoGallery.urls.length)return;
  const multiple=activePhotoGallery.urls.length>1;
  dialog.querySelector('.store-photo-dialog-stage').classList.toggle('single-photo',!multiple);
  image.src=activePhotoGallery.urls[activePhotoIndex];
  image.alt=`Foto ${activePhotoGallery.name}`;
  dialog.querySelector('.store-photo-dialog-prev').hidden=!multiple;
  dialog.querySelector('.store-photo-dialog-next').hidden=!multiple;
  dialog.querySelector('.store-photo-dialog-counter').textContent=`Foto ${activePhotoIndex+1} dari ${activePhotoGallery.urls.length}`;
}

function setStoreDetailValue(dialog,key,value){
  const row=dialog.querySelector(`[data-detail-row="${key}"]`);
  const text=String(value??'').trim();
  row.hidden=!text;
  row.querySelector('dd').textContent=text;
  return Boolean(text);
}

function openStoreDetailDialog(trigger){
  let gallery;
  try{
    gallery=JSON.parse(trigger.dataset.photos||'{}');
  }catch(error){
    console.error('Data detail toko tidak valid.',error);
    return;
  }
  if(!Array.isArray(gallery.urls))return;
  const photoUrls=gallery.urls.filter(isValidPhotoUrl);

  let dialog=document.getElementById('storePhotoDialog');
  if(!dialog){
    dialog=document.createElement('dialog');
    dialog.id='storePhotoDialog';
    dialog.className='store-photo-dialog';
    dialog.setAttribute('aria-labelledby','storePhotoDialogTitle');
    dialog.innerHTML=`<div class="store-photo-dialog-header"><div><span class="eyebrow">Detail UMKM</span><h2 id="storePhotoDialogTitle"></h2></div><button class="store-photo-dialog-close" type="button" aria-label="Tutup detail">&times;</button></div>
      <div class="store-detail-dialog-layout">
        <div class="store-photo-dialog-stage"><button class="store-photo-dialog-prev" type="button" aria-label="Foto sebelumnya">&lsaquo;</button><img class="store-photo-dialog-image" alt=""><button class="store-photo-dialog-next" type="button" aria-label="Foto berikutnya">&rsaquo;</button><span class="store-photo-dialog-counter" aria-live="polite"></span></div>
        <section class="store-detail-dialog-info" aria-label="Informasi toko">
          <p class="store-detail-dialog-category" hidden></p>
          <p class="store-detail-dialog-empty" hidden>Informasi tambahan belum tersedia.</p>
          <dl class="store-detail-dialog-list">
            <div data-detail-row="address"><dt>Alamat</dt><dd></dd></div>
            <div data-detail-row="phone"><dt>Telepon</dt><dd></dd></div>
            <div data-detail-row="hours"><dt>Jam operasional</dt><dd></dd></div>
            <div data-detail-row="price_range"><dt>Kisaran harga</dt><dd></dd></div>
            <div data-detail-row="rating"><dt>Rating & ulasan</dt><dd></dd></div>
            <div data-detail-row="status"><dt>Status usaha</dt><dd></dd></div>
            <div data-detail-row="description"><dt>Deskripsi</dt><dd></dd></div>
          </dl>
        </section>
      </div>
      <div class="store-photo-dialog-footer"><a class="store-photo-dialog-maps" target="_blank" rel="noopener noreferrer" hidden>Buka di Google Maps</a><a class="store-photo-dialog-website" target="_blank" rel="noopener noreferrer" hidden>Kunjungi website</a></div>`;
    document.body.append(dialog);
    const image=dialog.querySelector('.store-photo-dialog-image');
    dialog.querySelector('.store-photo-dialog-close').addEventListener('click',()=>dialog.close());
    dialog.querySelector('.store-photo-dialog-prev').addEventListener('click',()=>changeStorePhoto(-1));
    dialog.querySelector('.store-photo-dialog-next').addEventListener('click',()=>changeStorePhoto(1));
    image.addEventListener('touchstart',event=>{
      if(!activePhotoGallery||activePhotoGallery.urls.length<2||event.touches.length!==1)return;
      photoTouchStartX=event.changedTouches[0].clientX;
    },{passive:true});
    image.addEventListener('touchend',event=>{
      if(photoTouchStartX===null)return;
      const swipeDistance=event.changedTouches[0].clientX-photoTouchStartX;
      photoTouchStartX=null;
      if(Math.abs(swipeDistance)>=Math.max(40,image.clientWidth*.12)){
        changeStorePhoto(swipeDistance<0?1:-1);
      }
    });
    image.addEventListener('touchcancel',()=>{photoTouchStartX=null});
    dialog.addEventListener('click',event=>{
      if(event.target===dialog)dialog.close();
    });
  }

  const details=gallery.details&&typeof gallery.details==='object'?gallery.details:{};
  const category=String(details.category||'').trim();
  const categoryElement=dialog.querySelector('.store-detail-dialog-category');
  categoryElement.textContent=category;
  categoryElement.hidden=!category;
  let hasDetails=Boolean(category);
  const rating=details.rating!==null&&details.rating!==undefined&&details.rating!==''&&Number.isFinite(Number(details.rating))
    ? `★ ${Number(details.rating).toFixed(1)}`
    : '';
  const reviewCount=Number(details.review_count);
  const reviewLabel=Number.isSafeInteger(reviewCount)&&reviewCount>0?`${reviewCount} ulasan`:'';
  hasDetails=setStoreDetailValue(dialog,'address',details.address)||hasDetails;
  hasDetails=setStoreDetailValue(dialog,'phone',details.phone)||hasDetails;
  hasDetails=setStoreDetailValue(dialog,'hours',details.hours)||hasDetails;
  hasDetails=setStoreDetailValue(dialog,'price_range',details.price_range)||hasDetails;
  hasDetails=setStoreDetailValue(dialog,'rating',[rating,reviewLabel].filter(Boolean).join(' · '))||hasDetails;
  hasDetails=setStoreDetailValue(dialog,'status',details.status)||hasDetails;
  hasDetails=setStoreDetailValue(dialog,'description',details.description)||hasDetails;
  const detailInfo=dialog.querySelector('.store-detail-dialog-info');
  detailInfo.hidden=false;
  detailInfo.querySelector('.store-detail-dialog-empty').hidden=hasDetails;
  detailInfo.querySelector('.store-detail-dialog-list').hidden=!hasDetails;
  const hasPhotos=photoUrls.length>0;
  const layout=dialog.querySelector('.store-detail-dialog-layout');
  layout.classList.toggle('without-details',!hasDetails);
  layout.classList.toggle('without-photos',!hasPhotos);
  const stage=dialog.querySelector('.store-photo-dialog-stage');
  stage.hidden=!hasPhotos;

  const mapsLink=dialog.querySelector('.store-photo-dialog-maps');
  const mapsUrl=typeof gallery.maps_url==='string'&&/^https?:\/\//i.test(gallery.maps_url)?gallery.maps_url:'';
  mapsLink.hidden=!mapsUrl;
  if(mapsUrl)mapsLink.href=mapsUrl;
  const websiteLink=dialog.querySelector('.store-photo-dialog-website');
  const websiteUrl=typeof details.website==='string'&&/^https?:\/\//i.test(details.website)?details.website:'';
  websiteLink.hidden=!websiteUrl;
  if(websiteUrl)websiteLink.href=websiteUrl;

  activePhotoGallery={
    name:trigger.dataset.storeName||'Toko',
    urls:photoUrls,
    mapsUrl
  };
  activePhotoIndex=0;
  photoTouchStartX=null;
  dialog.querySelector('#storePhotoDialogTitle').textContent=activePhotoGallery.name;
  dialog.querySelector('.store-photo-dialog-header .eyebrow').textContent=hasDetails||!hasPhotos?'Detail UMKM':'Galeri Foto';
  if(hasPhotos){
    renderStorePhotoGallery();
  }else{
    dialog.querySelector('.store-photo-dialog-image').removeAttribute('src');
    dialog.querySelector('.store-photo-dialog-image').alt='';
  }
  dialog.showModal();
}

document.addEventListener('keydown',event=>{
  const dialog=document.getElementById('storePhotoDialog');
  if(!dialog?.open||!activePhotoGallery||activePhotoGallery.urls.length<2)return;
  if(event.target instanceof Element&&event.target.closest('input,textarea,select,[contenteditable="true"]'))return;
  if(event.key==='ArrowLeft'||event.key==='ArrowRight'){
    event.preventDefault();
    changeStorePhoto(event.key==='ArrowRight'?1:-1);
  }
});

document.addEventListener('click',event=>{
  const trigger=event.target.closest('.store-detail-trigger,.store-photo-trigger');
  if(trigger)openStoreDetailDialog(trigger);
});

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
      ${(data.results||[]).slice(0,3).map(s=>`<div class="top-store"><strong>${escapeHtml(s.nama_toko)}</strong><br>${storeDistanceLabel(s)?`${escapeHtml(storeDistanceLabel(s))} · `:''}${escapeHtml(s.kategori||s.tipe_toko||'Toko')}<br>${escapeHtml(storeRatingLabel(s))} · ${escapeHtml(storeReviewLabel(s))}${storeHoursMarkup(s)}${storePriceMarkup(s)}</div>`).join('')}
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
    ${storePriceMarkup(store)}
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
      return `<article class="store-card compact">${storePhotoMarkup(s)}<div class="store-card-content"><div class="store-card-heading"><h3>${escapeHtml(s.nama_toko)}</h3>${storeDistanceBadge(s)}</div><p class="store-category">${escapeHtml(s.kategori||s.tipe_toko||'Toko')}</p><p class="store-address">${escapeHtml(s.alamat||'-')}</p>${storeHoursMarkup(s)}${storePriceMarkup(s)}${websiteLink?`<p>${websiteLink}</p>`:''}<div class="store-meta"><span>${escapeHtml(storeRatingLabel(s))}</span><span>${escapeHtml(storeReviewLabel(s))}</span></div></div><div class="store-actions">${storePhotoButton(s)}<a class="btn btn-primary map-route-link" target="_blank" rel="noopener" data-route-url="${escapeHtml(googleDirectionsEmbedUrl(wisata,s))}" href="${escapeHtml(googleStoreDirectionsUrl(wisata,s))}">Rute</a></div></article>`;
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
