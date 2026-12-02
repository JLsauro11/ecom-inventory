(() => {
  function updateSources(form) {
    const mode = form.querySelector('[name="source_mode"]');
    if (!mode) return;
    const approve = form.querySelector('[name="decision"]')?.value !== 'Reject';
    form.querySelectorAll('[data-wc-approval], [data-wc-sources]').forEach(group => {
      const visible = approve && (!group.dataset.wcSources || group.dataset.wcSources.split('|').includes(mode.value));
      group.hidden = !visible;
      group.querySelectorAll('input, select, textarea').forEach(field => { field.disabled = !visible; });
    });
  }
  document.querySelectorAll('.wc-form').forEach(updateSources);
  document.addEventListener('change', event => {
    const form = event.target.closest('.wc-form');
    if (!form) return;
    if (event.target.name === 'source_ns_id') {
      const sku = event.target.selectedOptions[0]?.dataset.sku;
      const field = form.querySelector('[name="source_sku"]');
      if (sku && field) field.value = sku;
    }
    if (['source_mode', 'decision'].includes(event.target.name)) updateSources(form);
  });
  document.addEventListener('submit', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.classList.contains('wc-form')) return;
    const button = event.submitter || form.querySelector('button[data-confirm]');
    const message = button?.dataset.confirm;
    if (!message || typeof window.rs8Confirm !== 'function') return;
    event.preventDefault();
    window.rs8Confirm(message, () => form.submit());
  });
})();
