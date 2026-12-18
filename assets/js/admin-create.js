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
