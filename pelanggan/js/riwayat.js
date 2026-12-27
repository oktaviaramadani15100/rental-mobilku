document.addEventListener('DOMContentLoaded', () => {
  const menuButton = document.getElementById('menuToggle');
  const menu = document.getElementById('mainNav');
  if (menuButton && menu) {
    menuButton.addEventListener('click', () => menu.classList.toggle('open'));
    menu.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', () => menu.classList.remove('open'));
    });
  }
  document.querySelectorAll('.demo-form').forEach(form => {
    form.addEventListener('submit', event => {
      event.preventDefault();
      alert('Ini masih tampilan HTML. Fitur akan diaktifkan pada tahap integrasi PHP.');
    });
  });
});
