/**
 * PowerNoshBillCheck.com - Application JavaScript
 */

'use strict';

// ── Auto-dismiss alerts ───────────────────────────────────────────────────────
document.querySelectorAll('.alert.fade.show[data-bs-dismiss]').forEach(el => {
  setTimeout(() => {
    const bsAlert = bootstrap.Alert.getOrCreateInstance(el);
    if (bsAlert) bsAlert.close();
  }, 5000);
});

// ── Confirm before form submit (data-confirm attribute) ───────────────────────
document.addEventListener('submit', function(e) {
  const form = e.target;
  const msg  = form.dataset.confirm;
  if (msg && !confirm(msg)) e.preventDefault();
});

// ── Password strength indicator ───────────────────────────────────────────────
function checkPasswordStrength(password) {
  let score = 0;
  if (password.length >= 8)  score++;
  if (password.length >= 12) score++;
  if (/[A-Z]/.test(password)) score++;
  if (/[0-9]/.test(password)) score++;
  if (/[^A-Za-z0-9]/.test(password)) score++;
  return score;
}

document.querySelectorAll('input[type="password"][data-strength]').forEach(input => {
  const indicator = document.getElementById(input.dataset.strength);
  if (!indicator) return;
  input.addEventListener('input', () => {
    const score  = checkPasswordStrength(input.value);
    const labels = ['', 'Very Weak', 'Weak', 'Fair', 'Good', 'Strong'];
    const colors = ['', 'danger', 'danger', 'warning', 'info', 'success'];
    indicator.className = `small text-${colors[score]}`;
    indicator.textContent = score ? labels[score] : '';
  });
});

// ── Toggle password visibility ────────────────────────────────────────────────
function togglePassword(fieldId, btn) {
  const field = document.getElementById(fieldId);
  if (!field) return;
  if (field.type === 'password') {
    field.type = 'text';
    btn.innerHTML = '<i class="bi-eye-slash"></i>';
  } else {
    field.type = 'password';
    btn.innerHTML = '<i class="bi-eye"></i>';
  }
}

// ── Loading button state ───────────────────────────────────────────────────────
document.querySelectorAll('form[data-loading]').forEach(form => {
  form.addEventListener('submit', () => {
    const btn = form.querySelector('[type="submit"]');
    if (btn) {
      btn.disabled = true;
      const orig = btn.innerHTML;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processing...';
      // Restore after 15s as fallback
      setTimeout(() => { btn.disabled = false; btn.innerHTML = orig; }, 15000);
    }
  });
});

// ── AJAX helpers ───────────────────────────────────────────────────────────────
async function ajaxPost(url, data) {
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
    || document.querySelector('[name="csrf_token"]')?.value || '';

  const res = await fetch(url, {
    method:  'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': csrfToken,
    },
    body: JSON.stringify(data),
  });
  return res.json();
}

// ── Tooltip init ───────────────────────────────────────────────────────────────
document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
  new bootstrap.Tooltip(el);
});

// ── Auto-format GSTIN input ────────────────────────────────────────────────────
document.querySelectorAll('input[name="gstin"]').forEach(input => {
  input.addEventListener('input', function() {
    this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 15);
  });
});

// ── File drag-drop upload ─────────────────────────────────────────────────────
const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('billFileInput');

if (dropZone && fileInput) {
  ['dragenter', 'dragover'].forEach(ev => {
    dropZone.addEventListener(ev, e => {
      e.preventDefault();
      dropZone.classList.add('border-primary', 'bg-primary', 'bg-opacity-10');
    });
  });
  ['dragleave', 'drop'].forEach(ev => {
    dropZone.addEventListener(ev, e => {
      e.preventDefault();
      dropZone.classList.remove('border-primary', 'bg-primary', 'bg-opacity-10');
    });
  });
  dropZone.addEventListener('drop', e => {
    const files = e.dataTransfer.files;
    if (files.length) {
      fileInput.files = files;
      dropZone.querySelector('.drop-label').textContent = files[0].name;
    }
  });
  dropZone.addEventListener('click', () => fileInput.click());
  fileInput.addEventListener('change', () => {
    if (fileInput.files.length) {
      dropZone.querySelector('.drop-label').textContent = fileInput.files[0].name;
    }
  });
}

// ── Number formatting ─────────────────────────────────────────────────────────
function formatINR(num) {
  return '₹' + parseFloat(num).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
