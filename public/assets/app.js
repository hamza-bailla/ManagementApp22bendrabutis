// 22 Bendra Būtis · small progressive enhancements. Every page also works without JavaScript.
const tr = (text) => (window.APP_I18N && window.APP_I18N[text]) || text;

// ------------------------------------------------------------------ sidebar (mobile): ☰ button and the "More" tab
const setSidebar = (open) => {
  const sidebar = document.querySelector('#admin-sidebar');
  if (!sidebar) return;
  sidebar.classList.toggle('open', open);
  document.body.classList.toggle('sidebar-open', open);
  document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => button.setAttribute('aria-expanded', String(open)));
};
document.addEventListener('click', (event) => {
  const sidebar = document.querySelector('#admin-sidebar');
  if (event.target.closest('[data-sidebar-toggle]')) {
    setSidebar(!sidebar?.classList.contains('open'));
  } else if (sidebar?.classList.contains('open') && !sidebar.contains(event.target)) {
    setSidebar(false);
  }
});
document.addEventListener('keydown', (event) => { if (event.key === 'Escape') setSidebar(false); });

document.addEventListener('DOMContentLoaded', () => {
  setUpEntryForms();
  setUpProfilePhoto();
  setUpModals();
});

// ------------------------------------------------------------------ time entry form
function setUpEntryForms() {
  document.querySelectorAll('#entry-form, #time-entry-form').forEach((form) => {
    const date = form.querySelector('[name="work_date"]');
    const eventSelect = form.querySelector('[name="event_id"]');

    // Only offer events that take place on the chosen work date.
    const filterEvents = () => {
      if (!eventSelect || !date) return;
      eventSelect.querySelectorAll('option[data-date]').forEach((option) => {
        const match = option.dataset.date === date.value;
        option.hidden = !match;
        option.disabled = !match;
        if (!match && option.selected) eventSelect.value = '';
      });
    };
    date?.addEventListener('change', filterEvents);
    filterEvents();

    form.addEventListener('submit', (event) => {
      const arrival = form.querySelector('[name="arrival_time"]').value;
      const leaving = form.querySelector('[name="leaving_time"]').value;
      if (arrival && leaving && leaving <= arrival) {
        event.preventDefault();
        alert(tr('Leaving time must be later than arrival time.'));
      }
    });
  });
}

// ------------------------------------------------------------------ profile photo: resize to 512 px JPEG in the browser
function setUpProfilePhoto() {
  const form = document.querySelector('#profile-form');
  const input = document.querySelector('#avatar');
  let prepared = false;
  form?.addEventListener('submit', async (event) => {
    const selected = input?.files?.[0];
    if (!selected || prepared) return;
    event.preventDefault();
    if (selected.size > 2 * 1024 * 1024) {
      alert(tr('Choose an image smaller than 2 MB.'));
      return;
    }
    try {
      const bitmap = window.createImageBitmap
        ? await createImageBitmap(selected)
        : await new Promise((resolve, reject) => {
          const image = new Image();
          const url = URL.createObjectURL(selected);
          image.onload = () => { URL.revokeObjectURL(url); resolve(image); };
          image.onerror = () => { URL.revokeObjectURL(url); reject(new Error(tr('Image could not be opened.'))); };
          image.src = url;
        });
      const width = bitmap.width || bitmap.naturalWidth;
      const height = bitmap.height || bitmap.naturalHeight;
      if (!width || !height || width > 12000 || height > 12000) throw new Error(tr('Image dimensions are not supported.'));
      const scale = Math.min(1, 512 / Math.max(width, height));
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(width * scale));
      canvas.height = Math.max(1, Math.round(height * scale));
      const context = canvas.getContext('2d');
      if (!context) throw new Error(tr('This browser cannot prepare the image.'));
      context.fillStyle = '#FFFFFF';
      context.fillRect(0, 0, canvas.width, canvas.height);
      context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      if (bitmap.close) bitmap.close();
      // Re-encoding through a canvas also drops EXIF metadata (GPS position, camera, ...).
      const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.86));
      if (!blob) throw new Error(tr('Image could not be converted.'));
      const transfer = new DataTransfer();
      transfer.items.add(new File([blob], 'profile-photo.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
      input.files = transfer.files;
      prepared = true;
      HTMLFormElement.prototype.submit.call(form);
    } catch (error) {
      alert(error.message || tr('The photo could not be prepared. Try another image.'));
    }
  });
}

// ------------------------------------------------------------------ forms in pop-up dialogs
// Any element with data-modal-title is moved into a <dialog>, and a button (data-modal-trigger) opens it.
// data-modal-open="1" opens it on page load (edit links). A failed submit re-opens its dialog.
const budgetLabels = {
  budget_save: ['Update annual budget', 'Annual budget'],
  invoice_create: ['Add invoice', 'Add invoice'], invoice_update: ['Edit invoice', 'Edit invoice'],
  category_create: ['Add category', 'Add expense category'], category_update: ['Edit category', 'Edit expense category'],
  payment_create: ['Add payment', 'Register payment'], payment_update: ['Edit payment', 'Edit payment'],
};

function setUpModals() {
  const failedAction = document.querySelector('#form-validation-error')?.dataset.formAction || '';
  const query = new URLSearchParams(window.location.search);
  const sources = [
    ...document.querySelectorAll('[data-modal-title]'),
    // Budget module forms (older markup without data attributes).
    ...document.querySelectorAll('form.budget-invoice-form, form.category-form, form.payment-edit-form'),
  ];

  sources.forEach((source, index) => {
    const action = source.querySelector('[name="admin_action"]')?.value || source.querySelector('[name="action"]')?.value || '';
    const [defaultTrigger, defaultTitle] = budgetLabels[action] || ['Edit details', 'Details'];
    const title = source.dataset.modalTitle || tr(defaultTitle);
    const triggerText = source.dataset.modalTrigger || tr(defaultTrigger);
    const autoOpen = source.dataset.modalOpen === '1'
      || (action === 'invoice_update' && query.has('edit_invoice'))
      || (action === 'category_update' && query.has('edit_category'))
      || (failedAction !== '' && failedAction === action);

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'button button-primary modal-launcher';
    trigger.textContent = triggerText;
    trigger.setAttribute('aria-haspopup', 'dialog');
    const placeholder = source.closest('details.invoice-form-details') || source;
    placeholder.replaceWith(trigger);
    // The panel heading above the form repeats the dialog title, so hide it.
    const heading = trigger.previousElementSibling;
    if (heading && heading.tagName === 'H2') heading.hidden = true;

    const dialog = document.createElement('dialog');
    dialog.className = 'form-modal';
    dialog.id = `form-modal-${index + 1}`;
    const header = document.createElement('div');
    header.className = 'form-modal-header';
    const h2 = document.createElement('h2');
    h2.textContent = title;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'form-modal-close';
    close.textContent = '×';
    close.setAttribute('aria-label', tr('Close dialog'));
    header.append(h2, close);
    const content = document.createElement('div');
    content.className = 'form-modal-content';
    source.classList.add('modal-form');
    content.append(source);
    dialog.append(header, content);
    document.body.append(dialog);

    trigger.addEventListener('click', () => dialog.showModal());
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    if (autoOpen && !document.querySelector('dialog[open]')) dialog.showModal();
  });
}
