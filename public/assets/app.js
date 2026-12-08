document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form[onsubmit]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      const handler = form.getAttribute('onsubmit');
      if (handler && handler.includes('confirm(') && !window.confirm('Lanjutkan tindakan ini?')) {
        event.preventDefault();
      }
    });
  });
});
