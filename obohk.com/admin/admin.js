(function () {
  "use strict";

  const input = document.getElementById('photos');
  const drop = document.getElementById('drop');
  const previews = document.getElementById('previews');
  const form = document.getElementById('upload-form');
  const button = document.getElementById('upload-btn');
  if (!input) return;

  // Show small previews of the chosen photos
  input.addEventListener('change', () => {
    previews.innerHTML = '';
    [...input.files].slice(0, 30).forEach(file => {
      if (!file.type.startsWith('image/')) return;
      const img = document.createElement('img');
      img.alt = '';
      img.src = URL.createObjectURL(file);
      img.onload = () => URL.revokeObjectURL(img.src);
      previews.appendChild(img);
    });
  });

  // Drag & drop highlight (the file input itself receives the drop)
  ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, () => drop.classList.add('over')));
  ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, () => drop.classList.remove('over')));

  // Prevent double uploads and show progress text
  form.addEventListener('submit', () => {
    // a disabled button is not sent, so keep the action in a hidden field
    const hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = 'action';
    hidden.value = 'upload';
    form.appendChild(hidden);
    button.disabled = true;
    button.textContent = 'Uploading...';
  });
})();
