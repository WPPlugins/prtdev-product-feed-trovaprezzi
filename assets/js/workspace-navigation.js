
document.addEventListener('DOMContentLoaded', function() {
  var configSection = document.getElementById('tpz-config-section');
  var statsSection = document.querySelector('.tpz-dashboard');
  var tabConfig = document.getElementById('tpz-tab-config');
  var tabStats = document.getElementById('tpz-tab-stats');
  var configModeButtons = Array.prototype.slice.call(document.querySelectorAll('[data-tpz-mode-target="config"]'));
  var statsModeButtons = Array.prototype.slice.call(document.querySelectorAll('[data-tpz-mode-target="stats"]'));
  var saveContainer = document.querySelector('.save-settings-container');
  var settingsForm = configSection ? configSection.querySelector('form[method="POST"]') : null;

  if (settingsForm && !settingsForm.id) {
    settingsForm.id = 'tpz-settings-form';
  }
  if (saveContainer && settingsForm) {
    var saveButton = saveContainer.querySelector('.save_settings_feed');
    if (saveButton) {
      saveButton.setAttribute('form', settingsForm.id);
    }
    if (saveContainer.parentNode !== document.body) {
      document.body.appendChild(saveContainer);
    }
  }

  function scrollToTarget(target) {
    if (!target) return;
    window.requestAnimationFrame(function() {
      var nav = document.querySelector('.sidebar-menu.tpz-config-nav');
      var modeBar = document.querySelector('.tpz-persistent-mode-actions');
      var modeOffset = modeBar ? Math.ceil(modeBar.getBoundingClientRect().height + 18) : 20;
      var offset = nav ? Math.ceil(nav.getBoundingClientRect().height + modeOffset) : modeOffset;
      var top = target.getBoundingClientRect().top + window.pageYOffset - offset;
      window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
    });
  }

  function setMode(mode) {
    document.body.classList.toggle('tpz-view-stats', mode === 'stats');
    document.body.classList.toggle('tpz-view-config', mode !== 'stats');
    configModeButtons.forEach(function(btn) { btn.classList.toggle('tpz-mode-active', mode !== 'stats'); });
    statsModeButtons.forEach(function(btn) { btn.classList.toggle('tpz-mode-active', mode === 'stats'); });
  }

  setMode('config');
  configModeButtons.forEach(function(btn) {
    btn.addEventListener('click', function() {
      setMode('config');
      if (configSection) configSection.style.display = '';
      if (statsSection) statsSection.classList.add('tpz-stats-hidden');
      scrollToTarget(configSection);
    });
  });
  statsModeButtons.forEach(function(btn) {
    btn.addEventListener('click', function() {
      setMode('stats');
      if (configSection) configSection.style.display = 'none';
      if (statsSection) statsSection.classList.remove('tpz-stats-hidden');
      scrollToTarget(statsSection);
    });
  });
  if (!configModeButtons.length && tabConfig) tabConfig.addEventListener('click', function() {
    setMode('config');
    if (configSection) configSection.style.display = '';
    if (statsSection) statsSection.classList.add('tpz-stats-hidden');
    scrollToTarget(configSection);
  });
  if (!statsModeButtons.length && tabStats) tabStats.addEventListener('click', function() {
    setMode('stats');
    if (configSection) configSection.style.display = 'none';
    if (statsSection) statsSection.classList.remove('tpz-stats-hidden');
    scrollToTarget(statsSection);
  });

  if (!configSection || configSection.querySelector('.sidebar-menu.tpz-config-nav')) {
    return;
  }

  var title = configSection.querySelector('h1');
  var fieldsets = Array.prototype.slice.call(configSection.querySelectorAll('fieldset'));
  if (!fieldsets.length) {
    return;
  }

  var isIt = title && title.textContent.toLowerCase().indexOf('configurazione') !== -1;
  var nav = document.createElement('div');
  nav.className = 'sidebar-menu tpz-config-nav';
  nav.setAttribute('role', 'navigation');
  nav.setAttribute('aria-label', isIt ? 'Menù configurazione' : 'Configuration menu');

  var heading = document.createElement('h3');
  heading.textContent = isIt ? 'Menù Configurazione' : 'Configuration menu';
  nav.appendChild(heading);

  var list = document.createElement('ul');
  nav.appendChild(list);

  function slugify(text, index) {
    var slug = String(text || '')
      .toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '');
    return 'tpz-config-' + (slug || ('section-' + index));
  }

  fieldsets.forEach(function(fieldset, index) {
    var legend = fieldset.querySelector('legend');
    var label = legend ? legend.textContent.trim() : ((isIt ? 'Sezione ' : 'Section ') + (index + 1));
    if (!fieldset.id) {
      var baseId = slugify(label, index + 1);
      var id = baseId;
      var n = 2;
      while (document.getElementById(id)) {
        id = baseId + '-' + n++;
      }
      fieldset.id = id;
    }

    var li = document.createElement('li');
    var link = document.createElement('a');
    link.href = '#' + fieldset.id;
    link.textContent = label;
    if (index === 0) {
      link.classList.add('active');
      link.setAttribute('aria-current', 'true');
    }
    link.addEventListener('click', function(event) {
      event.preventDefault();
      setMode('config');
      if (configSection) configSection.style.display = '';
      if (statsSection) statsSection.classList.add('tpz-stats-hidden');
      configModeButtons.forEach(function(btn) { btn.classList.add('tpz-mode-active'); });
      statsModeButtons.forEach(function(btn) { btn.classList.remove('tpz-mode-active'); });
      if (tabConfig) tabConfig.classList.add('tpz-mode-active');
      if (tabStats) tabStats.classList.remove('tpz-mode-active');
      fieldset.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    li.appendChild(link);
    list.appendChild(li);
  });

  if (title) {
    title.insertAdjacentElement('afterend', nav);
  } else {
    configSection.insertAdjacentElement('afterbegin', nav);
  }

  var links = Array.prototype.slice.call(nav.querySelectorAll('a[href^="#"]'));

  function getStickyOffset() {
    return Math.ceil(nav.getBoundingClientRect().height + 18);
  }

  function updateStickyOffset() {
    document.documentElement.style.setProperty('--tpz-sticky-nav-offset', getStickyOffset() + 'px');
  }

  function updateActiveLink() {
    var offset = getStickyOffset() + 16;
    var current = fieldsets[0];
    fieldsets.forEach(function(section) {
      if (section.getBoundingClientRect().top - offset <= 0) {
        current = section;
      }
    });
    links.forEach(function(link) {
      var active = current && link.getAttribute('href') === '#' + current.id;
      link.classList.toggle('active', active);
      if (active) link.setAttribute('aria-current', 'true');
      else link.removeAttribute('aria-current');
    });
    var navRect = nav.getBoundingClientRect();
    nav.classList.toggle('is-stuck', navRect.top <= 1);
  }

  updateStickyOffset();
  updateActiveLink();
  window.addEventListener('resize', function() {
    updateStickyOffset();
    updateActiveLink();
  }, { passive: true });
  window.addEventListener('scroll', updateActiveLink, { passive: true });
});


document.addEventListener('DOMContentLoaded', function() {
  var button = document.createElement('button');
  button.type = 'button';
  button.id = 'tpz-scroll-top-button';
  button.setAttribute('aria-label', 'Torna in alto');
  button.innerHTML = '&#8593;';
  document.body.appendChild(button);

  function updateScrollTopButton() {
    button.classList.toggle('tpz-scroll-top-visible', window.pageYOffset > 420);
  }

  button.addEventListener('click', function() {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });

  updateScrollTopButton();
  window.addEventListener('scroll', updateScrollTopButton, { passive: true });
});
