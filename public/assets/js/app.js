// Progressive enhancement only — every core flow works without JS.
(function () {
  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.getElementById('main-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  var toast = document.querySelector('[data-toast]');
  function showToast(message) {
    if (!toast) return;
    toast.textContent = message;
    toast.hidden = false;
    setTimeout(function () { toast.hidden = true; }, 2600);
  }

  document.querySelectorAll('[data-add-to-cart]').forEach(function (form) {
    form.addEventListener('submit', function () {
      showToast('Adding to cart…');
    });
  });

  document.querySelectorAll('[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });

  document.querySelectorAll('[data-print]').forEach(function (button) {
    button.addEventListener('click', function () { window.print(); });
  });

  // Debounced search suggestions: fill the datalist from the JSON endpoint
  // while typing. Submitting stays explicit (Enter / Apply) so a suggestion
  // can actually be picked; without JS the plain search form still works.
  var search = document.querySelector('[data-search-input]');
  var datalist = document.querySelector('[data-search-suggestions]');
  if (search && datalist && window.fetch) {
    var timer = null;
    search.addEventListener('input', function () {
      clearTimeout(timer);
      var q = search.value.trim();
      if (q.length < 2) { datalist.innerHTML = ''; return; }
      timer = setTimeout(function () {
        fetch('/search/suggestions?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (data) {
            datalist.innerHTML = '';
            if (!data || !data.suggestions) return;
            data.suggestions.forEach(function (label) {
              var option = document.createElement('option');
              option.value = label;
              datalist.appendChild(option);
            });
          })
          .catch(function () { /* suggestions are an enhancement only */ });
      }, 250);
    });
  }
  // Lazy images: product media is CSS gradients today (no <img> tags),
  // but any image added later (uploads roadmap) should not block first
  // paint. Respect an explicit loading="eager" opt-out.
  document.querySelectorAll('img:not([loading])').forEach(function (img) {
    img.loading = 'lazy';
    img.decoding = 'async';
  });

  // PWA: register the service worker (static assets + offline page
  // only; see public/sw.js) and surface the install prompt when the
  // browser offers it. Both are progressive enhancement.
  if ('serviceWorker' in navigator &&
      (window.location.protocol === 'https:' || window.location.hostname === 'localhost')) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js').catch(function () {
        /* offline support is an enhancement only */
      });
    });
  }

  var installButton = document.querySelector('[data-install-app]');
  var deferredInstall = null;
  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferredInstall = event;
    if (installButton) installButton.hidden = false;
  });
  if (installButton) {
    installButton.addEventListener('click', function () {
      if (!deferredInstall) return;
      deferredInstall.prompt();
      deferredInstall.userChoice.then(function () {
        deferredInstall = null;
        installButton.hidden = true;
      });
    });
  }
  window.addEventListener('appinstalled', function () {
    deferredInstall = null;
    if (installButton) installButton.hidden = true;
    showToast('E-Shop Portal installed');
  });
  window.addEventListener('offline', function () {
    showToast('You are offline — live prices and cart need a connection');
  });
  window.addEventListener('online', function () {
    showToast('Back online');
  });
})();
