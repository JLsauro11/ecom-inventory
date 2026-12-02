(() => {
  const menus = () => [...document.querySelectorAll('.omc-menu')];
  function closeMenus(except = null) { menus().forEach(menu => { if (menu !== except) menu.open = false; }); }
  document.addEventListener('toggle', event => {
    const menu = event.target;
    if (!menu.matches?.('.omc-menu') || !menu.open) return;
    closeMenus(menu);
    const panel = menu.querySelector('.omc-menu-panel');
    if (!panel || matchMedia('(max-width:430px)').matches) return;
    const rect = menu.getBoundingClientRect();
    panel.style.maxHeight = '';
    const below = innerHeight - rect.bottom - 16, above = rect.top - 16;
    const up = panel.scrollHeight > below && above > below;
    menu.classList.toggle('omc-menu-up', up);
    panel.style.maxHeight = Math.max(100, Math.min(340, up ? above : below)) + 'px';
    panel.style.right = 'auto';
    const width = panel.getBoundingClientRect().width;
    panel.style.left = (Math.max(8, Math.min(rect.right - width, innerWidth - width - 8)) - rect.left) + 'px';
  }, true);
  document.addEventListener('click', event => {
    const menu = event.target.closest('.omc-menu');
    if (!menu) closeMenus();
    else if (event.target.closest('button, a')) menu.open = false;
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const menu = menus().find(menu => menu.open);
    if (menu) { menu.open = false; menu.querySelector('summary').focus(); }
  });
  window.addEventListener('resize', () => closeMenus());
})();
