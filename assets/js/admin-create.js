'use strict';

const createForm = document.querySelector('.admin-create-form');
const createType = createForm?.querySelector('#createType');
const createCategory = createForm?.querySelector('input[name="kategori"]');
const wisataFields = createForm?.querySelector('[data-create-wisata]');
const storeFields = createForm?.querySelector('[data-create-toko]');

function updateCreateType() {
  const isStore = createType?.value === 'toko';
  if (createCategory) createCategory.maxLength = isStore ? 120 : 100;
  if (wisataFields) wisataFields.hidden = isStore;
  if (storeFields) storeFields.hidden = !isStore;
}

createType?.addEventListener('change', updateCreateType);
updateCreateType();

createForm?.querySelector('#createMapUrl')?.addEventListener('input', event => {
  const url = event.target.value;
  let coordinates = url.match(/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/)
    || url.match(/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/);
  if (!coordinates) {
    const query = url.match(/[?&](?:q|query)=([^&#]*)/i)?.[1]?.replace(/%2c/ig, ',').replace(/\+/g, ' ') || '';
    coordinates = query.match(/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/);
  }
  if (coordinates) {
    const latitude = createForm.querySelector('input[name="lintang"]');
    const longitude = createForm.querySelector('input[name="bujur"]');
    if (latitude && !latitude.value) latitude.value = coordinates[1];
    if (longitude && !longitude.value) longitude.value = coordinates[2];
  }
});
